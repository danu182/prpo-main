<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\PurchaseOrder;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

class GoodsReceiptController extends Controller
{
    private function generateGrNumber($companyId)
    {
        $company = \App\Models\Company::find($companyId);
        $companyCode = $company && $company->code ? strtoupper($company->code) : 'UMUM';

        $year = date('Y');
        $month = date('m');

        $prefix = "GR-{$companyCode}-{$year}-{$month}-";

        $lastGr = \App\Models\GoodsReceipt::where('gr_number', 'LIKE', "{$prefix}%")
                    ->orderBy('id', 'desc')
                    ->first();

        $nextSequence = $lastGr ? ((int) substr($lastGr->gr_number, -4)) + 1 : 1;

        return $prefix . str_pad($nextSequence, 4, '0', STR_PAD_LEFT);
    }

    private function generateSnBatch($itemCode, $countNeeded)
    {
        if ($countNeeded <= 0) return [];

        $snPrefix = $itemCode . '-' . date('Ym') . '-';

        $lastRecord = \DB::table('item_serials')
                        ->where('serial_number', 'like', "{$snPrefix}%")
                        ->orderBy('serial_number', 'desc')
                        ->lockForUpdate()
                        ->first();

        $nextSeq = $lastRecord ? ((int) substr($lastRecord->serial_number, -4)) + 1 : 1;

        $generatedSns = [];
        for ($i = 0; $i < $countNeeded; $i++) {
            $generatedSns[] = $snPrefix . str_pad($nextSeq, 4, '0', STR_PAD_LEFT);
            $nextSeq++;
        }

        return $generatedSns;
    }

    private function healDatabaseColumns()
    {
        if (!Schema::hasColumn('purchase_order_items', 'uom')) {
            Schema::table('purchase_order_items', function (Blueprint $table) {
                $table->string('uom')->nullable()->after('uom_id');
            });
        }
        if (!Schema::hasColumn('goods_receipt_items', 'uom')) {
            Schema::table('goods_receipt_items', function (Blueprint $table) {
                $table->string('uom')->nullable()->after('uom_id');
            });
        }
    }

    private function syncPoQtyReceivedAndStatus()
    {
       // Proses PO yang masih berjalan MAUPUN yang terlanjur completed padahal itemnya masih kurang
        $activePos = \App\Models\PurchaseOrder::with(['items.item', 'status'])
            ->where(function ($query) {
                $query->whereHas('status', function ($q) {
                    $q->whereIn('slug', ['issued', 'partial_receipt', 'partial_received', 'partial'])
                      ->orWhere('name', 'like', '%Parsial%');
                })->orWhere(function ($q2) {
                    $q2->whereHas('status', function ($qs) {
                        $qs->whereIn('slug', ['completed', 'fully_received']);
                    })->whereHas('items', function ($qi) {
                        $qi->whereColumn('qty_received', '<', 'qty_ordered');
                    });
                });
            })
            ->get();

        if ($activePos->isEmpty()) {
            return;
        }

        $allPoItemIds = $activePos->pluck('items')->flatten()->pluck('id')->toArray();
        if (empty($allPoItemIds)) {
            return;
        }

        // Ambil seluruh GR items terkait dalam 1 query lalu kelompokkan per purchase_order_item_id
        $grItemsGrouped = \Illuminate\Support\Facades\DB::table('goods_receipt_items')
            ->whereIn('purchase_order_item_id', $allPoItemIds)
            ->get()
            ->groupBy('purchase_order_item_id');

        // Ambil seluruh item_uoms terkait dalam 1 query
        $allItemIds = $activePos->pluck('items')->flatten()->pluck('item_id')->unique()->filter()->toArray();
        $itemUomsMap = \Illuminate\Support\Facades\DB::table('item_uoms')
            ->whereIn('item_id', $allItemIds)
            ->get()
            ->keyBy('id');

        foreach ($activePos as $po) {
            foreach ($po->items as $poItem) {
                $grItems = $grItemsGrouped->get($poItem->id, collect());
                $baseUomId = optional($poItem->item)->uom_id;

                $poConvFactor = 1;
                if ($poItem->uom_id && $poItem->uom_id != $baseUomId) {
                    $alt = $itemUomsMap->get($poItem->uom_id);
                    if ($alt) $poConvFactor = (float) $alt->conversion_qty;
                } else {
                    $rawPoUom = $poItem->uom ?? '';
                    if (preg_match('/\(Isi:?\s*([0-9.]+)/i', $rawPoUom, $m)) {
                        $poConvFactor = (float) $m[1];
                    }
                }
                $poConvFactor = $poConvFactor > 0 ? $poConvFactor : 1;

                $totalReceivedInBaseUom = 0;
                foreach ($grItems as $grItem) {
                    $grConvFactor = 1;
                    if ($grItem->uom_id && $grItem->uom_id != $baseUomId) {
                        $altGr = $itemUomsMap->get($grItem->uom_id);
                        if ($altGr) $grConvFactor = (float) $altGr->conversion_qty;
                    } elseif (preg_match('/\(Isi:?\s*([0-9.]+)/i', $grItem->uom ?? '', $m)) {
                        $grConvFactor = (float) $m[1];
                    }

                    $netReceived = max(0, (float) $grItem->qty_received - (float) ($grItem->qty_returned ?? 0));
                    $totalReceivedInBaseUom += ($netReceived * $grConvFactor);
                }

                $qtyReceivedForPo = round($totalReceivedInBaseUom / $poConvFactor, 4);

                if (round((float) $poItem->qty_received, 4) !== $qtyReceivedForPo) {
                    \Illuminate\Support\Facades\DB::table('purchase_order_items')
                        ->where('id', $poItem->id)
                        ->update(['qty_received' => $qtyReceivedForPo]);
                    $poItem->qty_received = $qtyReceivedForPo;
                }
            }
        }

        $partialStatus = \App\Models\Status::where('type', 'PO')
            ->where(function ($q) {
                $q->whereIn('slug', ['partial_receipt', 'partial_received'])
                  ->orWhere('name', 'like', '%Parsial%');
            })->first();

        $fullStatus = \App\Models\Status::where('type', 'PO')
            ->whereIn('slug', ['fully_received', 'completed'])
            ->first();

        foreach ($activePos as $po) {
            $allFull = true;
            $anyRcv = false;
            foreach ($po->items as $i) {
                if (round((float) $i->qty_received, 4) > 0) $anyRcv = true;
                if (round((float) $i->qty_received, 4) < round((float) $i->qty_ordered, 4)) {
                    $allFull = false;
                }
            }

            if ($allFull && $fullStatus && $po->status_id != $fullStatus->id) {
                $po->update(['status_id' => $fullStatus->id]);
            } elseif (!$allFull && $anyRcv && $partialStatus && $po->status_id != $partialStatus->id) {
                $po->update(['status_id' => $partialStatus->id]);
            }
        }
    }



    public function index(Request $request)
    {
        $search        = trim((string)$request->input('search'));
        $vendorId      =$request->input('vendor_id');
        $invoiceStatus =$request->input('invoice_status'); // 'unbilled' | 'billed' | null
        $receiverId    =$request->input('receiver_id');
        $dateFrom      =$request->input('date_from');
        $dateTo        =$request->input('date_to');

        $grs = \App\Models\GoodsReceipt::with(['po.vendor', 'receiver', 'status', 'items.item', 'attachments'])
            ->withCount('returnToVendors')
            ->when($search !== '', function ($query) use ($search) {$query->where(function ($qMain) use ($search) {
                    $qMain->where('gr_number', 'like', "\%{$search}%")
                          ->orWhere('delivery_note_number', 'like', "%{$search}%")
                          ->orWhere('invoice_number', 'like', "%{$search}%")
                          ->orWhereHas('po', function ($q) use ($search) {
                              $q->where('po_number', 'like', "\%{$search}%")
                                ->orWhere('vendor_sub_name', 'like', "%{$search}%")
                                ->orWhereHas('vendor', function ($q2) use ($search) {
                                    $q2->where('name', 'like', "\%{$search}%");
                                });
                          })
                          ->orWhereHas('items', function ($qItem) use ($search) {
                              $qItem->where('item_name', 'like', "\%{$search}%")
                                    ->orWhereHas('item', function ($q3) use ($search) {
                                        $q3->where('name', 'like', "\%{$search}%")
                                           ->orWhere('code', 'like', "%{$search}%");
                                    });
                          });
                });
            })
            ->when($vendorId, function ($query) use ($vendorId) {
                $query->whereHas('po', fn($q) => $q->where('vendor_id',$vendorId));
            })
            ->when($invoiceStatus === 'unbilled', function ($query) {$query->whereDoesntHave('items', function ($qItem) {$qItem->whereIn('id', \App\Models\VendorInvoiceItem::select('goods_receipt_item_id'));
                });
            })
            ->when($invoiceStatus === 'billed', function ($query) {$query->whereHas('items', function ($qItem) {$qItem->whereIn('id', \App\Models\VendorInvoiceItem::select('goods_receipt_item_id'));
                });
            })
            ->when($receiverId, function ($query) use ($receiverId) {
                $query->where('received_by',$receiverId);
            })
            ->when($dateFrom, function ($query) use ($dateFrom) {
                $query->whereDate('received_date', '>=',$dateFrom);
            })
            ->when($dateTo, function ($query) use ($dateTo) {
                $query->whereDate('received_date', '<=',$dateTo);
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        // Peta Invoice per GR Item (1x query untuk seluruh halaman aktif, bebas N+1)
        $allGrItemIds =$grs->pluck('items')->flatten()->pluck('id');
        $invoiceMapByGrItem = \App\Models\VendorInvoiceItem::whereIn('goods_receipt_item_id',$allGrItemIds)
            ->pluck('vendor_invoice_id', 'goods_receipt_item_id');

        // Data Master untuk Dropdown Filter
        $vendors = \App\Models\Vendor::orderBy('name')->get();$receivers = \App\Models\User::whereIn('id', \App\Models\GoodsReceipt::select('received_by')->whereNotNull('received_by'))
            ->orderBy('name')
            ->get();

        // Sinkronkan terlebih dahulu bila ada PO yang statusnya tertinggal
        $this->syncPoQtyReceivedAndStatus();

        $statusIds = \App\Models\Status::where('type', 'PO')
            ->where(function ($q) {$q->whereIn('slug', ['issued', 'sent', 'approved', 'processing', 'partial_receipt', 'partial_received', 'partial_po'])
                  ->orWhere('name', 'like', '%Parsial%')
                  ->orWhere('name', 'like', '%Partial%');
            })
            ->pluck('id');

        $readyPOs = \App\Models\PurchaseOrder::with(['vendor', 'company', 'status', 'items.item'])
            ->where(function ($q) use ($statusIds) {
                $q->whereIn('status_id',$statusIds)
                  ->orWhere(function ($qSub) {$qSub->whereHas('status', function ($qs) {$qs->whereNotIn('slug', ['draft', 'pending', 'rejected', 'canceled', 'cancelled', 'closed', 'void', 'fully_received', 'completed']);
                      })->whereHas('items', function ($qi) {$qi->whereColumn('qty_received', '<', 'qty_ordered');
                      });
                  });
            })
            ->orderBy('updated_at', 'desc')
            ->get();

        return view('gr.index', compact('grs', 'readyPOs', 'vendors', 'receivers', 'invoiceMapByGrItem'));
    }




    public function create($slug)
    {
        $this->healDatabaseColumns();

        $po = \App\Models\PurchaseOrder::with([
            'vendor',
            'items.item.itemUoms',
            'items.item.uom'
        ])->where('po_number', $slug)->firstOrFail();

        $warehouses = \App\Models\Warehouse::orderBy('name')->get();
        $warehouseById = $warehouses->keyBy('id');

        $pendingItems = $po->items->filter(function ($item) use ($po, $warehouses, $warehouseById) {
            $masterItem = $item->item;
            $baseUomId = $masterItem->uom_id ?? null;
            $baseUomDb = \Illuminate\Support\Facades\DB::table('uoms')->where('id', $baseUomId)->first();
            $baseUomName = strtoupper($baseUomDb->name ?? 'PCS');

            $nativePoItem = \Illuminate\Support\Facades\DB::table('purchase_order_items')->where('id', $item->id)->first();
            $poUomId = isset($nativePoItem->uom_id) ? trim($nativePoItem->uom_id) : null;
            $rawPoUom = $nativePoItem->uom ?? $baseUomName;

            $poConvFactor = 1;
            $cleanPoUom = $baseUomName;

            // SMART UOM RESTORER: Temukan nama UOM asli dari Master Data!
            if (!empty($poUomId) && $poUomId != $baseUomId) {
                $matchedAlt = \Illuminate\Support\Facades\DB::table('item_uoms')
                                ->where('id', $poUomId)
                                ->where('item_id', $masterItem->id)
                                ->first();
                if ($matchedAlt) {
                    $poConvFactor = (float) $matchedAlt->conversion_qty;
                    $cleanPoUom = strtoupper(trim($matchedAlt->uom_name));
                }
            }

            // Jika ID gagal, kita lacak berdasarkan angka konversinya
            if ($poConvFactor == 1) {
                if (preg_match('/\(Isi:?\s*([0-9.]+)/i', $rawPoUom, $matches)) {
                    $poConvFactor = (float) $matches[1];
                }

                $tempClean = strtoupper(trim(preg_replace('/ \(Isi:.*\)/i', '', $rawPoUom)));
                $tempClean = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', $tempClean));

                if ($poConvFactor > 1) {
                    $fallbackUom = \Illuminate\Support\Facades\DB::table('item_uoms')
                                    ->where('item_id', $masterItem->id)
                                    ->where('conversion_qty', $poConvFactor)
                                    ->first();
                    if ($fallbackUom) {
                        $cleanPoUom = strtoupper(trim($fallbackUom->uom_name));
                        $poUomId = $fallbackUom->id;
                    } else {
                        $cleanPoUom = $tempClean;
                    }
                } else {
                    $cleanPoUom = $tempClean;
                }
            }

            // Override jika nama korup menjadi PIECES padahal konversi > 1
            if (($cleanPoUom === 'PCS' || $cleanPoUom === 'PIECES' || $cleanPoUom === $baseUomName) && $poConvFactor > 1) {
                $fallbackUom = \Illuminate\Support\Facades\DB::table('item_uoms')
                                    ->where('item_id', $masterItem->id)
                                    ->where('conversion_qty', $poConvFactor)
                                    ->first();
                if ($fallbackUom) {
                    $cleanPoUom = strtoupper(trim($fallbackUom->uom_name));
                }
            }

            $safePoUom = $poConvFactor > 1 ? $cleanPoUom . ' (Isi: ' . $poConvFactor . ' ' . $baseUomName . ')' : $cleanPoUom;
            $sisaPoUom = (float)$item->qty_ordered - (float)($item->qty_received ?? 0);

            $item->sisa_po_uom = $sisaPoUom;
            $item->po_conv_factor = $poConvFactor;
            $item->base_uom_name = $baseUomName;
            $item->clean_po_uom = $cleanPoUom;
            $item->raw_po_uom = $safePoUom;
            $item->uom = $safePoUom;
            $item->uom_id_safe = $poUomId;

            // =========================================================================
            // 🔥 PELACAKAN GUDANG TUJUAN: PO ITEM -> PR ITEM -> ALLOCATION NOTES 🔥
            // =========================================================================
            $prItemDesc = null;
            $prItemRow = null;
            $prItemId = $item->purchase_request_item_id;

            if (empty($prItemId) && !empty($po->purchase_request_id)) {
                $lacakPrItem = \Illuminate\Support\Facades\DB::table('purchase_request_items')
                                ->where('purchase_request_id', $po->purchase_request_id)
                                ->where('item_id', $item->item_id)
                                ->first();
                if ($lacakPrItem) $prItemId = $lacakPrItem->id;
            }

            if (!empty($prItemId)) {
                $prItemRow = \Illuminate\Support\Facades\DB::table('purchase_request_items')->where('id', $prItemId)->first();
                if ($prItemRow) {
                    $prItemDesc = $prItemRow->allocation_notes ?? $prItemRow->notes ?? $prItemRow->description ?? null;
                }
            }

            // 1. Cek warehouse_id dari PO Item terlebih dahulu, lalu PR Item
            $expectedWhId = null;
            if (!empty($nativePoItem->warehouse_id)) {
                $expectedWhId = (int) $nativePoItem->warehouse_id;
            } elseif ($prItemRow && !empty($prItemRow->warehouse_id)) {
                $expectedWhId = (int) $prItemRow->warehouse_id;
            }

            // 2. Fallback: jika warehouse_id masih kosong, cocokkan nama gudang dari teks allocation_notes
            $allocationSourceText = $nativePoItem->allocation_notes ?? $prItemDesc ?? '';
            if (empty($expectedWhId) && !empty($allocationSourceText)) {
                foreach ($warehouses as $w) {
                    if (stripos($allocationSourceText, $w->name) !== false) {
                        $expectedWhId = $w->id;
                        break;
                    }
                }
            }

            $expectedWhName = ($expectedWhId && $warehouseById->has($expectedWhId))
                ? $warehouseById->get($expectedWhId)->name
                : null;

            $item->expected_warehouse_id = $expectedWhId;
            $item->expected_warehouse_name = $expectedWhName;

            $isFromSmartRestock = false;
            $poNotes = strtolower($po->notes ?? '');
            $poDesc = strtolower($po->description ?? '');

            if (str_contains($poNotes, 'auto-restock') || str_contains($poDesc, 'auto-restock') || str_contains($poNotes, 'smart restock') || str_contains($poNotes, 'rombongan')) {
                $isFromSmartRestock = true;
            }
            if (!empty($allocationSourceText) && str_contains(strtolower($allocationSourceText), 'alokasi')) {
                $isFromSmartRestock = true;
            }

            if ($isFromSmartRestock) {
                $item->is_smart_restock = true;
                if (!empty($allocationSourceText) && str_contains(strtolower($allocationSourceText), 'alokasi')) {
                    $item->final_description = $allocationSourceText;
                } elseif (!empty($expectedWhName)) {
                    $item->final_description = "Rincian Alokasi:\n- Dialokasikan untuk " . $expectedWhName;
                } else {
                    $item->final_description = "Rincian Alokasi:\n- Dialokasikan untuk Gudang Utama";
                }
            } else {
                $item->is_smart_restock = false;
                $item->final_description = $item->description ?? $item->notes ?? '-';
            }

            return round($sisaPoUom, 4) > 0;
        });

        if ($pendingItems->isEmpty()) {
            return redirect()->route('po.show', $slug)->with('error', 'Semua barang pada PO ini sudah diterima penuh.');
        }

        $conditions = \App\Models\ItemCondition::where('is_active', true)->get();

        return view('gr.create', compact('po', 'pendingItems', 'conditions', 'warehouses'));
    }




    // =========================================================================
    // STORE: SIMPAN PENERIMAAN BARANG (ANTI FOREIGN KEY CRASH)
    // =========================================================================
    public function store(Request $request, $slug, \App\Services\SystemSettingService $settingService)
    {
        $this->healDatabaseColumns();

        $request->validate([
            'receipt_date'         => 'required|date|before_or_equal:today',
            'delivery_note_number' => 'required|string|max:255',
            'attachments'          => 'nullable|array',
            'attachments.*'        => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'items'                => 'required|array',
            'items.*.qty_received' => 'required|numeric|min:0',
            'items.*.condition_id' => 'required|exists:item_conditions,id',
            'items.*.sn'           => 'nullable|array',
            'items.*.warehouse_id' => 'nullable|exists:warehouses,id',
            'items.*.uom_id'       => 'nullable|string',
        ]);

        $warehouse = \App\Models\Warehouse::find($request->warehouse_id);
        if ($warehouse && $warehouse->is_frozen) {
            return back()->withInput()->with('error', "GAGAL: Gudang {$warehouse->name} sedang dalam status DIBEKUKAN (Stock Opname). Anda tidak dapat mengeluarkan/memasukkan barang dari gudang ini sampai proses audit selesai!");
        }

        try {
            $newGrNumber = DB::transaction(function () use ($request, $slug, $settingService) {
                $po = \App\Models\PurchaseOrder::with('items')->where('po_number', $slug)->firstOrFail();
                $grNumber = \App\Services\DocumentNumberService::gr($po->bill_to_company_id, $request->receipt_date);
// Hasil: GR-PND-20261126-0001

                $gr = \App\Models\GoodsReceipt::create([
                    'purchase_order_id'    => $po->id,
                    'gr_number'            => $grNumber,
                    'delivery_note_number' => $request->delivery_note_number,
                    'received_date'        => $request->receipt_date,
                    'received_by'          => auth()->id(),
                    'notes'                => $request->notes,
                ]);

                if ($request->hasFile('attachments')) {
                    $safeGrNumber = str_replace('/', '-', $grNumber);
                    $basePath = $settingService->getAttachmentPath('GR');
                    $targetFolder = $basePath . '/' . $safeGrNumber;
                    $flatFiles = \Illuminate\Support\Arr::flatten([$request->file('attachments')]);

                    foreach ($flatFiles as $file) {
                        if ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid()) {
                            $originalName = $file->getClientOriginalName();
                            $filename = time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName);
                            $path = $file->storeAs($targetFolder, $filename, 'public');
                            \App\Models\GoodsReceiptAttachment::create([
                                'goods_receipt_id' => $gr->id,
                                'file_name' => $originalName,
                                'file_path' => str_replace('\\', '/', $path)
                            ]);
                        }
                    }
                }

                foreach ($request->items as $itemId => $data) {
                    $inputQty = (float) $data['qty_received'];
                    $targetWarehouseId = !empty($data['warehouse_id']) ? $data['warehouse_id'] : 1;

                    if ($inputQty > 0) {
                        $poItem = \App\Models\PurchaseOrderItem::findOrFail($itemId);
                        $masterItem = \App\Models\Item::with('uom')->findOrFail($data['item_id']);
                        $baseUomId = optional($masterItem)->uom_id;
                        $baseUomName = strtoupper(optional($masterItem->uom)->name ?? 'PCS');

                        $nativePoItem = \Illuminate\Support\Facades\DB::table('purchase_order_items')->where('id', $poItem->id)->first();
                        $poUomId = isset($nativePoItem->uom_id) ? trim($nativePoItem->uom_id) : null;

                        $poConvFactor = 1;
                        if (!empty($poUomId) && $poUomId != $baseUomId) {
                            $matchedAlt = \Illuminate\Support\Facades\DB::table('item_uoms')
                                            ->where('id', $poUomId)
                                            ->where('item_id', $masterItem->id)
                                            ->first();
                            if ($matchedAlt) $poConvFactor = (float) $matchedAlt->conversion_qty;
                        } else {
                            $rawPoUom = $nativePoItem->uom ?? '';
                            if (preg_match('/\(Isi:?\s*([0-9.]+)/i', $rawPoUom, $matches)) {
                                $poConvFactor = (float) $matches[1];
                            }
                        }
                        $poConvFactorSafe = $poConvFactor > 0 ? $poConvFactor : 1;

                        // 🔥 KUNCI PERBAIKAN: SATPAM PENYARING UOM ID 🔥
                        $inputConvFactor = 1;
                        $rawInputId = isset($data['uom_id']) ? trim($data['uom_id']) : null;
                        $inputId = is_numeric($rawInputId) ? (int)$rawInputId : null;

                        $validUomId = null;
                        $finalUomString = $baseUomName;

                        if (!empty($inputId)) {
                            // Cek apakah ID benar-benar milik tabel alternatif (item_uoms)
                            $uomDb = \Illuminate\Support\Facades\DB::table('item_uoms')
                                        ->where('id', $inputId)
                                        ->where('item_id', $masterItem->id)
                                        ->first();
                            if ($uomDb) {
                                $validUomId = $uomDb->id; // ID Valid, Lolos!
                                $inputConvFactor = (float) $uomDb->conversion_qty;
                                $cleanInputName = strtoupper($uomDb->uom_name);
                                $finalUomString = $inputConvFactor > 1 ? "{$cleanInputName} (ISI: {$inputConvFactor} {$baseUomName})" : $cleanInputName;
                            }
                        }

                        // Jika gagal diverifikasi, fallback ke string aman dan NULL kan ID nya
                        if (empty($validUomId)) {
                            $rawUomStr = $data['uom'] ?? (!is_numeric($rawInputId) && !empty($rawInputId) ? $rawInputId : '');
                            if (empty($rawUomStr)) $rawUomStr = $nativePoItem->uom ?? $baseUomName;

                            if (preg_match('/\(Isi:?\s*([0-9.]+)/i', $rawUomStr, $matches)) {
                                $inputConvFactor = (float) $matches[1];
                                $cleanStr = trim(preg_replace('/\(.*\)/i', '', $rawUomStr));
                                $finalUomString = "{$cleanStr} (ISI: {$inputConvFactor} {$baseUomName})";
                            } else {
                                $cleanStr = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', $rawUomStr));
                                $finalUomString = !empty($cleanStr) ? strtoupper($cleanStr) : $baseUomName;
                            }
                        }
                        // 🔥 BATAS SATPAM 🔥

                        $baseQtyReceived = $inputQty * $inputConvFactor;
                        $qtyYangMemotongPO = $baseQtyReceived / $poConvFactorSafe;

                        $poItem->qty_received = (float)($poItem->qty_received ?? 0) + $qtyYangMemotongPO;
                        $poItem->save();

                        $hargaDariPO = (float) ($poItem->unit_price ?? 0);
                        $hargaDasarPerPiece = $hargaDariPO / $poConvFactorSafe;

                        $rawSnList = $data['sn'] ?? [];
                        $autoCount = 0;
                        foreach ($rawSnList as $sn) {
                            if (strtoupper(trim($sn)) === '[AUTO]') $autoCount++;
                        }

                        $generatedSns = [];
                        if ($autoCount > 0) $generatedSns = $this->generateSnBatch($masterItem->code, $autoCount);

                        $finalSnList = [];
                        $autoIdx = 0;
                        foreach ($rawSnList as $sn) {
                            if (strtoupper(trim($sn)) === '[AUTO]') {
                                $finalSnList[] = $generatedSns[$autoIdx] ?? ($masterItem->code . '-ERR-' . uniqid());
                                $autoIdx++;
                            } else {
                                $finalSnList[] = trim($sn);
                            }
                        }
                        $finalSnList = array_filter($finalSnList);

                        if (isset($masterItem->is_trackable) && $masterItem->is_trackable) {
                            foreach ($finalSnList as $sn) {
                                \DB::table('item_serials')->insert([
                                    'item_id'          => $masterItem->id,
                                    'goods_receipt_id' => $gr->id,
                                    'warehouse_id'     => $targetWarehouseId,
                                    'serial_number'    => $sn,
                                    'status'           => 'AVAILABLE',
                                    'created_at'       => now(),
                                    'updated_at'       => now(),
                                ]);
                            }
                        }

                        $catatanAsli = $data['notes'] ?? null;

                        // Insert Tervalidasi Anti Crash
                        \Illuminate\Support\Facades\DB::table('goods_receipt_items')->insert([
                            'goods_receipt_id'       => $gr->id,
                            'purchase_order_item_id' => $poItem->id,
                            'item_id'                => $data['item_id'],
                            'qty_received'           => $inputQty,
                            'uom_id'                 => $validUomId, // 🔥 ID SUDAH TERFILTER AMAN 🔥
                            'uom'                    => $finalUomString,
                            'condition_id'           => $data['condition_id'],
                            'notes'                  => $catatanAsli,
                            'created_at'             => now(),
                            'updated_at'             => now()
                        ]);

                        if ($masterItem->is_stockable ?? true) {
                            $globalBalanceBefore = (float) $masterItem->current_stock;
                            $namaSpesifik = strip_tags($poItem->description ?? $masterItem->name);

                            $noteMutasi = "Masuk: {$namaSpesifik} (Terima Fisik: {$inputQty} {$finalUomString})";

                            if ($catatanAsli) {
                                $noteMutasi .= " - " . \Illuminate\Support\Str::limit(strip_tags($catatanAsli), 100);
                            }

                            $invStock = \App\Models\InventoryStock::where('item_id', $masterItem->id)
                                                                  ->where('warehouse_id', $targetWarehouseId)
                                                                  ->first();

                            if (!$invStock) {
                                $invStock = \App\Models\InventoryStock::create([
                                    'company_id'   => $po->bill_to_company_id,
                                    'warehouse_id' => $targetWarehouseId,
                                    'item_id'      => $masterItem->id,
                                    'stock_qty'    => 0,
                                    'unit_price'   => $hargaDasarPerPiece,
                                ]);
                            }

                            $balanceBefore = (float) $invStock->stock_qty;
                            $balanceAfter  = $balanceBefore + $baseQtyReceived;

                            try {
                                \App\Models\InventoryMovement::create([
                                    'inventory_stock_id' => $invStock->id,
                                    'type'               => 'IN',
                                    'qty'                => $baseQtyReceived,
                                    'balance_before'     => $balanceBefore,
                                    'balance_after'      => $balanceAfter,
                                    'reference_number'   => $grNumber,
                                    'notes'              => $noteMutasi,
                                    'created_by'         => auth()->id(),
                                ]);
                            } catch (\Exception $e) {}

                            \App\Models\StockMutation::create([
                                'item_id'          => $masterItem->id,
                                'warehouse_id'     => $targetWarehouseId,
                                'type'             => 'IN',
                                'qty'              => $baseQtyReceived,
                                'balance_before'   => $globalBalanceBefore,
                                'balance_after'    => $globalBalanceBefore + $baseQtyReceived,
                                'reference_number' => $grNumber,
                                'notes'            => $noteMutasi,
                                'created_by'       => auth()->id(),
                            ]);

                            $invStock->update([
                                'stock_qty'  => $balanceAfter,
                                'unit_price' => $hargaDasarPerPiece > 0 ? $hargaDasarPerPiece : $invStock->unit_price
                            ]);

                            $masterItem->update(['current_stock' => $globalBalanceBefore + $baseQtyReceived]);
                        }
                    }
                }

                $po->refresh();
                $allFullyReceived = true;
                foreach ($po->items as $item) {
                    if (round((float) ($item->qty_received ?? 0), 4) < round((float) $item->qty_ordered, 4)) {
                        $allFullyReceived = false;
                        break;
                    }
                }

                if ($allFullyReceived) {
                    $statusTarget = \App\Models\Status::where('type', 'PO')
                        ->where(function ($q) {
                            $q->whereIn('slug', ['fully_received', 'completed'])
                              ->orWhere('name', 'like', '%Selesai%')
                              ->orWhere('name', 'like', '%Full%');
                        })
                        ->first();
                } else {
                    $statusTarget = \App\Models\Status::where('type', 'PO')
                        ->where(function ($q) {
                            $q->whereIn('slug', ['partial_receipt', 'partial_received', 'partial_po'])
                              ->orWhere('name', 'like', '%Parsial%')
                              ->orWhere('name', 'like', '%Partial%');
                        })
                        ->first();
                }

                if ($statusTarget) {
                    $po->update(['status_id' => $statusTarget->id]);
                }

                return $grNumber;
            });

            return redirect()->route('gr.index')->with([
                'success'   => 'Penerimaan Barang berhasil disimpan!',
                'print_url' => route('gr.print_vendor', $newGrNumber)
            ]);

        } catch (\Exception $e) {
            \Log::error('Error Simpan GR: ' . $e->getMessage() . " di baris " . $e->getLine());
            return back()->withInput()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    private function getPoUomDisplay($nativePoItem, $masterItem)
    {
        $baseUomName = strtoupper(trim(optional($masterItem->uom)->name ?? 'PCS'));
        if (!$nativePoItem) return $baseUomName;

        $conv = 1;
        $cleanUom = $baseUomName;

        if (!empty($nativePoItem->uom_id) && $nativePoItem->uom_id != optional($masterItem)->uom_id) {
            $matchedAlt = \Illuminate\Support\Facades\DB::table('item_uoms')
                            ->where('id', $nativePoItem->uom_id)
                            ->where('item_id', $masterItem->id)
                            ->first();
            if ($matchedAlt) {
                $conv = (float)$matchedAlt->conversion_qty;
                $cleanUom = strtoupper(trim($matchedAlt->uom_name));
                return $conv > 1 ? "{$cleanUom} (Isi: {$conv} {$baseUomName})" : $cleanUom;
            }
        }

        $rawUom = $nativePoItem->uom ?? '';
        if (empty($rawUom)) return $baseUomName;

        if (preg_match('/\(Isi:?\s*([0-9.]+)/i', $rawUom, $matches)) {
            $conv = (float)$matches[1];
        }

        $tempClean = trim(preg_replace('/ \(Isi:.*\)/i', '', $rawUom));
        $tempClean = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', $tempClean));

        if ($conv > 1) {
            $fallbackUom = \Illuminate\Support\Facades\DB::table('item_uoms')
                        ->where('item_id', $masterItem->id)
                        ->where('conversion_qty', $conv)
                        ->first();
            if ($fallbackUom) {
                $cleanUom = strtoupper(trim($fallbackUom->uom_name));
            } else {
                $cleanUom = strtoupper($tempClean);
            }
            return "{$cleanUom} (Isi: {$conv} {$baseUomName})";
        }

        return strtoupper($tempClean);
    }

    private function getGrUomDisplay($nativeGrItem, $masterItem, $baseUomName)
    {
        $baseUomNameUpper = strtoupper(trim($baseUomName));
        if (!$nativeGrItem) return $baseUomNameUpper;

        if (!empty($nativeGrItem->uom_id) && $nativeGrItem->uom_id != optional($masterItem)->uom_id) {
            $matchedAlt = \Illuminate\Support\Facades\DB::table('item_uoms')
                            ->where('id', $nativeGrItem->uom_id)
                            ->where('item_id', $masterItem->id)
                            ->first();
            if ($matchedAlt) {
                $conv = (float)$matchedAlt->conversion_qty;
                $cleanUom = strtoupper(trim($matchedAlt->uom_name));
                return $conv > 1 ? "{$cleanUom} (Isi: {$conv} {$baseUomNameUpper})" : $cleanUom;
            }
        }

        $rawUom = $nativeGrItem->uom ?? '';
        if (empty($rawUom)) return $baseUomNameUpper;

        return trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', $rawUom));
    }

    public function show($slug) {
        $this->healDatabaseColumns();

        $gr = \App\Models\GoodsReceipt::with([
            'purchaseOrder.vendor', 'purchaseOrder.company', 'items.item.uom',
            'items.item.itemUoms', 'items.purchaseOrderItem', 'items.condition', 'attachments'
        ])->where('gr_number', $slug)->firstOrFail();

        $receiverName = '-';
        if ($gr->received_by) {
            $user = \Illuminate\Support\Facades\DB::table('users')->where('id', $gr->received_by)->first();
            if ($user) $receiverName = $user->name;
        }
        $gr->receiver_name_display = $receiverName;

        $warehouseNames = [];
        foreach ($gr->items as $grItem) {
            $masterItem = $grItem->item;
            $baseUomName = optional(optional($masterItem)->uom)->name ?? 'PCS';

            if ($grItem->purchase_order_item_id) {
                $nativePoItem = \Illuminate\Support\Facades\DB::table('purchase_order_items')->where('id', $grItem->purchase_order_item_id)->first();
                $grItem->clean_po_uom_name = $this->getPoUomDisplay($nativePoItem, $masterItem);
            } else {
                $grItem->clean_po_uom_name = $baseUomName;
            }

            $nativeGrItem = \Illuminate\Support\Facades\DB::table('goods_receipt_items')->where('id', $grItem->id)->first();
            $grItem->clean_uom_name = $this->getGrUomDisplay($nativeGrItem, $masterItem, $baseUomName);

            $grItem->sn_list = \Illuminate\Support\Facades\DB::table('item_serials')
                ->where('goods_receipt_id', $gr->id)
                ->where('item_id', $grItem->item_id)
                ->pluck('serial_number')
                ->toArray();

            $whName = 'Gudang Utama / Default';

            try {
                $mutation = \Illuminate\Support\Facades\DB::table('stock_mutations')
                    ->where('reference_number', $gr->gr_number)
                    ->where('item_id', $grItem->item_id)
                    ->where('type', 'IN')
                    ->first();

                if ($mutation && $mutation->warehouse_id) {
                    $wh = \Illuminate\Support\Facades\DB::table('warehouses')->where('id', $mutation->warehouse_id)->first();
                    if ($wh) {
                        $whName = $wh->name;
                    }
                } else {
                    $poItem = $grItem->purchaseOrderItem;
                    if ($poItem && $poItem->purchase_request_item_id) {
                        $prItem = \Illuminate\Support\Facades\DB::table('purchase_request_items')->where('id', $poItem->purchase_request_item_id)->first();
                        if ($prItem && $prItem->allocation_notes) {
                            if (preg_match('/untuk\s+(Gudang.*?)(?:\n|\r|,|$)/i', $prItem->allocation_notes, $matches)) {
                                $whName = trim($matches[1]);
                            }
                        }
                    }
                }
            } catch (\Exception $e) {}

            $grItem->warehouse_name_display = $whName;
            $warehouseNames[] = $whName;
        }

        $uniqueWarehouses = collect($warehouseNames)->unique();
        $globalWarehouse = $uniqueWarehouses->count() > 1 ? 'Multi-Gudang (Lihat Tabel)' : ($uniqueWarehouses->first() ?? 'Gudang Utama');

        return view('gr.show', compact('gr', 'globalWarehouse'));
    }

    public function printVendor($slug) {
        $gr = \App\Models\GoodsReceipt::with([
            'items.item.itemUoms', 'items.purchaseOrderItem', 'purchaseOrder.vendor',
            'purchaseOrder.company', 'items.condition'
        ])->where('gr_number', $slug)->firstOrFail();

        foreach ($gr->items as $grItem) {
            $masterItem = $grItem->item;
            $baseUomName = optional(optional($masterItem)->uom)->name ?? 'PCS';

            if ($grItem->purchase_order_item_id) {
                $nativePoItem = \Illuminate\Support\Facades\DB::table('purchase_order_items')->where('id', $grItem->purchase_order_item_id)->first();
                $grItem->clean_po_uom_name = $this->getPoUomDisplay($nativePoItem, $masterItem);
            } else {
                $grItem->clean_po_uom_name = $baseUomName;
            }

            $nativeGrItem = \Illuminate\Support\Facades\DB::table('goods_receipt_items')->where('id', $grItem->id)->first();
            $grItem->clean_uom_name = $this->getGrUomDisplay($nativeGrItem, $masterItem, $baseUomName);
            $grItem->uom = $grItem->clean_uom_name;

            $grItem->sn_list = \Illuminate\Support\Facades\DB::table('item_serials')
                ->where('goods_receipt_id', $gr->id)
                ->where('item_id', $grItem->item_id)
                ->pluck('serial_number')
                ->toArray();

            $whName = 'Gudang Utama / Default';
            try {
                $mutation = \Illuminate\Support\Facades\DB::table('stock_mutations')
                    ->where('reference_number', $gr->gr_number)
                    ->where('item_id', $grItem->item_id)
                    ->where('type', 'IN')
                    ->first();

                if ($mutation && $mutation->warehouse_id) {
                    $wh = \Illuminate\Support\Facades\DB::table('warehouses')->where('id', $mutation->warehouse_id)->first();
                    if ($wh) $whName = $wh->name;
                }
            } catch (\Exception $e) {}
            $grItem->warehouse_name_display = $whName;
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('gr.print_vendor', compact('gr'))->setPaper('A4', 'portrait');
        return $pdf->stream('GR_Vendor_' . str_replace('/', '_', $gr->gr_number) . '.pdf');
    }

    public function printInternal($slug) {
        $gr = \App\Models\GoodsReceipt::with([
            'items.item.itemUoms', 'items.purchaseOrderItem', 'purchaseOrder.vendor',
            'purchaseOrder.company', 'items.condition'
        ])->where('gr_number', $slug)->firstOrFail();

        foreach ($gr->items as $grItem) {
            $masterItem = $grItem->item;
            $baseUomName = optional(optional($masterItem)->uom)->name ?? 'PCS';

            if ($grItem->purchase_order_item_id) {
                $nativePoItem = \Illuminate\Support\Facades\DB::table('purchase_order_items')->where('id', $grItem->purchase_order_item_id)->first();
                $grItem->clean_po_uom_name = $this->getPoUomDisplay($nativePoItem, $masterItem);
            } else {
                $grItem->clean_po_uom_name = $baseUomName;
            }

            $nativeGrItem = \Illuminate\Support\Facades\DB::table('goods_receipt_items')->where('id', $grItem->id)->first();
            $grItem->clean_uom_name = $this->getGrUomDisplay($nativeGrItem, $masterItem, $baseUomName);
            $grItem->uom = $grItem->clean_uom_name;

            $grItem->sn_list = \Illuminate\Support\Facades\DB::table('item_serials')
                ->where('goods_receipt_id', $gr->id)
                ->where('item_id', $grItem->item_id)
                ->pluck('serial_number')
                ->toArray();

            $whName = 'Gudang Utama / Default';
            try {
                $mutation = \Illuminate\Support\Facades\DB::table('stock_mutations')
                    ->where('reference_number', $gr->gr_number)
                    ->where('item_id', $grItem->item_id)
                    ->where('type', 'IN')
                    ->first();

                if ($mutation && $mutation->warehouse_id) {
                    $wh = \Illuminate\Support\Facades\DB::table('warehouses')->where('id', $mutation->warehouse_id)->first();
                    if ($wh) $whName = $wh->name;
                }
            } catch (\Exception $e) {}
            $grItem->warehouse_name_display = $whName;
        }

        $groupedItems = $gr->items->groupBy('warehouse_name_display');
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('gr.print_internal', compact('gr', 'groupedItems'))->setPaper('A4', 'portrait');
        return $pdf->stream('GR_Internal_' . str_replace('/', '_', $gr->gr_number) . '.pdf');
    }


    public function print($slug) {
        $gr = \App\Models\GoodsReceipt::with([
            'items.item.itemUoms', 'items.purchaseOrderItem', 'purchaseOrder.vendor',
            'purchaseOrder.company', 'receiver', 'items.condition'
        ])->where('gr_number', $slug)->firstOrFail();

        foreach ($gr->items as $grItem) {
            $masterItem = $grItem->item;
            $baseUomName = optional(optional($masterItem)->uom)->name ?? 'PCS';

            if ($grItem->purchase_order_item_id) {
                $nativePoItem = \Illuminate\Support\Facades\DB::table('purchase_order_items')->where('id', $grItem->purchase_order_item_id)->first();
                $grItem->clean_po_uom_name = $this->getPoUomDisplay($nativePoItem, $masterItem);
            } else {
                $grItem->clean_po_uom_name = $baseUomName;
            }

            $nativeGrItem = \Illuminate\Support\Facades\DB::table('goods_receipt_items')->where('id', $grItem->id)->first();
            $grItem->clean_uom_name = $this->getGrUomDisplay($nativeGrItem, $masterItem, $baseUomName);
            $grItem->uom = $grItem->clean_uom_name;

            $grItem->sn_list = \Illuminate\Support\Facades\DB::table('item_serials')
                ->where('goods_receipt_id', $gr->id)
                ->where('item_id', $grItem->item_id)
                ->pluck('serial_number')
                ->toArray();

            $whName = 'Gudang Utama / Default';
            try {
                $mutation = \Illuminate\Support\Facades\DB::table('stock_mutations')
                    ->where('reference_number', $gr->gr_number)
                    ->where('item_id', $grItem->item_id)
                    ->where('type', 'IN')
                    ->first();

                if ($mutation && $mutation->warehouse_id) {
                    $wh = \Illuminate\Support\Facades\DB::table('warehouses')->where('id', $mutation->warehouse_id)->first();
                    if ($wh) $whName = $wh->name;
                }
            } catch (\Exception $e) {}
            $grItem->warehouse_name_display = $whName;
        }

        $groupedItems = $gr->items->groupBy('warehouse_name_display');
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('gr.print', compact('gr', 'groupedItems'))->setPaper('A4', 'portrait');
        return $pdf->stream('Goods_Receipt_' . str_replace('/', '_', $gr->gr_number) . '.pdf');
    }



    public function printLabels($slug) {
        $gr = \App\Models\GoodsReceipt::with([
            'po.company',
            'items.item',
            'items.purchaseOrderItem'
        ])->where('gr_number', $slug)->firstOrFail();

        $labelItems = $gr->items->filter(function ($grItem) {
            return $grItem->item && $grItem->item->is_trackable;
        });

        if ($labelItems->isEmpty()) {
            return back()->with('error', 'Tidak ada Inventaris yang perlu dicetak label SN-nya pada dokumen GR ini.');
        }

        return view('gr.print_labels', compact('gr', 'labelItems'));
    }
}
