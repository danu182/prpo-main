<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\Item;
use App\Models\InventoryStock;
use App\Models\Warehouse;
use App\Models\StockMutation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GoodsIssueController extends Controller
{
    // ==========================================
    // 1. HALAMAN UTAMA GOODS ISSUE (PENGELUARAN)
    // ==========================================
    // ==========================================
    // 1. HALAMAN UTAMA GOODS ISSUE (PENGELUARAN)
    // ==========================================
    public function index(Request $request)
    {
        $search      = trim((string) $request->input('search'));
        $warehouseId = $request->input('warehouse_id');
        $department  = $request->input('department');
        $statusSlug  = $request->input('status');
        $dateFrom    = $request->input('date_from');
        $dateTo      = $request->input('date_to');

        $goodsIssues = GoodsIssue::with(['issuer', 'items.item.uom', 'status', 'warehouse'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('gi_number', 'like', "%{$search}%")
                      ->orWhere('requester_name', 'like', "%{$search}%")
                      ->orWhere('department', 'like', "%{$search}%")
                      ->orWhere('notes', 'like', "%{$search}%")
                      ->orWhereHas('items', function ($qItem) use ($search) {
                          $qItem->where('item_name', 'like', "%{$search}%")
                                ->orWhere('notes', 'like', "%{$search}%")
                                ->orWhereHas('item', function ($sub) use ($search) {
                                    $sub->where('name', 'like', "%{$search}%")
                                        ->orWhere('code', 'like', "%{$search}%");
                                });
                      });
                });
            })
            ->when($warehouseId, function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
            ->when($department, function ($query) use ($department) {
                $query->where('department', $department);
            })
            ->when($statusSlug, function ($query) use ($statusSlug) {
                $query->whereHas('status', fn($s) => $s->where('slug', $statusSlug));
            })
            ->when($dateFrom, function ($query) use ($dateFrom) {
                $query->whereDate('issue_date', '>=', $dateFrom);
            })
            ->when($dateTo, function ($query) use ($dateTo) {
                $query->whereDate('issue_date', '<=', $dateTo);
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        // Data dropdown filter
        $warehouses  = Warehouse::orderBy('name')->get();
        $departments = GoodsIssue::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');
        $statuses    = \App\Models\Status::where('type', 'GI')->orderBy('id')->get();

        // Peta PT penerima sekali query (menghindari query berulang di dalam loop Blade)
        $requesterNames = $goodsIssues->pluck('requester_name')->filter()->unique();
        $userCompanyMap = \App\Models\User::with('company')
            ->whereIn('name', $requesterNames)
            ->get()
            ->mapWithKeys(fn($u) => [$u->name => optional($u->company)->name ?? 'Kantor Pusat']);

        return view('goods_issues.index', compact(
            'goodsIssues',
            'search',
            'warehouses',
            'departments',
            'statuses',
            'userCompanyMap'
        ));
    }


    public function create()
    {
        $users = \App\Models\User::with(['company', 'department'])->orderBy('name', 'asc')->get();
        $warehouses = \App\Models\Warehouse::orderBy('name', 'asc')->get();

        return view('goods_issues.create', compact('users', 'warehouses'));
    }

    // ==========================================
    // 2. PROSES SIMPAN PENGELUARAN BARANG
    // ==========================================
    public function store(Request $request)
    {
        $request->validate([
            'warehouse_id'        => 'required|exists:warehouses,id',
            'issue_date'          => 'required|date|before_or_equal:today',
            'requester_name'      => 'required|string|max:255',
            'items'               => 'required|array|min:1',
            'items.*.item_id'     => 'required|exists:items,id',
            'items.*.item_name'   => 'nullable|string|max:255',
            'items.*.is_tracked'  => 'nullable',
            'items.*.manual_sn'   => 'nullable|string|max:500',
        ]);

        $warehouse = \App\Models\Warehouse::find($request->warehouse_id);
        if ($warehouse && $warehouse->is_frozen) {
            return back()->withInput()->with('error', "GAGAL: Gudang {$warehouse->name} sedang dalam status DIBEKUKAN (Stock Opname). Anda tidak dapat mengeluarkan barang dari gudang ini sampai proses audit selesai!");
        }

        $allSelectedAssets = [];
        foreach ($request->items as $data) {
            if (!empty($data['asset_ids'])) {
                $allSelectedAssets = array_merge($allSelectedAssets, $data['asset_ids']);
            }
            if (!empty($data['sn_list'])) {
                $allSelectedAssets = array_merge($allSelectedAssets, $data['sn_list']);
            }
        }

        if (count($allSelectedAssets) !== count(array_unique($allSelectedAssets))) {
            return back()->withInput()->with('error', 'GAGAL DARI SISTEM! Anda memilih Nomor Aset / SN yang sama. Satu barang fisik hanya bisa dikeluarkan satu kali!');
        }

        try {
            $gi = null;

            \DB::transaction(function () use ($request, &$gi) {

                $receiverUser = \App\Models\User::where('name', $request->requester_name)->first();
                $companyId = $receiverUser?->company_id ?? auth()->user()->company_id ?? null;
                $giNumber  = \App\Services\DocumentNumberService::gi($companyId, $request->issue_date);
                $statusActiveId = \App\Models\Status::where('type', 'GI')->where('slug', 'active')->value('id') ?? 1;

                $gi = \App\Models\GoodsIssue::create([
                    'gi_number'      => $giNumber,
                    'issue_date'     => $request->issue_date,
                    'requester_name' => $request->requester_name,
                    'department'     => $request->department,
                    'warehouse_id'   => $request->warehouse_id,
                    'notes'          => $request->notes,
                    'status_id'      => $statusActiveId,
                    'issued_by'      => auth()->id(),
                ]);

                $invOffsetCounter = 0;

                foreach ($request->items as $data) {
                    $item = \App\Models\Item::with(['uom'])->findOrFail($data['item_id']);
                    $satuanDasar = optional($item->uom)->name ?? 'Pieces';

                    $namaSpesifik = !empty(trim((string) ($data['item_name'] ?? '')))
                        ? trim((string) $data['item_name'])
                        : $item->name;

                    $isModeAsset = !empty($data['asset_ids']);
                    $isRowTracked = !empty($data['is_tracked']) || !empty($data['sn_list']);
                    $finalUomString = $satuanDasar;
                    $uomId = null;

                    $daftarInventarisBaru = [];
                    $snStringForNote = '';

                    $itemNote = $data['notes'] ?? '';
                    $selectedBatchId = $data['inventory_stock_id'] ?? null;

                    if (!empty($selectedBatchId) && !is_numeric($selectedBatchId)) {
                        $itemNote = "Ref GR: " . $selectedBatchId . ($itemNote ? " | " . $itemNote : "");
                    }

                    $isManualRefOverride = preg_match('/Ref (GR|PO|RTV|GI|SA)/i', $itemNote);

                    if ($isModeAsset) {
                        $assetIds = $data['asset_ids'];
                        $qtyRequested = count($assetIds);
                        $qtyInput = $qtyRequested;

                        $assetDetails = \App\Models\FixedAsset::whereIn('id', $assetIds)->get();
                        $assetInfoArr = [];
                        $userPenerima = \App\Models\User::where('name', $request->requester_name)->first();
                        $assignedToId = $userPenerima ? $userPenerima->id : null;
                        $statusInUse = \App\Models\Status::where('type', 'AST')->where('slug', 'in_use')->first();
                        $statusIdToUse = $statusInUse ? $statusInUse->id : 32;

                        foreach ($assetDetails as $ad) {
                            $info = $ad->asset_number;
                            if ($ad->serial_number) {
                                $info .= " (SN: " . $ad->serial_number . ")";
                            }
                            $assetInfoArr[] = "- " . $info;

                            \App\Models\FixedAssetHistory::create([
                                'fixed_asset_id' => $ad->id,
                                'status'         => 'In Use (Dipakai)',
                                'assigned_to'    => $assignedToId,
                                'notes'          => "Dikeluarkan melalui Dokumen GI: {$giNumber}. Unit: {$namaSpesifik}",
                                'created_by'     => auth()->id(),
                            ]);

                            $ad->update([
                                'assigned_to' => $assignedToId,
                                'status_id'   => $statusIdToUse,
                                'notes'       => $ad->notes . "\n[Dikeluarkan via GI: {$giNumber}]"
                            ]);
                        }

                        $itemNotePrefix = "Dikeluarkan Aset:\n" . implode("\n", $assetInfoArr);
                        $itemNote = $itemNote ? $itemNotePrefix . "\nCatatan: " . $itemNote : $itemNotePrefix;

                        $balanceBefore = (float) $item->current_stock;
                        $balanceAfter = $balanceBefore - $qtyRequested;

                        \App\Models\StockMutation::create([
                            'item_id'          => $item->id,
                            'warehouse_id'     => $request->warehouse_id,
                            'type'             => 'OUT',
                            'qty'              => $qtyRequested,
                            'balance_before'   => $balanceBefore,
                            'balance_after'    => $balanceAfter,
                            'reference_number' => $giNumber,
                            'notes'            => "Aset ({$namaSpesifik}) diserahkan ke {$request->requester_name}.",
                            'created_by'       => auth()->id(),
                        ]);

                        $item->update(['current_stock' => $balanceAfter]);

                    } else {
                        $qtyInput = (float) ($data['qty_issued'] ?? 0);
                        $uomId = $data['uom_info'] ?? null;
                        $conversionFactor = 1;
                        $cleanUomName = $satuanDasar;

                        if (!empty($uomId)) {
                            $uomDb = \App\Models\ItemUom::find($uomId);
                            if ($uomDb) {
                                $conversionFactor = (float) $uomDb->conversion_qty;
                                $cleanUomName = $uomDb->uom_name;
                            }
                        }

                        $finalUomString = $cleanUomName;
                        if ($conversionFactor > 1) {
                            $finalUomString .= ' (Isi ' . $conversionFactor . ' ' . $satuanDasar . ')';
                        }
                        $qtyRequested = $qtyInput * $conversionFactor;

                        if (!empty($selectedBatchId) && !is_numeric($selectedBatchId)) {
                            $totalOutForCheck = \App\Models\StockMutation::where('item_id', $item->id)
                                ->where('warehouse_id', $request->warehouse_id)
                                ->where('type', '!=', 'IN')
                                ->sum('qty');

                            $inMutationsForCheck = \App\Models\StockMutation::where('item_id', $item->id)
                                ->where('warehouse_id', $request->warehouse_id)
                                ->where('type', 'IN')
                                ->orderBy('created_at', 'asc')
                                ->orderBy('id', 'asc')
                                ->get();

                            $sisaBatchDipilih = 0;
                            foreach ($inMutationsForCheck as $mut) {
                                $qtyIn = (float) $mut->qty;
                                if ($totalOutForCheck >= $qtyIn) {
                                    $totalOutForCheck -= $qtyIn;
                                } else {
                                    $sisaQ = $qtyIn - $totalOutForCheck;
                                    $totalOutForCheck = 0;
                                    if ($mut->reference_number === $selectedBatchId) {
                                        $sisaBatchDipilih = $sisaQ;
                                        break;
                                    }
                                }
                            }

                            if ($qtyRequested > $sisaBatchDipilih) {
                                throw new \Exception("DITOLAK SISTEM: Stok pada Batch {$selectedBatchId} hanya tersisa {$sisaBatchDipilih} {$satuanDasar}, tetapi Anda mencoba mengeluarkan {$qtyRequested}. Silakan 'Tambah Barang' lagi untuk memecah kuantitas ke Batch yang lain, atau gunakan Mode Otomatis.");
                            }
                        }

                        // Pelacakan per baris (menggunakan nomor urut terpusat dari DocumentNumberService)
                        if ($isRowTracked) {
                            $snList = $data['sn_list'] ?? [];

                            if (!empty($snList)) {
                                if (count($snList) < intval($qtyRequested)) {
                                    throw new \Exception("Wajib memilih Serial Number (SN) sebanyak " . intval($qtyRequested) . " unit untuk barang " . $namaSpesifik);
                                }

                                \DB::table('item_serials')
                                    ->whereIn('serial_number', $snList)
                                    ->update([
                                        'status'     => 'IN_USE',
                                        'updated_at' => now()
                                    ]);
                            } elseif (!empty($data['manual_sn'])) {
                                $snList = array_values(array_filter(array_map('trim', explode(',', $data['manual_sn']))));
                            }

                            $unitCount = max(1, intval($qtyRequested));

                            for ($u = 0; $u < $unitCount; $u++) {
                                $invNumber = \App\Services\DocumentNumberService::employeeInventory(
                                    $companyId,
                                    $request->issue_date,
                                    $invOffsetCounter
                                );
                                $invOffsetCounter++;

                                $snTag = isset($snList[$u]) && $snList[$u] !== '' ? " [SN: {$snList[$u]}]" : '';
                                $daftarInventarisBaru[] = "{$invNumber} ({$namaSpesifik}){$snTag}";
                            }

                            if (!empty($snList)) {
                                if (count($snList) > 3) {
                                    $snStringForNote = implode(', ', array_slice($snList, 0, 3)) . " ... (+" . (count($snList) - 3) . " unit)";
                                } else {
                                    $snStringForNote = implode(', ', $snList);
                                }
                            } else {
                                $snStringForNote = "Tracked ({$unitCount} Unit)";
                            }
                        }

                        if ($snStringForNote) {
                            $itemNote .= ($itemNote ? " | " : "") . "SN: " . $snStringForNote;
                        }

                        $issueMethod = $item->issue_method ?? 'FIFO';
                        $sortDirection = ($issueMethod === 'LIFO') ? 'desc' : 'asc';

                        $query = \App\Models\InventoryStock::where('warehouse_id', $request->warehouse_id)
                                    ->where('item_id', $item->id)->where('stock_qty', '>', 0);

                        $query->orderBy('created_at', $sortDirection);

                        $availableStocks = $query->lockForUpdate()->get();
                        $totalAvailable = $availableStocks->sum('stock_qty');

                        if ($totalAvailable < $qtyRequested) {
                            throw new \Exception("Stok {$namaSpesifik} tidak cukup! Diminta: {$qtyRequested} {$satuanDasar}, Sisa: {$totalAvailable} {$satuanDasar}");
                        }

                        $qtySisa = $qtyRequested;
                        $saldoTotalSaatIni = (float) $item->current_stock;

                        $trueOutBefore = \App\Models\StockMutation::where('item_id', $item->id)
                            ->where('warehouse_id', $request->warehouse_id)
                            ->where('type', '!=', 'IN')
                            ->where('reference_number', 'not like', 'GI-AST%')
                            ->sum('qty');

                        $inMutations = \App\Models\StockMutation::where('item_id', $item->id)
                            ->where('warehouse_id', $request->warehouse_id)
                            ->where('type', 'IN')
                            ->orderBy('created_at', 'asc')
                            ->orderBy('id', 'asc')
                            ->get();

                        $allFifoRefsItem = [];

                        foreach ($availableStocks as $stockRow) {
                            if ($qtySisa <= 0) break;
                            $potong = min($stockRow->stock_qty, $qtySisa);
                            $balanceBefore = $saldoTotalSaatIni;
                            $balanceAfter = $saldoTotalSaatIni - $potong;
                            $saldoTotalSaatIni = $balanceAfter;

                            $stockRow->decrement('stock_qty', $potong);
                            $qtySisa -= $potong;

                            $fifoRefs = [];

                            if (!$isManualRefOverride) {
                                $qtyToFind = $potong;
                                $skipped = 0;
                                $tempTrueOut = $trueOutBefore;

                                foreach ($inMutations as $inMut) {
                                    if ($skipped + $inMut->qty <= $tempTrueOut) {
                                        $skipped += $inMut->qty;
                                        continue;
                                    }

                                    $availableInThisMut = $inMut->qty - max(0, $tempTrueOut - $skipped);
                                    if ($availableInThisMut <= 0) {
                                        $skipped += $inMut->qty;
                                        continue;
                                    }

                                    $take = min($availableInThisMut, $qtyToFind);
                                    $qtyToFind -= $take;

                                    $ref = $inMut->reference_number;
                                    if ($ref && !in_array($ref, $fifoRefs)) {
                                        if (str_starts_with($ref, 'GR')) $fifoRefs[] = "Ref GR: $ref";
                                        elseif (str_starts_with($ref, 'SA')) $fifoRefs[] = "Ref GR: $ref (Saldo Awal)";
                                        else $fifoRefs[] = "Ref GR: $ref";
                                    }

                                    $tempTrueOut += $take;
                                    if ($qtyToFind <= 0) break;
                                }
                                $trueOutBefore += $potong;
                            }

                            $fifoString = !empty($fifoRefs) ? implode(', ', $fifoRefs) : '';
                            if (!empty($fifoRefs)) {
                                $allFifoRefsItem = array_merge($allFifoRefsItem, $fifoRefs);
                            }

                            $mutasiNoteExt = "";
                            if (!empty($snStringForNote)) {
                                $mutasiNoteExt .= " [SN: {$snStringForNote}]";
                            }

                            if (!empty($fifoString)) {
                                $mutasiNoteExt .= "<br><small class='text-muted'>(Auto-FIFO: {$fifoString})</small>";
                            }

                            $catatanUser = $itemNote ? " - " . $itemNote : "";

                            \App\Models\StockMutation::create([
                                'item_id'          => $item->id,
                                'warehouse_id'     => $request->warehouse_id,
                                'type'             => 'OUT',
                                'qty'              => $potong,
                                'balance_before'   => $balanceBefore,
                                'balance_after'    => $balanceAfter,
                                'reference_number' => $giNumber,
                                'notes'            => "Keluar ke {$request->requester_name}. Barang: {$namaSpesifik}{$catatanUser}{$mutasiNoteExt}",
                                'created_by'       => auth()->id(),
                            ]);
                        }

                        $item->update(['current_stock' => $saldoTotalSaatIni]);

                        $finalFifoText = implode(', ', array_unique($allFifoRefsItem));
                        if (!$isManualRefOverride && !empty($finalFifoText)) {
                            $itemNote = trim($itemNote . " | Auto-Trace: {$finalFifoText}", ' |');
                        }
                    }

                    \App\Models\GoodsIssueItem::create([
                        'goods_issue_id' => $gi->id,
                        'item_id'        => $item->id,
                        'item_name'      => $namaSpesifik,
                        'qty_issued'     => $qtyInput,
                        'uom_id'         => $uomId ?: null,
                        'uom'            => $finalUomString,
                        'notes'          => $itemNote,
                    ]);

                    if (!$isModeAsset && $isRowTracked && !empty($daftarInventarisBaru)) {
                        foreach ($daftarInventarisBaru as $invRecord) {
                            \App\Models\EmployeeInventory::create([
                                'employee_name'    => $request->requester_name,
                                'item_id'          => $item->id,
                                'qty'              => 1,
                                'specific_details' => $invRecord,
                            ]);
                        }

                        $invStringForNote = count($daftarInventarisBaru) > 3
                            ? implode(', ', array_slice($daftarInventarisBaru, 0, 3)) . ' ... (+' . (count($daftarInventarisBaru) - 3) . ' unit)'
                            : implode(', ', $daftarInventarisBaru);

                        \App\Models\EmployeeInventoryHistory::create([
                            'employee_name'    => $request->requester_name,
                            'item_id'          => $item->id,
                            'type'             => 'IN',
                            'qty'              => $qtyRequested,
                            'reference_number' => $giNumber,
                            'notes'            => "Diserahkan ke karyawan via GI: {$giNumber}. Unit: " . $invStringForNote,
                        ]);
                    }
                }
            });

            return redirect()->route('goods-issues.show', $gi->gi_number)
                             ->with(['success' => 'Pengeluaran Berhasil! Stok fisik telah terpotong dan jejak referensi terekam sempurna.', 'print_gi_slug' => $gi->gi_number]);

        } catch (\Exception $e) {
            \Log::error('Error Simpan GI: ' . $e->getMessage() . ' - L: ' . $e->getLine());
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($slug)
    {
        $gi = GoodsIssue::with(['items.item.uom', 'issuer', 'status', 'warehouse', 'returns.warehouse'])
                ->where('gi_number', $slug)
                ->firstOrFail();

        $users = \App\Models\User::with(['department', 'company'])
                ->orderBy('name', 'asc')
                ->get();

        return view('goods_issues.show', compact('gi', 'users'));
    }

    public function printLabels($slug)
    {
        $gi = GoodsIssue::with(['items.item', 'issuer'])->where('gi_number', $slug)->firstOrFail();

        $labelItems = $gi->items->filter(function ($giItem) {
            $masterItem = $giItem->item;
            return $masterItem && ($masterItem->is_asset || $masterItem->is_trackable);
        });

        if ($labelItems->isEmpty()) {
            return back()->with('error', 'Cetak Ditolak: Tidak ada Aset Tetap atau Minor Asset di dokumen ini.');
        }

        return view('goods_issues.print_labels', compact('gi', 'labelItems'));
    }

    public function print($slug)
    {
        $gi = \App\Models\GoodsIssue::with(['items.item.uom', 'issuer', 'warehouse'])
                ->where('gi_number', $slug)
                ->firstOrFail();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('goods_issues.print', compact('gi'))
                    ->setPaper('A4', 'portrait');

        return $pdf->stream('Pengeluaran_Stok_' . str_replace('/', '_', $gi->gi_number) . '.pdf');
    }


    public function printBast(\Illuminate\Http\Request $request, $slug)
    {
        $gi = \App\Models\GoodsIssue::with(['items.item', 'warehouse', 'issuer.department', 'issuer.company'])
                ->where('gi_number', $slug)
                ->firstOrFail();

        // 1. Ambil Aset Tetap (FixedAsset) jika pengeluaran ini adalah Fixed Asset
        $realAssets = \App\Models\FixedAsset::with(['item', 'company', 'assignee.company', 'histories'])
                    ->where('notes', 'like', "%{$gi->gi_number}%")
                    ->get();

        // 2. Ambil riwayat item dilacak (EmployeeInventoryHistory / Minor Asset) jika ada
        $trackedHistories = \App\Models\EmployeeInventoryHistory::with('item')
                    ->where('reference_number', $gi->gi_number)
                    ->where('type', 'IN')
                    ->get();

        if ($realAssets->isEmpty() && $trackedHistories->isEmpty()) {
            return back()->with('error', 'Tidak ada Aset Tetap atau Barang Dilacak yang diserahkan pada dokumen GI ini.');
        }

        // Siapkan Pihak 1 (Penyerah) & Pihak 2 (Penerima) — bisa dipilih dari modal atau default dari GI
        $issuerUser = $request->filled('p1_id')
            ? \App\Models\User::with(['department', 'company'])->find($request->p1_id)
            : ($gi->issuer ?? auth()->user());

        $receiverUser = $request->filled('p2_id')
            ? \App\Models\User::with(['department', 'company'])->find($request->p2_id)
            : \App\Models\User::with(['department', 'company'])->where('name', $gi->requester_name)->first();

        $defaultCompany = optional($receiverUser)->company
            ?? optional($issuerUser)->company
            ?? \App\Models\Company::first();

        // 3. Kumpulkan seluruh unit (Aset Tetap + Item Dilacak) ke dalam 1 koleksi standar
        $assetItems = collect();

        foreach ($realAssets as $ra) {
            $assetItems->push($ra);
        }

        if ($realAssets->isEmpty() && $trackedHistories->isNotEmpty()) {
            foreach ($gi->items as $giItem) {
                $notes = (string) ($giItem->notes ?? '');
                $isTrackedRow = str_contains($notes, 'SN:') || str_contains($notes, 'Tracked (');

                if (!$isTrackedRow) {
                    continue;
                }

                // Ekstrak daftar SN dari catatan GI jika ada
                $snList = [];
                if (preg_match('/SN:\s*([^|]+)/i', $notes, $m)) {
                    $rawSn = trim($m[1]);
                    if (!str_starts_with($rawSn, 'Tracked')) {
                        $snList = array_values(array_filter(array_map('trim', explode(',', $rawSn))));
                    }
                }

                // Ekstrak nomor inventaris EMP-... (dan INV-... untuk data lama) dari EmployeeInventoryHistory
                $historyRow = $trackedHistories->where('item_id', $giItem->item_id)->first();
                $invCodes = [];
                if ($historyRow && preg_match_all('/(?:EMP|INV)-[A-Z0-9\-]+/', (string) $historyRow->notes, $invMatches)) {
                    $invCodes = $invMatches[0];
                }

                // Ambil spesifikasi dari PO item terakhir bila tersedia
                $poItemSpec = \App\Models\PurchaseOrderItem::where('item_id', $giItem->item_id)
                    ->whereNotNull('description')
                    ->latest('id')
                    ->value('description');

                $unitCount = max(1, (int) round((float) $giItem->qty_issued));
                $displayName = !empty(trim((string) $giItem->item_name))
                    ? trim((string) $giItem->item_name)
                    : (optional($giItem->item)->name ?? '-');

                for ($i = 0; $i < $unitCount; $i++) {
                    $cleanInv = str_replace('/', '-', $invCodes[$i] ?? ('EMP-' . $gi->gi_number . '-' . ($i + 1)));
                    $assetItems->push((object) [
                        'id'                      => null,
                        'asset_number'            => $cleanInv,
                        'accounting_asset_number' => null,
                        'name'                    => $displayName,
                        'serial_number'           => $snList[$i] ?? null,
                        'spesifikasi_detail'      => $poItemSpec,
                        'updated_at'              => $gi->issue_date ?? $gi->created_at,
                        'company'                 => $defaultCompany,
                        'assignee'                => null,
                        'histories'               => collect(),
                        'item'                    => $giItem->item,
                    ]);
                }
            }
        }

        if ($assetItems->isEmpty()) {
            return back()->with('error', 'Data unit serah terima tidak ditemukan.');
        }

        // 4. Siapkan variabel sesuai kontrak template BAST Fixed Asset
        $asset = $assetItems->first();
        $documentNumber = \App\Services\DocumentNumberService::handoverFromReference('BAST', $gi->gi_number);

        // Pihak 1 (Yang Menyerahkan)
        $p1 = (object) [
            'name'           => $issuerUser->name ?? 'Admin Gudang',
            'job_title'      => $issuerUser->job_title ?? 'Staff Gudang / Logistik',
            'department'     => $issuerUser->department ?? (object) ['name' => 'Gudang / Logistik'],
            'company'        => $issuerUser->company ?? null,
            'signature_path' => $issuerUser->signature ?? null,
        ];

        // Pihak 2 (Yang Menerima)
        $p2 = (object) [
            'name'           => $receiverUser->name ?? $gi->requester_name,
            'job_title'      => $receiverUser->job_title ?? 'Karyawan',
            'department'     => $receiverUser->department ?? ($gi->department ? (object) ['name' => $gi->department] : null),
            'company'        => $defaultCompany,
            'signature_path' => $receiverUser->signature ?? null,
        ];

        $signers = collect([$p1, $p2]);

        // 5. Tambahkan Saksi / Mengetahui (opsional dari modal, bisa lebih dari 1 saksi)
        $witnessIds = array_filter((array) $request->input('witness_ids', []));
        if (!empty($witnessIds)) {
            $witnessUsers = \App\Models\User::with(['department', 'company'])
                ->whereIn('id', $witnessIds)
                ->get()
                ->keyBy('id');

            foreach ($witnessIds as $wId) {
                if (isset($witnessUsers[$wId])) {
                    $wUser = $witnessUsers[$wId];
                    $signers->push((object) [
                        'name'           => $wUser->name,
                        'job_title'      => $wUser->job_title ?? 'Saksi / Mengetahui',
                        'department'     => $wUser->department,
                        'company'        => $wUser->company,
                        'signature_path' => $wUser->signature ?? null,
                    ]);
                }
            }
        }

        $signatureMode = $request->input('signature_mode', 'digital');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('fixed_assets.bast', compact(
            'asset',
            'assetItems',
            'documentNumber',
            'signers',
            'signatureMode',
            'gi'
        ))->setPaper('A4', 'portrait');

        return $pdf->stream($documentNumber . '.pdf');
    }





    public function voidTransaction($slug)
    {
        try {
            DB::beginTransaction();

            $gi = \App\Models\GoodsIssue::with(['items.item', 'status'])->where('gi_number', $slug)->firstOrFail();

            if (optional($gi->status)->slug === 'void') {
                throw new \Exception("Transaksi ini sudah berstatus VOID.");
            }

            $hasReturns = \App\Models\GoodsIssueReturn::where('goods_issue_id', $gi->id)->exists();
            if ($hasReturns) {
                throw new \Exception("GAGAL VOID: Transaksi ini sudah memiliki riwayat Retur.");
            }

            $txMonthYear = \Carbon\Carbon::parse($gi->created_at)->format('Y-m');
            $currentMonthYear = \Carbon\Carbon::now()->format('Y-m');

            if ($txMonthYear !== $currentMonthYear) {
                throw new \Exception("GAGAL VOID: Laporan bulan {$txMonthYear} sudah ditutup! Gunakan fitur Retur atau Adjustment.");
            }

            foreach ($gi->items as $giItem) {
                $masterItem = \App\Models\Item::lockForUpdate()->find($giItem->item_id);
                if (!$masterItem) continue;

                preg_match_all('/AST[-\/][0-9]{4}(?:[-\/][0-9]{2})?[-\/][0-9]{4}/', (string) $giItem->notes, $matches);
                $borrowedAssets = $matches[0];
                $isAssetIssue = !empty($borrowedAssets);

                if ($isAssetIssue) {
                    $assetsToRestore = \App\Models\FixedAsset::whereIn('asset_number', $borrowedAssets)->get();
                    $qtyToRestore = $assetsToRestore->count();
                    $statusIdAvailable = \App\Models\Status::where('type', 'AST')->where('slug', 'available')->value('id');

                    foreach ($assetsToRestore as $asset) {
                        \App\Models\FixedAssetHistory::create([
                            'fixed_asset_id' => $asset->id,
                            'status'         => 'Available (Tersedia)',
                            'assigned_to'    => null,
                            'notes'          => "Dikembalikan otomatis (Dokumen {$gi->gi_number} di-VOID).",
                            'created_by'     => auth()->id(),
                        ]);

                        $asset->update([
                            'status_id'    => $statusIdAvailable,
                            'assigned_to'  => null,
                            'warehouse_id' => $gi->warehouse_id,
                        ]);
                    }

                    $balanceBefore = (float) $masterItem->current_stock;
                    $balanceAfter = $balanceBefore + $qtyToRestore;

                    \App\Models\StockMutation::create([
                        'item_id'          => $masterItem->id,
                        'warehouse_id'     => $gi->warehouse_id,
                        'type'             => 'IN',
                        'qty'              => $qtyToRestore,
                        'balance_before'   => $balanceBefore,
                        'balance_after'    => $balanceAfter,
                        'reference_number' => $gi->gi_number . '-VOID',
                        'notes'            => "Pembatalan Transaksi Aset (VOID). Stok master dikembalikan.",
                        'created_by'       => auth()->id(),
                    ]);

                    $masterItem->update(['current_stock' => $balanceAfter]);

                } else {
                    $conversionFactor = 1;
                    if ($giItem->uom_id) {
                        $uomDb = \App\Models\ItemUom::find($giItem->uom_id);
                        if ($uomDb) $conversionFactor = (float) $uomDb->conversion_qty;
                    } elseif (preg_match('/Isi\s+([0-9.]+)/i', (string) $giItem->uom, $matches)) {
                        $conversionFactor = (float) $matches[1];
                    }

                    $qtyToRestore = ((float) $giItem->qty_issued) * $conversionFactor;
                    $balanceBefore = (float) $masterItem->current_stock;
                    $balanceAfter = $balanceBefore + $qtyToRestore;

                    $invStock = \App\Models\InventoryStock::where('item_id', $masterItem->id)
                                    ->where('warehouse_id', $gi->warehouse_id)->first();

                    if ($invStock) {
                        $invStock->increment('stock_qty', $qtyToRestore);
                    } else {
                        \App\Models\InventoryStock::create([
                            'company_id'       => auth()->user()->company_id ?? 1,
                            'warehouse_id'     => $gi->warehouse_id,
                            'item_id'          => $masterItem->id,
                            'stock_qty'        => $qtyToRestore,
                            'reference_number' => $gi->gi_number . '-VOID',
                            'notes'            => 'Pengembalian Stok karena Batal (VOID)',
                        ]);
                    }

                    \App\Models\StockMutation::create([
                        'item_id'          => $masterItem->id,
                        'warehouse_id'     => $gi->warehouse_id,
                        'type'             => 'IN',
                        'qty'              => $qtyToRestore,
                        'balance_before'   => $balanceBefore,
                        'balance_after'    => $balanceAfter,
                        'reference_number' => $gi->gi_number . '-VOID',
                        'notes'            => "Pembatalan Transaksi (VOID). Stok dikembalikan.",
                        'created_by'       => auth()->id(),
                    ]);

                    $masterItem->update(['current_stock' => $balanceAfter]);

                    $notesStr = (string) ($giItem->notes ?? '');
                    $wasTracked = (isset($masterItem->is_trackable) && $masterItem->is_trackable)
                        || str_contains($notesStr, 'SN:')
                        || str_contains($notesStr, 'Tracked (');

                    if ($wasTracked) {
                        $borrowedSns = [];
                        if (preg_match('/SN:\s*([^|]+)/i', $notesStr, $snMatch)) {
                            $rawSnStr = trim($snMatch[1]);
                            if (!str_starts_with($rawSnStr, 'Tracked') && !str_contains($rawSnStr, '... (+')) {
                                $borrowedSns = array_values(array_filter(array_map('trim', explode(',', $rawSnStr))));
                            }
                        }

                        if (!empty($borrowedSns)) {
                            \DB::table('item_serials')
                                ->whereIn('serial_number', $borrowedSns)
                                ->update(['status' => 'AVAILABLE', 'updated_at' => now()]);
                        }

                        // Hapus record EmployeeInventory yang tercatat dari GI ini (berdasarkan kode EMP-/INV- di history)
                        $historyEntry = \App\Models\EmployeeInventoryHistory::where('reference_number', $gi->gi_number)
                            ->where('item_id', $masterItem->id)
                            ->where('type', 'IN')
                            ->first();

                        $trackedCodes = [];
                        if ($historyEntry && preg_match_all('/(?:EMP|INV)-[A-Z0-9\-]+/', (string) $historyEntry->notes, $codeMatches)) {
                            $trackedCodes = $codeMatches[0];
                        }

                        if (!empty($trackedCodes)) {
                            \App\Models\EmployeeInventory::where('employee_name', $gi->requester_name)
                                ->where('item_id', $masterItem->id)
                                ->where(function ($q) use ($trackedCodes) {
                                    foreach ($trackedCodes as $code) {
                                        $q->orWhere('specific_details', 'like', "%{$code}%");
                                    }
                                })
                                ->delete();
                        } else {
                            \App\Models\EmployeeInventory::where('employee_name', $gi->requester_name)
                                ->where('item_id', $masterItem->id)
                                ->latest('id')
                                ->limit(max(1, (int) round($qtyToRestore)))
                                ->delete();
                        }

                        \App\Models\EmployeeInventoryHistory::create([
                            'employee_name'    => $gi->requester_name,
                            'item_id'          => $masterItem->id,
                            'type'             => 'OUT',
                            'qty'              => $qtyToRestore,
                            'reference_number' => $gi->gi_number . '-VOID',
                            'notes'            => "Penarikan otomatis karena transaksi GI {$gi->gi_number} di-VOID.",
                        ]);
                    }
                }
            }

            $statusVoidId = \App\Models\Status::where('type', 'GI')->where('slug', 'void')->value('id');

            $gi->update([
                'status_id' => $statusVoidId,
                'notes'     => $gi->notes . ' | [DIBATALKAN PADA ' . date('d-m-Y H:i') . ']'
            ]);

            DB::commit();
            return back()->with('success', 'Hebat! Transaksi berhasil di-VOID dan seluruh status telah dikembalikan dengan presisi.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage());
        }
    }



    public function searchItems(Request $request)
    {
        $search = trim((string) $request->search);
        $warehouseId = $request->warehouse_id;

        $items = \App\Models\Item::where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhereHas('aliases', function ($qa) use ($search) {
                      $qa->where('alias_name', 'like', "%{$search}%");
                  })
                  ->orWhereIn('id', function ($sub) use ($search) {
                      $sub->select('item_id')
                          ->from('purchase_order_items')
                          ->where('item_name', 'like', "%{$search}%")
                          ->orWhere('remark', 'like', "%{$search}%");
                  });
            })
            ->with(['uom', 'uoms'])
            ->limit(15)
            ->get();

        $results = [];
        foreach ($items as $item) {
            $availableBulk = \App\Models\InventoryStock::where('item_id', $item->id)
                                ->where('warehouse_id', $warehouseId)
                                ->sum('stock_qty');

            $assetStock = \App\Models\FixedAsset::where('item_id', $item->id)
                                ->where('warehouse_id', $warehouseId)
                                ->whereHas('status', function ($q) {
                                    $q->where('slug', 'available');
                                })->count();

            $totalStockDisplay = $availableBulk + $assetStock;

            if ($totalStockDisplay <= 0) continue;

            $rawVariants = [];

            // 1. Ambil HANYA dari Batch/GR yang masih punya sisa stok di gudang ini
            if ($availableBulk > 0) {
                $totalOut = \App\Models\StockMutation::where('item_id', $item->id)
                    ->where('warehouse_id', $warehouseId)
                    ->where('type', '!=', 'IN')
                    ->sum('qty');

                $inMutations = \App\Models\StockMutation::where('item_id', $item->id)
                    ->where('warehouse_id', $warehouseId)
                    ->where('type', 'IN')
                    ->orderBy('created_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();

                $activeGrNumbers = [];
                foreach ($inMutations as $mut) {
                    $qtyIn = (float) $mut->qty;
                    if ($totalOut >= $qtyIn) {
                        $totalOut -= $qtyIn;
                    } else {
                        $totalOut = 0;
                        if (str_starts_with((string) $mut->reference_number, 'GR')) {
                            $activeGrNumbers[] = $mut->reference_number;
                        }
                    }
                }

                if (!empty($activeGrNumbers)) {
                    $activePoItemIds = \App\Models\GoodsReceiptItem::whereIn('goods_receipt_id', function ($q) use ($activeGrNumbers) {
                            $q->select('id')->from('goods_receipts')->whereIn('gr_number', array_unique($activeGrNumbers));
                        })
                        ->where('item_id', $item->id)
                        ->pluck('purchase_order_item_id')
                        ->filter();

                    $poRows = \App\Models\PurchaseOrderItem::whereIn('id', $activePoItemIds)
                        ->select('item_name', 'remark')
                        ->get();

                    foreach ($poRows as $poRow) {
                        $cName = trim((string) ($poRow->item_name ?? ''));
                        $rName = trim((string) ($poRow->remark ?? ''));
                        if ($cName !== '') $rawVariants[] = $cName;
                        if ($rName !== '' && $rName !== '-') $rawVariants[] = $rName;
                    }
                }
            }

            // 2. Ambil HANYA dari FixedAsset yang statusnya AVAILABLE di gudang ini
            if ($assetStock > 0) {
                $assetRows = \App\Models\FixedAsset::where('item_id', $item->id)
                    ->where('warehouse_id', $warehouseId)
                    ->whereHas('status', fn($q) => $q->where('slug', 'available'))
                    ->select('item_alias_name', 'name')
                    ->get();

                foreach ($assetRows as $aRow) {
                    $aAlias = trim((string) ($aRow->item_alias_name ?? ''));
                    $aName  = trim((string) ($aRow->name ?? ''));
                    if ($aAlias !== '') $rawVariants[] = $aAlias;
                    if ($aName !== '')  $rawVariants[] = $aName;
                }
            }

            $rawVariants = array_unique($rawVariants);

            $historicalNames = [];
            foreach ($rawVariants as $variant) {
                if ($variant === '' || strcasecmp($variant, $item->name) === 0) {
                    continue;
                }
                $combinedLabel = "{$item->name} - {$variant}";
                if (!in_array($combinedLabel, $historicalNames)) {
                    $historicalNames[] = $combinedLabel;
                }
            }

            // Jika tidak ada varian aktif sama sekali, baru fallback ke nama master
            if (empty($historicalNames)) {
                $historicalNames[] = $item->name;
            }

            $text = "[{$item->code}] {$item->name} ";
            if ($assetStock > 0 || $availableBulk > 0) {
                $text .= "(Biasa: {$availableBulk} | Aset: {$assetStock})";
            }

            $results[] = [
                'id'               => $item->id,
                'text'             => $text,
                'raw_name'         => $item->name,
                'historical_names' => $historicalNames,
                'is_asset'         => $item->is_asset,
                'is_trackable'     => $item->is_trackable,
                'stock'            => $totalStockDisplay,
                'available_bulk'   => $availableBulk,
                'available_asset'  => $assetStock,
                'uoms'             => $item->uoms,
                'base_uom_name'    => optional($item->uom)->name ?? 'PCS'
            ];
        }

        return response()->json($results);
    }



    public function searchFixedAssets(Request $request)
    {
        $search = $request->search;
        $itemId = $request->item_id;
        $warehouseId = $request->warehouse_id;

        try {
            $assets = \App\Models\FixedAsset::where('item_id', $itemId)
                ->where(function($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId)->orWhereNull('warehouse_id');
                })
                ->where(function($q) {
                    $q->whereNull('assigned_to')->orWhereIn('status_id', [1, 30]);
                })
                ->when($search, function($query) use ($search) {
                    $query->where(function($q) use ($search) {
                        $q->where('asset_number', 'like', "%{$search}%")
                          ->orWhere('serial_number', 'like', "%{$search}%")
                          ->orWhere('accounting_asset_number', 'like', "%{$search}%")
                          ->orWhere('name', 'like', "%{$search}%");
                    });
                })
                ->limit(50)
                ->get();

            $formatted = [];
            foreach ($assets as $asset) {
                $text = $asset->asset_number . ' (' . $asset->name . ')';
                if (!empty($asset->accounting_asset_number)) $text .= ' | FA: ' . $asset->accounting_asset_number;
                if (!empty($asset->serial_number)) $text .= ' | SN: ' . $asset->serial_number;

                $formatted[] = ['id' => $asset->id, 'text' => $text];
            }

            return response()->json($formatted);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Error Search Asset GI: " . $e->getMessage());
            return response()->json(['error' => 'Terjadi kesalahan sistem'], 500);
        }
    }

    // =========================================================================
    // 🔥 PENCARIAN BATCH KELAS DUNIA (MENAMPILKAN SISA & AWAL) 🔥
    // =========================================================================
    public function searchBatches(Request $request)
    {
        try {
            $itemId = $request->item_id;
            $warehouseId = $request->warehouse_id;
            $search = strtolower($request->search ?? '');

            // 1. Dapatkan Total Barang Keluar
            $totalOut = \App\Models\StockMutation::where('item_id', $itemId)
                ->where('warehouse_id', $warehouseId)
                ->where('type', '!=', 'IN')
                ->sum('qty');

            // 2. Dapatkan Semua Barang Masuk (Ini dieksekusi DB dalam hitungan milidetik)
            $inMutations = \App\Models\StockMutation::where('item_id', $itemId)
                ->where('warehouse_id', $warehouseId)
                ->where('type', 'IN')
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $formatted = [];

            // Masukkan FIFO jika tidak sedang mencari spesifik, atau jika mengetik "otomatis/fifo"
            if (empty($search) || str_contains('fifo', $search) || str_contains('otomatis', $search)) {
                $formatted[] = ['id' => '', 'text' => '⚡ Mode Otomatis (FIFO)'];
            }

            $activeBatches = [];
            foreach ($inMutations as $mut) {
                $qtyIn = (float) $mut->qty;

                if ($totalOut >= $qtyIn) {
                    $totalOut -= $qtyIn; // GR ini sudah habis, buang!
                    continue;
                } else {
                    $sisaQty = $qtyIn - $totalOut;
                    $totalOut = 0;

                    $activeBatches[] = [
                        'mutation' => $mut,
                        'sisa' => $sisaQty,
                        'awal' => $qtyIn // <- DATA AWAL DITAMBAHKAN DI SINI
                    ];
                }
            }

            // Balik urutan agar GR terbaru tampil di atas
            $activeBatches = array_reverse($activeBatches);

            // Eager load info GR agar tidak terjadi query berulang (N+1 Problem)
            $grNumbers = [];
            foreach ($activeBatches as $batch) {
                if (str_starts_with($batch['mutation']->reference_number, 'GR')) {
                    $grNumbers[] = $batch['mutation']->reference_number;
                }
            }

            $grs = \App\Models\GoodsReceipt::with('purchaseOrder.vendor')
                        ->whereIn('gr_number', array_unique($grNumbers))
                        ->get()
                        ->keyBy('gr_number');

            $count = 0;
            foreach ($activeBatches as $batch) {
                if ($count >= 50) break; // LIMIT 50 DATA AGAR BROWSER TIDAK NGEHANG

                $mut = $batch['mutation'];
                $sisa = $batch['sisa'];
                $awal = $batch['awal']; // <- TARIK DATA AWAL

                $vendorName = '-';
                if (isset($grs[$mut->reference_number]) && $grs[$mut->reference_number]->purchaseOrder && $grs[$mut->reference_number]->purchaseOrder->vendor) {
                    $vendorName = $grs[$mut->reference_number]->purchaseOrder->vendor->name;
                }

                $date = \Carbon\Carbon::parse($mut->created_at)->format('d/m/Y');

                // 🔥 PERUBAHAN TEXT: MENAMPILKAN SISA DAN AWAL 🔥
                $text = "[Sisa: {$sisa} / Awal: {$awal}] | {$mut->reference_number} | Vendor: {$vendorName} | Tgl: {$date}";

                // Saring berdasarkan ketikan user (Live Search)
                if (!empty($search) && !str_contains(strtolower($text), $search)) {
                    continue;
                }

                $formatted[] = ['id' => $mut->reference_number, 'text' => $text, 'sisa' => $sisa];
                $count++;
            }

            return response()->json($formatted);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Error Search Batches: " . $e->getMessage());
            return response()->json(['error' => 'Gagal memuat batch'], 500);
        }
    }

    public function searchSns(Request $request)
    {
        $search = $request->search;
        $itemId = $request->item_id;
        $warehouseId = $request->warehouse_id;

        $query = \DB::table('item_serials')
                    ->where('item_id', $itemId)
                    ->where('status', 'AVAILABLE');

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($search) {
            $query->where('serial_number', 'like', "%{$search}%");
        }

        $sns = $query->limit(50)->get();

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
