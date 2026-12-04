<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\GoodsIssueReturn;
use App\Models\GoodsIssueReturnItem;
use App\Models\Item;
use App\Models\Warehouse;
use App\Models\InventoryStock;
use App\Models\StockMutation;
use App\Services\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GoodsIssueReturnController extends Controller
{

    public function index(Request $request)
    {
        $search      = trim((string)$request->input('search'));
        $warehouseId =$request->input('warehouse_id');
        $department  =$request->input('department');
        $dateFrom    =$request->input('date_from');
        $dateTo      =$request->input('date_to');

        $returns = GoodsIssueReturn::with([
                'goodsIssue',
                'receiver',
                'warehouse',
                'items.item',
                'items.goodsIssueItem',
            ])
            ->when($search !== '', function ($query) use ($search) {$query->where(function ($q) use ($search) {
                    $q->where('return_number', 'like', "\%{$search}%")
                      ->orWhere('returned_by_name', 'like', "%{$search}%")
                      ->orWhere('notes', 'like', "%{$search}%")
                      ->orWhereHas('goodsIssue', function ($gi) use ($search) {
                          $gi->where('gi_number', 'like', "\%{$search}%")
                             ->orWhere('department', 'like', "%{$search}%");
                      })
                      ->orWhereHas('items', function ($retItem) use ($search) {
                          $retItem->where('item_name', 'like', "\%{$search}%")
                                  ->orWhere('notes', 'like', "%{$search}%")
                                  ->orWhereHas('item', function ($i) use ($search) {
                                      $i->where('name', 'like', "\%{$search}%")
                                        ->orWhere('code', 'like', "%{$search}%");
                                  });
                      });
                });
            })
            ->when($warehouseId, function ($query) use ($warehouseId) {
                $query->where('warehouse_id',$warehouseId);
            })
            ->when($department, function ($query) use ($department) {
                $query->whereHas('goodsIssue', fn($gi) => $gi->where('department',$department));
            })
            ->when($dateFrom, function ($query) use ($dateFrom) {
                $query->whereDate('return_date', '>=',$dateFrom);
            })
            ->when($dateTo, function ($query) use ($dateTo) {
                $query->whereDate('return_date', '<=',$dateTo);
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $warehouses  = \App\Models\Warehouse::orderBy('name')->get();$departments = \App\Models\GoodsIssue::whereIn('id', GoodsIssueReturn::select('goods_issue_id'))
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        return view('goods_issue_returns.index', compact(
            'returns',
            'search',
            'warehouses',
            'departments'
        ));
    }


    public function create($gi_id)
    {
        $gi = GoodsIssue::with('items.item')->findOrFail($gi_id);

        $returnableItems = $gi->items->filter(function ($item) {
            $sisaBisaRetur = $item->qty_issued - ($item->qty_returned ?? 0);
            return $sisaBisaRetur > 0;
        });

        if ($returnableItems->isEmpty()) {
            return redirect()->route('goods-issues.show', $gi_id)
                ->with('error', 'Semua barang dari pengeluaran ini sudah dikembalikan penuh. Tidak ada yang bisa diretur lagi.');
        }

        $warehouses = Warehouse::orderBy('name', 'asc')->get();
        $asalGudangId = $gi->warehouse_id ?? null;

        if (!$asalGudangId) {
            $mutasiPengeluaran = \App\Models\StockMutation::where('reference_number', $gi->gi_number)
                                    ->where('type', 'OUT')->first();
            if ($mutasiPengeluaran) $asalGudangId = $mutasiPengeluaran->warehouse_id;
        }

        $userPenerima = \App\Models\User::where('name', $gi->requester_name)->first();
        $assignedToId = $userPenerima ? $userPenerima->id : null;

        foreach ($returnableItems as $giItem) {
            if ($giItem->item) {
                $giItem->held_assets = collect();
                $giItem->held_sns = [];

                // 1. CARI ASET TETAP
                $assets = \App\Models\FixedAsset::where('item_id', $giItem->item_id)
                                        ->where('assigned_to', $assignedToId)
                                        ->where('status_id', 31)->get();

                if ($assets->isEmpty() && !empty($giItem->notes)) {
                    preg_match_all('/AST[-\/][0-9]{4}[-\/][0-9]{2}[-\/][0-9]{4}|AST-[0-9]{8}-[0-9]{4}/', $giItem->notes, $matches);
                    if (!empty($matches[0])) {
                        $assets = \App\Models\FixedAsset::whereIn('asset_number', $matches[0])->get();
                    }
                }
                $giItem->held_assets = $assets;

                // 2. CARI SERIAL NUMBER (MINOR ASSET)
                $empInvs = \App\Models\EmployeeInventory::where('employee_name', $gi->requester_name)
                                    ->where('item_id', $giItem->item_id)
                                    ->where('qty', '>', 0)
                                    ->get();

                $allSns = [];
                foreach ($empInvs as $inv) {
                    if (preg_match('/\[SN:\s*(.*?)\]/', $inv->specific_details, $m)) {
                        $allSns[] = trim($m[1]);
                    } else {
                        $allSns[] = trim($inv->specific_details);
                    }
                }

                if (empty($allSns) && !empty($giItem->notes)) {
                    if (preg_match('/SN[^\:]*:\s*(.*?)(?:\s*\||$)/i', $giItem->notes, $match)) {
                        $extractedSns = array_filter(array_map('trim', explode(',', $match[1])));
                        foreach ($extractedSns as $sn) {
                            if (!preg_match('/\(\+[0-9]+/i', $sn)) $allSns[] = $sn;
                        }
                    }
                }
                $giItem->held_sns = array_unique($allSns);
            }
        }

        return view('goods_issue_returns.create', compact('gi', 'returnableItems', 'warehouses', 'asalGudangId'));
    }

    public function store(Request $request, $gi_id)
    {
        $request->validate([
            'warehouse_id'         => 'required|exists:warehouses,id',
            'return_date'          => 'required|date|before_or_equal:today',
            'returned_by_name'     => 'required|string|max:255',
            'notes'                => 'nullable|string',
            'items'                => 'required|array|min:1',
            'items.*.gi_item_id'   => 'required|exists:goods_issue_items,id',
            'items.*.qty_returned' => 'required|numeric|min:0',
        ]);

        $targetWarehouse = Warehouse::find($request->warehouse_id);
        if ($targetWarehouse && $targetWarehouse->is_frozen) {
            return back()->withInput()->with('error', "GAGAL: Gudang {$targetWarehouse->name} sedang dalam status DIBEKUKAN (Stock Opname). Anda tidak dapat memasukkan barang ke gudang ini sampai proses audit selesai!");
        }

        try {
            $newReturn = null;

            DB::transaction(function () use ($request, $gi_id, &$newReturn) {
                $gi = GoodsIssue::findOrFail($gi_id);
                $targetWarehouseId = $request->warehouse_id;
                $companyId = auth()->user()->company_id ?? null;

                // Generate nomor dokumen seragam via DocumentNumberService (RET-GI-{PT}-{YYYYMMDD}-{0001})
                $retNumber = DocumentNumberService::giReturn($companyId, $request->return_date);

                $newReturn = GoodsIssueReturn::create([
                    'goods_issue_id'   => $gi->id,
                    'warehouse_id'     => $targetWarehouseId,
                    'return_number'    => $retNumber,
                    'return_date'      => $request->return_date,
                    'returned_by_name' => $request->returned_by_name,
                    'received_by'      => auth()->id(),
                    'notes'            => $request->notes,
                ]);

                $totalProcessedItems = 0;

                foreach ($request->items as $data) {
                    $qtyReturnedInput = (float) ($data['qty_returned'] ?? 0);
                    if ($qtyReturnedInput <= 0) continue;

                    $totalProcessedItems++;
                    $giItem = GoodsIssueItem::findOrFail($data['gi_item_id']);
                    $masterItem = Item::with('itemUoms', 'uom')->lockForUpdate()->findOrFail($giItem->item_id);
                    $baseUomName = optional($masterItem->uom)->name ?? 'PCS';

                    $rawGiUom = $giItem->getRawOriginal('uom') ?: 'PCS';
                    $giConvFactor = 1;
                    if (preg_match('/Isi\s*([0-9.]+)/i', $rawGiUom, $matches)) {
                        $giConvFactor = (float) $matches[1];
                    } elseif ($giItem->uom_id) {
                        $giUomDb = collect($masterItem->itemUoms)->where('id', $giItem->uom_id)->first();
                        if ($giUomDb) $giConvFactor = (float) $giUomDb->conversion_qty;
                    }

                    $inputUom = $data['uom'] ?? $rawGiUom;
                    $cleanInputUom = trim(preg_replace('/ \(Isi:?.*\)/i', '', $inputUom));
                    $inputConvFactor = 1;
                    $inputUomDb = collect($masterItem->itemUoms)->where('uom_name', $cleanInputUom)->first();

                    if (preg_match('/Isi\s*([0-9.]+)/i', $inputUom, $matches)) {
                        $inputConvFactor = (float) $matches[1];
                    } elseif ($inputUomDb) {
                        $inputConvFactor = (float) $inputUomDb->conversion_qty;
                    }

                    $baseQtyReturned = $qtyReturnedInput * $inputConvFactor;
                    $baseQtyIssuedSoFar = $giItem->qty_issued * $giConvFactor;
                    $baseQtyReturnedSoFar = ($giItem->qty_returned ?? 0) * $giConvFactor;

                    $sisaBaseBolehRetur = round($baseQtyIssuedSoFar - $baseQtyReturnedSoFar, 4);

                    if (round($baseQtyReturned, 4) > $sisaBaseBolehRetur) {
                        throw new \Exception("Gagal! Anda meretur {$baseQtyReturned} {$baseUomName}, padahal sisa maksimal yang boleh diretur untuk '{$masterItem->name}' hanya {$sisaBaseBolehRetur} {$baseUomName}.");
                    }

                    $finalUomString = $cleanInputUom;
                    if ($inputConvFactor > 1) {
                        $finalUomString .= ' (Isi ' . (float)$inputConvFactor . ' ' . $baseUomName . ')';
                    }

                    // Ekstrak referensi GR asal dari catatan GoodsIssueItem agar jejak batch GR tersambung kembali ke RTV
                    $grRefText = '';
                    if (preg_match_all('/Ref GR:\s*([A-Z0-9\-\/]+)/i', $giItem->notes ?? '', $grMatches)) {
                        $uniqueGrRefs = array_unique($grMatches[1]);
                        $grRefText = ' | Ref GR: ' . implode(', ', $uniqueGrRefs);
                    }

                    // DETEKSI APA YANG DISUBMIT OLEH USER
                    $isReturningAsset = !empty($data['returned_asset_numbers']);
                    $isReturningSn = !empty($data['returned_minor_sns']);

                    GoodsIssueReturnItem::create([
                        'goods_issue_return_id' => $newReturn->id,
                        'goods_issue_item_id'   => $giItem->id,
                        'item_id'               => $masterItem->id,
                        'item_name'             => $giItem->item_name ?? $masterItem->name,
                        'qty_returned'          => $qtyReturnedInput,
                        'notes'                 => "Satuan: {$finalUomString} | " . ($data['notes'] ?? ''),
                    ]);

                    $qtyToReturnFormatGi = $baseQtyReturned / $giConvFactor;
                    $giItem->increment('qty_returned', $qtyToReturnFormatGi);

                    $snStringForNote = '';
                    $assetInfoArr = [];

                    // KEMBALIKAN ASET TETAP JIKA DI-SUBMIT ASET
                    if ($isReturningAsset) {
                        $selectedAssetNumbers = $data['returned_asset_numbers'];
                        $assetsToReturn = \App\Models\FixedAsset::whereIn('asset_number', $selectedAssetNumbers)->get();
                        $statusIdAvailable = \App\Models\Status::where('type', 'AST')->where('slug', 'available')->value('id');

                        foreach ($assetsToReturn as $asset) {
                            $assetInfoArr[] = $asset->asset_number;
                            \App\Models\FixedAssetHistory::create([
                                'fixed_asset_id' => $asset->id,
                                'status'         => 'Available (Tersedia)',
                                'assigned_to'    => null,
                                'notes'          => "Dikembalikan ke Gudang. Ref Doc: {$retNumber}",
                                'created_by'     => auth()->id(),
                            ]);

                            $asset->update([
                                'status_id'    => $statusIdAvailable,
                                'assigned_to'  => null,
                                'warehouse_id' => $targetWarehouseId,
                            ]);
                        }
                    }

                    // KEMBALIKAN SN JIKA DI-SUBMIT SN
                    if ($isReturningSn) {
                        $returnedSns = $data['returned_minor_sns'];

                        $pureSns = [];
                        foreach ($returnedSns as $retSn) {
                            if (preg_match('/\[SN:\s*(.*?)\]/', $retSn, $m)) {
                                $pureSns[] = trim($m[1]);
                            } else {
                                $pureSns[] = trim($retSn);
                            }
                        }

                        // Bebaskan SN dan arahkan ke Gudang Tujuan
                        \DB::table('item_serials')
                            ->whereIn('serial_number', $pureSns)
                            ->update([
                                'status'       => 'AVAILABLE',
                                'warehouse_id' => $targetWarehouseId,
                                'updated_at'   => now()
                            ]);

                        foreach ($returnedSns as $retSnFull) {
                            $updated = \App\Models\EmployeeInventory::where('employee_name', $gi->requester_name)
                                ->where('item_id', $masterItem->id)
                                ->where('specific_details', trim($retSnFull))
                                ->update(['qty' => 0]);

                            if (!$updated) {
                                $oldInv = \App\Models\EmployeeInventory::where('employee_name', $gi->requester_name)
                                    ->where('item_id', $masterItem->id)
                                    ->where('specific_details', 'like', "%" . trim($retSnFull) . "%")
                                    ->where('qty', '>', 0)->first();

                                if ($oldInv) {
                                    $currentSns = array_filter(array_map('trim', explode('|', $oldInv->specific_details)));
                                    $oldInv->specific_details = implode(' | ', array_diff($currentSns, [$retSnFull]));
                                    $oldInv->qty = max(0, $oldInv->qty - 1);
                                    $oldInv->save();
                                }
                            }
                        }

                        $snStringForNote = count($pureSns) > 3
                            ? implode(', ', array_slice($pureSns, 0, 3)) . " ... (+" . (count($pureSns) - 3) . " unit)"
                            : implode(', ', $pureSns);

                        \App\Models\EmployeeInventoryHistory::create([
                            'employee_name'    => $gi->requester_name,
                            'item_id'          => $masterItem->id,
                            'type'             => 'OUT',
                            'qty'              => $baseQtyReturned,
                            'reference_number' => $retNumber,
                            'notes'            => "Dikembalikan ke gudang (Retur: {$retNumber}). SN: " . $snStringForNote,
                        ]);
                    }

                    // KEMBALIKAN FISIK STOK
                    if ($masterItem->is_stockable ?? true) {
                        $balanceBefore = (float) $masterItem->current_stock;
                        $balanceAfter  = $balanceBefore + $baseQtyReturned;

                        $invStock = InventoryStock::where('item_id', $masterItem->id)
                                                  ->where('warehouse_id', $targetWarehouseId)
                                                  ->first();

                        if ($invStock) {
                            $invStock->increment('stock_qty', $baseQtyReturned);
                        } else {
                            InventoryStock::create([
                                'company_id'       => $companyId ?? 1,
                                'warehouse_id'     => $targetWarehouseId,
                                'item_id'          => $masterItem->id,
                                'stock_qty'        => $baseQtyReturned,
                                'reference_number' => $retNumber,
                                'notes'            => "Retur Internal dari: {$request->returned_by_name}",
                            ]);
                        }

                        $mutasiNoteExt = "";
                        if ($isReturningAsset && !empty($assetInfoArr)) {
                            $mutasiNoteExt = " [SN: " . implode(', ', $assetInfoArr) . "]";
                        } elseif ($isReturningSn && !empty($snStringForNote)) {
                            $mutasiNoteExt = " [SN: {$snStringForNote}]";
                        }

                        StockMutation::create([
                            'item_id'          => $masterItem->id,
                            'warehouse_id'     => $targetWarehouseId,
                            'type'             => 'IN',
                            'qty'              => $baseQtyReturned,
                            'balance_before'   => $balanceBefore,
                            'balance_after'    => $balanceAfter,
                            'reference_number' => $retNumber,
                            'notes'            => "Retur masuk dari: {$request->returned_by_name} (Ref GI: {$gi->gi_number}){$grRefText}.{$mutasiNoteExt}",
                            'created_by'       => auth()->id(),
                        ]);

                        $masterItem->update(['current_stock' => $balanceAfter]);
                    }
                }

                if ($totalProcessedItems === 0) {
                    throw new \Exception("Isi minimal 1 kuantitas barang yang dikembalikan.");
                }

                $giToUpdate = GoodsIssue::with('items')->find($gi->id);
                $totalIssued = $giToUpdate->items->sum('qty_issued');
                $totalReturned = $giToUpdate->items->sum('qty_returned');

                $newStatusSlug = 'active';
                if ($totalReturned >= $totalIssued) {
                    $newStatusSlug = 'full_return';
                } elseif ($totalReturned > 0) {
                    $newStatusSlug = 'partial_return';
                }

                $statusId = \App\Models\Status::where('type', 'GI')->where('slug', $newStatusSlug)->value('id');
                if ($statusId) {
                    $giToUpdate->update(['status_id' => $statusId]);
                }
            });

            if (!$newReturn) throw new \Exception("Gagal menyimpan dokumen retur.");

            return redirect()->route('goods-issue-returns.index')->with([
                'success'      => 'Retur barang berhasil diproses! Stok dan status SN telah dikembalikan ke gudang tujuan.',
                'print_ret_id' => $newReturn->id
            ]);

        } catch (\Exception $e) {
            Log::error('Error Goods Issue Return: ' . $e->getMessage() . ' - L: ' . $e->getLine());
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $return = GoodsIssueReturn::with([
            'items.item.uom',
            'goodsIssue',
            'receiver',
            'warehouse'
        ])->findOrFail($id);

        return view('goods_issue_returns.show', compact('return'));
    }

    public function print($id)
    {
        $return = GoodsIssueReturn::with([
            'items.item.uom',
            'goodsIssue',
            'receiver',
            'warehouse'
        ])->findOrFail($id);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('goods_issue_returns.print', compact('return'))
                ->setPaper('A4', 'portrait');

        $namaFile = str_replace('/', '_', $return->return_number);
        return $pdf->stream('Bukti_Retur_Barang_' . $namaFile . '.pdf');
    }

    public function voidTransaction($id)
    {
        return back()->with('success', 'Transaksi berhasil di-Void.');
    }
}
