<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Item;
use App\Models\Warehouse;
use App\Models\StockAdjustment;
use App\Models\StockMutation;
use App\Models\InventoryStock;
use Illuminate\Support\Facades\DB;

class StockAdjustmentController extends Controller
{


    public function index(Request $request)
    {
        $search      = trim((string) $request->input('search', ''));
        $warehouseId = $request->input('warehouse_id');
        $dateFrom    = $request->input('date_from');
        $dateTo      = $request->input('date_to');

        $adjustments = \App\Models\StockAdjustment::with(['warehouse', 'adjuster'])
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('adjustment_number', 'like', "%{$search}%")
                      ->orWhere('reason', 'like', "%{$search}%")
                      ->orWhereHas('adjuster', function ($qUser) use ($search) {
                          $qUser->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('items.item', function ($qItem) use ($search) {
                          $qItem->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                      });
                });
            })
            ->when(!empty($warehouseId), function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
            ->when(!empty($dateFrom), function ($query) use ($dateFrom) {
                $query->whereDate('adjustment_date', '>=', $dateFrom);
            })
            ->when(!empty($dateTo), function ($query) use ($dateTo) {
                $query->whereDate('adjustment_date', '<=', $dateTo);
            })
            ->latest('adjustment_date')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $warehouses = \App\Models\Warehouse::orderBy('name', 'asc')->get();

        return view('stock_adjustments.index', compact(
            'adjustments',
            'warehouses',
            'search',
            'warehouseId',
            'dateFrom',
            'dateTo'
        ));
    }



    // 1. Tampilkan Form Koreksi Stok (Massal)
    public function create()
    {
        $warehouses = Warehouse::orderBy('name', 'asc')->get();
        return view('stock_adjustments.create', compact('warehouses'));
    }

    // 2. AJAX: Ambil Stok Sistem di Gudang Tertentu
    public function getWarehouseStock(Request $request)
    {
        $stock = InventoryStock::where('warehouse_id', $request->warehouse_id)
                    ->where('item_id', $request->item_id)
                    ->sum('stock_qty');

        return response()->json(['stock' => (float) $stock]);
    }

    public function store(Request $request)
    {
        // 1. VALIDASI INPUT
        $request->validate([
            'adjustment_date'      => 'required|date|before_or_equal:today',
            'warehouse_id'         => 'required|exists:warehouses,id',
            'reason'               => 'required|string|max:255',
            'items'                => 'required|array|min:1',
            'items.*.item_id'      => 'required|exists:items,id',
            'items.*.real_stock'   => 'required|numeric|min:0',
            'items.*.unit_price'   => 'nullable|numeric|min:0',
            'items.*.new_sns'      => 'nullable|array',
            'items.*.lost_sns'     => 'nullable|array',
        ]);

        // 2. GEMBOK PEMBEKUAN GUDANG (WAREHOUSE FREEZE VALIDATION)
        $isFrozen = \App\Models\StockOpname::where('warehouse_id', $request->warehouse_id)
            ->where(function ($query) {
                $query->whereNull('status_id')
                      ->orWhereHas('status', function ($q) {
                          $q->whereIn('slug', ['draft', 'pending', 'pending_approval']);
                      });
            })->exists();

        if ($isFrozen) {
            return back()->withInput()->with('error', 'GAGAL: Gudang ini sedang DIBEKUKAN karena ada sesi Audit/Stock Opname yang belum selesai. Selesaikan atau batalkan sesi Opname terlebih dahulu!');
        }

        try {
            return DB::transaction(function () use ($request) {
                $warehouse = \App\Models\Warehouse::findOrFail($request->warehouse_id);

                // 3. GENERATE NOMOR DOKUMEN VIA DOCUMENT NUMBER SERVICE
                $companyId = $warehouse->company_id ?? (auth()->user()->company_id ?? null);
                $adjNumber = \App\Services\DocumentNumberService::stockAdjustment($companyId, $request->adjustment_date);

                // 4. SIMPAN HEADER (STOCK ADJUSTMENT)
                $adjustment = \App\Models\StockAdjustment::create([
                    'adjustment_number' => $adjNumber,
                    'adjustment_date'   => $request->adjustment_date,
                    'warehouse_id'      => $warehouse->id,
                    'reason'            => $request->reason,
                    'adjusted_by'       => auth()->id(),
                ]);

                $adaPerubahan = false;

                // 5. LOOPING UNTUK SIMPAN DETAIL BARANG
                foreach ($request->items as $data) {
                    $item = \App\Models\Item::lockForUpdate()->findOrFail($data['item_id']);

                    $newStockFisik = (float) $data['real_stock'];
                    $unitPrice = (float) ($data['unit_price'] ?? 0);

                    // Jika form HPP dikosongkan/0, tarik dari Master Barang
                    if ($unitPrice <= 0) {
                        $unitPrice = $item->purchase_price ?? $item->unit_price ?? 0;
                    }

                    // Hitung stok sistem SAAT INI di gudang spesifik
                    $stockSistemDiGudang = \App\Models\InventoryStock::where('warehouse_id', $warehouse->id)
                                            ->where('item_id', $item->id)
                                            ->sum('stock_qty');

                    $difference = $newStockFisik - $stockSistemDiGudang;

                    // Skip jika tidak ada perbedaan angka
                    if ($difference == 0) continue;

                    $adaPerubahan = true;
                    $absDiff = abs($difference);
                    $isTrackable = isset($item->is_trackable) && $item->is_trackable;

                    // A. SIMPAN KE TABEL DETAIL (StockAdjustmentItem)
                    \App\Models\StockAdjustmentItem::create([
                        'stock_adjustment_id' => $adjustment->id,
                        'item_id'             => $item->id,
                        'previous_stock'      => $stockSistemDiGudang,
                        'new_stock'           => $newStockFisik,
                        'difference'          => $difference,
                        'unit_price'          => $unitPrice,
                    ]);

                    // B. LOGIKA UPDATE FISIK & SERIAL NUMBER
                    if ($difference > 0) {
                        // ====================================================
                        // KOREKSI PLUS (+): BARANG BERTAMBAH (SURPLUS)
                        // ====================================================
                        if ($isTrackable) {
                            if (empty($data['new_sns']) || count($data['new_sns']) != $absDiff) {
                                throw new \Exception("Jumlah Serial Number baru untuk barang {$item->name} harus diisi tepat {$absDiff} unit.");
                            }

                            $newSns = array_map('trim', $data['new_sns']);
                            if (count($newSns) !== count(array_unique($newSns))) {
                                throw new \Exception("GAGAL! Terdapat Serial Number yang Anda ketik dobel/kembar di form untuk barang {$item->name}.");
                            }

                            $existingSns = \DB::table('item_serials')
                                            ->where('item_id', $item->id)
                                            ->whereIn('serial_number', $newSns)
                                            ->pluck('serial_number')
                                            ->toArray();

                            if (!empty($existingSns)) {
                                $conflictSns = implode(', ', $existingSns);
                                throw new \Exception("GAGAL! Serial Number berikut sudah ada di database untuk {$item->name}: [{$conflictSns}]. Silakan periksa kembali fisik barang!");
                            }

                            foreach ($newSns as $newSn) {
                                \DB::table('item_serials')->insert([
                                    'item_id'             => $item->id,
                                    'warehouse_id'        => $warehouse->id,
                                    'goods_receipt_id'    => null,
                                    'stock_adjustment_id' => $adjustment->id,
                                    'serial_number'       => $newSn,
                                    'status'              => 'AVAILABLE',
                                    'created_at'          => now(),
                                    'updated_at'          => now(),
                                ]);
                            }
                        }

                        \App\Models\InventoryStock::create([
                            'company_id'       => $companyId ?? 1,
                            'warehouse_id'     => $warehouse->id,
                            'item_id'          => $item->id,
                            'stock_qty'        => $absDiff,
                            'unit_price'       => $unitPrice,
                            'reference_number' => $adjNumber,
                        ]);

                        $item->increment('current_stock', $absDiff);

                        if (($item->purchase_price == 0 || is_null($item->purchase_price)) && $unitPrice > 0) {
                            $item->update(['purchase_price' => $unitPrice]);
                        }
                    } else {
                        // ====================================================
                        // KOREKSI MINUS (-): BARANG BERKURANG / HILANG (DEFISIT)
                        // ====================================================
                        if ($isTrackable) {
                            if (empty($data['lost_sns']) || count($data['lost_sns']) != $absDiff) {
                                throw new \Exception("Pilih tepat {$absDiff} Serial Number yang hilang/rusak untuk barang {$item->name}.");
                            }

                            \DB::table('item_serials')
                                ->whereIn('serial_number', $data['lost_sns'])
                                ->where('item_id', $item->id)
                                ->update([
                                    'status'              => 'LOST',
                                    'stock_adjustment_id' => $adjustment->id,
                                    'updated_at'          => now()
                                ]);
                        }

                        $this->reduceStockFifo($warehouse->id, $item->id, $absDiff);
                        $item->decrement('current_stock', $absDiff);
                    }

                    // C. CATAT MUTASI (LOG KARTU STOK)
                    \App\Models\StockMutation::create([
                        'item_id'          => $item->id,
                        'warehouse_id'     => $warehouse->id,
                        'type'             => $difference > 0 ? 'IN' : 'OUT',
                        'qty'              => $absDiff,
                        'balance_before'   => ($difference > 0) ? $item->current_stock - $absDiff : $item->current_stock + $absDiff,
                        'balance_after'    => $item->current_stock,
                        'reference_number' => $adjNumber,
                        'notes'            => "Penyesuaian: " . $request->reason,
                        'created_by'       => auth()->id(),
                    ]);
                }

                if (!$adaPerubahan) {
                    throw new \Exception("Gagal! Tidak ada perbedaan antara stok sistem dan stok fisik pada barang yang Anda masukkan.");
                }

                return redirect()->route('stock-adjustments.index')->with('success', "Dokumen Penyesuaian Stok {$adjNumber} berhasil dieksekusi secara otomatis!");
            });

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Terjadi Kesalahan: ' . $e->getMessage());
        }
    }


    public function show($id)
    {
        // Ambil data header beserta seluruh detail barangnya
        $adjustment = \App\Models\StockAdjustment::with([
            'warehouse',
            'adjuster',
            'items.item'
        ])->findOrFail($id);

        return view('stock_adjustments.show', compact('adjustment'));
    }

    /**
     * 🔥 HELPER FIFO: Memotong stok dari tumpukan terkecil di satu gudang 🔥
     */
    private function reduceStockFifo($warehouseId, $itemId, $qtyToRemove)
    {
        $stocks = \App\Models\InventoryStock::where('warehouse_id', $warehouseId)
                    ->where('item_id', $itemId)
                    ->where('stock_qty', '>', 0)
                    ->orderBy('created_at', 'asc') // FIFO (Paling lama dipotong duluan)
                    ->get();

        foreach ($stocks as $s) {
            if ($qtyToRemove <= 0) break;

            if ($s->stock_qty <= $qtyToRemove) {
                $qtyToRemove -= $s->stock_qty;
                $s->update(['stock_qty' => 0]); // Habiskan baris ini
            } else {
                $s->decrement('stock_qty', $qtyToRemove); // Potong sebagian
                $qtyToRemove = 0;
            }
        }
    }

    // 5. AJAX: Pencarian Barang Khusus Stock Adjustment
    public function searchItems(Request $request)
    {
        $search = $request->search;
        $selectedItems = $request->selected_items ?? []; // Tangkap array ID barang yang sudah dipilih

        // Ambil barang, amankan dari error kolom is_active, dan filter Jasa/Non-Stok
        $items = \App\Models\Item::query()
            ->where(function($q) {
                // 🔥 HANYA TAMPILKAN BARANG FISIK (Abaikan Jasa / Non-Stok)
                $q->whereNotIn('item_type_code', ['JSA', 'NST'])
                  ->orWhereNull('item_type_code');
            })
            ->when(!empty($selectedItems), function($query) use ($selectedItems) {
                // Sembunyikan barang yang ID-nya sudah ada di keranjang
                return $query->whereNotIn('id', $selectedItems);
            })
            ->when($search, function ($query, $search) {
                return $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->limit(50)
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'text' => $item->code . ' - ' . $item->name,
                    'is_trackable' => (bool) $item->is_trackable, // 🔥 SANGAT PENTING
                ];
            });

        return response()->json($items);
    }


    // 6. Cetak Berita Acara Opname (PDF)
    public function print($id)
    {
        $adjustment = \App\Models\StockAdjustment::with([
            'warehouse',
            'adjuster',
            'items.item'
        ])->findOrFail($id);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('stock_adjustments.print', compact('adjustment'))
                  ->setPaper('A4', 'portrait');

        // Unduh/Tampilkan file PDF dengan nama dinamis sesuai nomor dokumen
        $fileName = 'Berita_Acara_Opname_' . str_replace('/', '_', $adjustment->adjustment_number) . '.pdf';

        return $pdf->stream($fileName);
    }


    // Tambahkan fungsi baru ini di bagian bawah controller
    public function searchSns(Request $request)
    {
        $itemId = $request->item_id;
        $warehouseId = $request->warehouse_id;

        // Cari SN yang masih berstatus AVAILABLE di gudang tersebut
        $sns = \DB::table('item_serials')
                    ->where('item_id', $itemId)
                    ->where('warehouse_id', $warehouseId)
                    ->where('status', 'AVAILABLE')
                    ->limit(100)
                    ->get();

        $results = [];
        foreach ($sns as $sn) {
            $results[] = [
                'id'   => $sn->serial_number,
                'text' => $sn->serial_number
            ];
        }

        return response()->json($results);
    }

}
