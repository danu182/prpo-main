@extends('layouts.app')

@push('css')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

<style>
    /* Styling Select2 */
    .select2-container--bootstrap-5 .select2-selection { border-radius: 8px; min-height: 40px; font-size: 0.85rem; border-color: #dee2e6; }
    .select2-container--bootstrap-5.select2-container--focus .select2-selection { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15); }

    /* Modern Input Styling */
    .form-input-custom { border: 1px solid #dee2e6; border-radius: 8px; font-size: 0.85rem; min-height: 40px; transition: all 0.2s; }
    .form-input-custom:focus { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15); background-color: #fff; }

    /* Input Group Modern */
    .input-group-modern { border-radius: 8px; overflow: hidden; border: 1px solid #dee2e6; display: flex; }
    .input-group-modern:focus-within { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15); }
    .input-group-modern input, .input-group-modern select, .input-group-modern .input-group-text { border: none !important; background: transparent; }
    .input-group-modern .input-group-text { background-color: #f8f9fa; color: #6c757d; font-weight: 600; border-right: 1px solid #dee2e6 !important; }

    /* Fixed Sidebar Summary */
    .summary-card { position: sticky; top: 20px; border-radius: 16px; border: 1px solid #e9ecef; }

    /* CSS VALIDASI ERROR */
    .is-invalid { border-color: #dc3545 !important; background-color: #fff8f8 !important; }
    .input-group-modern:has(.is-invalid) { border-color: #dc3545 !important; box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25) !important; }

    /* STYLING KHUSUS CKEDITOR */
    .ck-editor__editable_inline { min-height: 120px; font-size: 0.85rem; }
    input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
</style>
@endpush

@section('content')
@php
    // 1. Mata Uang Default Dinamis dari Master Table `currencies`
    $defaultCurrencyObj  = $currencies->firstWhere('is_default', true) ?? $currencies->first();
    $defaultCurrencyCode = strtoupper((string) old('currency', $defaultCurrency ?? optional($defaultCurrencyObj)->code ?? 'IDR'));
    $currenciesById      = $currencies->keyBy('id');

    // 2. Konfigurasi Pembulatan dari Controller `$roundingConfig` (Fallback ke RoundingService)
    $serviceCfg  = $roundingConfig ?? \App\Services\RoundingService::getConfig();
    $rawDefault  = $serviceCfg['mode']
        ?? $serviceCfg['default_mode']
        ?? $serviceCfg['rounding_mode']
        ?? $serviceCfg['default']
        ?? 'none';

    $defaultMode = strtolower(trim((string) $rawDefault));
    $modeMap = [
        'nearest'  => 'nearest', 'terdekat' => 'nearest', 'round' => 'nearest',
        'up'       => 'up',      'ceil'     => 'up',      'ke atas' => 'up',
        'down'     => 'down',    'floor'    => 'down',    'ke bawah' => 'down',
        'none'     => 'none',    'murni'    => 'none',    '' => 'none',
    ];
    $normalizedMode = $modeMap[$defaultMode] ?? 'none';

    $upStepVal   = (float) ($serviceCfg['up_step'] ?? $serviceCfg['step_up'] ?? $serviceCfg['step'] ?? 1);
    $downStepVal = (float) ($serviceCfg['down_step'] ?? $serviceCfg['step_down'] ?? $serviceCfg['step'] ?? 1);

    $rConfig = [
        'default_mode' => $normalizedMode,
        'up_step'      => max(0.01, $upStepVal),
        'down_step'    => max(0.01, $downStepVal),
    ];

    $activeRoundingMode = strtolower(trim((string) old('rounding_mode', $rConfig['default_mode'])));
    $upStepFormatted    = fmod($rConfig['up_step'], 1) == 0 ? number_format($rConfig['up_step'], 0, ',', '.') : number_format($rConfig['up_step'], 2, ',', '.');
    $downStepFormatted  = fmod($rConfig['down_step'], 1) == 0 ? number_format($rConfig['down_step'], 0, ',', '.') : number_format($rConfig['down_step'], 2, ',', '.');

    // 3. Cache daftar gudang untuk menampilkan badge Gudang Tujuan
    $warehousesMap = \Illuminate\Support\Facades\Schema::hasTable('warehouses')
        ? \Illuminate\Support\Facades\DB::table('warehouses')->pluck('name', 'id')->toArray()
        : [];

    // 4. Data Tingkat Approval PR untuk Modal Intip PR
    $prApprovals = \App\Models\DocumentApproval::with(['role'])
        ->where('document_id', $pr->id)
        ->whereIn('document_type', [get_class($pr), 'App\Models\PurchaseRequest', 'PR', 'PurchaseRequest'])
        ->orderBy('step_order', 'asc')
        ->get();

    // 5. Data Vendor Quotes & Lampiran PR untuk seluruh item (1 query bebas N+1)
    $prItemIds = $pr->items->pluck('id')->toArray();
    $vendorQuotesDb = \Illuminate\Support\Facades\DB::table('purchase_request_item_vendors')
        ->whereIn('pr_item_id', $prItemIds)
        ->get();
    $quoteIds = $vendorQuotesDb->pluck('id')->toArray();
    $quoteAttachmentsMap = !empty($quoteIds)
        ? \Illuminate\Support\Facades\DB::table('pr_vendor_attachments')
            ->whereIn('pr_item_vendor_id', $quoteIds)
            ->get()
            ->groupBy('pr_item_vendor_id')
        : collect();
    $vendorsById = $vendors->keyBy('id');
@endphp

<form action="{{ route('po.store_from_pr', $pr->pr_number) }}" method="POST" id="poForm" enctype="multipart/form-data" novalidate>
    @csrf

    {{-- HEADER --}}
    <div class="pb-3 mb-4 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4 class="mb-1 text-dark fw-bolder"><i class="bi bi-cart-plus me-2 text-primary"></i> Terbitkan Purchase Order</h4>
            <div class="text-muted small">
                Konversi PR
                <a href="{{ route('pr.show', $pr->pr_number) }}" target="_blank" class="fw-bold text-primary text-decoration-none">
                    {{ $pr->pr_number }} <i class="bi bi-box-arrow-up-right" style="font-size: 0.7rem;"></i>
                </a>
                menjadi dokumen PO resmi.
            </div>
        </div>
        <div class="gap-2 d-flex flex-wrap">
            <button type="button" class="px-3 btn btn-outline-primary fw-bold rounded-pill" data-bs-toggle="modal" data-bs-target="#modalIntipPr">
                <i class="bi bi-eye me-1"></i> Intip PR &amp; Approval
            </button>
            <a href="{{ route('po.index') }}" class="px-4 border btn btn-light fw-bold rounded-pill">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
            <button type="submit" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill">
                <i class="bi bi-send-check me-1"></i> Terbitkan PO
            </button>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-4 border-0 shadow-sm alert alert-danger rounded-4">
            <div class="mb-1 fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>Gagal Menyimpan:</div>
            <ul class="mb-0 small">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4">
        {{-- ================= AREA KIRI (FORM UTAMA) ================= --}}
        <div class="col-xl-8 col-lg-7">

            {{-- RIWAYAT PO DARI PR INI (JIKA ADA) --}}
            @if(isset($existingPos) && $existingPos->count() > 0)
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header d-flex align-items-center">
                    <div class="p-2 me-3 bg-info bg-opacity-10 text-info rounded-circle d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <h6 class="mb-0 fw-bold">Riwayat PO dari PR Ini</h6>
                </div>
                <div class="p-3 card-body">
                    <div class="bg-white border table-responsive rounded-3">
                        <table class="table mb-0 align-middle table-sm table-hover">
                            <thead class="bg-light text-muted small text-uppercase">
                                <tr>
                                    <th class="py-2 ps-3">No. PO</th>
                                    <th class="py-2">Tanggal</th>
                                    <th class="py-2">Vendor</th>
                                    <th class="py-2 text-end">Total Nilai</th>
                                    <th class="py-2 text-center">Status</th>
                                    <th class="py-2 text-center pe-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                @foreach($existingPos as $epo)
                                <tr>
                                    <td class="py-2 ps-3 fw-bold text-primary">{{ $epo->po_number }}</td>
                                    <td class="py-2 text-muted">{{ \Carbon\Carbon::parse($epo->po_date)->format('d M Y') }}</td>
                                    <td class="py-2 fw-bold text-dark">{{ optional($epo->vendor)->name ?? 'Vendor Dihapus' }}</td>
                                    <td class="py-2 text-end text-success fw-bold">{{ $epo->currency ?? $defaultCurrencyCode }} {{ number_format($epo->grand_total, 2, ',', '.') }}</td>
                                    <td class="py-2 text-center">
                                        <span class="px-2 badge bg-secondary rounded-pill" style="font-size: 0.65rem;">
                                            {{ optional($epo->status)->name ?? 'DRAFT' }}
                                        </span>
                                    </td>
                                    <td class="py-2 text-center pe-3">
                                        <a href="{{ route('po.show', $epo->po_number) }}" target="_blank" class="px-3 py-0 btn btn-sm btn-outline-info rounded-pill fw-bold" style="font-size: 0.7rem;">
                                            Lihat PO <i class="bi bi-box-arrow-up-right ms-1"></i>
                                        </a>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            {{-- 1. PENAGIHAN & PENGIRIMAN --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header d-flex align-items-center">
                    <div class="p-2 me-3 bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <h6 class="mb-0 fw-bold">Penagihan &amp; Pengiriman</h6>
                </div>
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold text-dark">Tagihan Ke (Bill To) <span class="text-danger">*</span></label>
                            <select name="billing_company_id" id="billToSelect" class="form-select select2-init" required onchange="updateShippingAddress()">
                                <option value="">-- Pilih PT Penagih --</option>
                                @foreach($companies as $c)
                                    <option value="{{ $c->id }}" data-address="{{ $c->address ?? '' }}" {{ old('billing_company_id', $pr->company_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Mata Uang <span class="text-danger">*</span></label>
                            <select name="currency" id="currencySelect" class="form-select bg-light fw-bold text-primary form-input-custom" required onchange="updateCurrencySymbol()">
                                @foreach($currencies as $curr)
                                    <option value="{{ $curr->code }}" {{ strtoupper($curr->code) === $defaultCurrencyCode ? 'selected' : '' }}>
                                        {{ $curr->code }} - {{ $curr->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">No. Invoice (Opsional)</label>
                            <input type="text" name="invoice_number" class="form-control form-input-custom fw-bold text-primary" value="{{ old('invoice_number') }}" placeholder="Bisa dikosongkan &amp; diisi menyusul...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">No. Rekening (Account No)</label>
                            <input type="text" name="account_number" class="form-control form-input-custom fw-bold text-success" value="{{ old('account_number') }}" placeholder="Bisa dikosongkan &amp; diisi menyusul...">
                        </div>
                        <div class="col-12">
                            <div class="mb-2 d-flex justify-content-between align-items-end">
                                <label class="mb-0 form-label small fw-bold text-dark">Lokasi Pengiriman (Ship To) <span class="text-danger">*</span></label>
                                <button type="button" class="p-0 text-decoration-none btn btn-sm btn-link" onclick="updateShippingAddress(true)"><i class="bi bi-arrow-counterclockwise"></i> Reset ke Alamat PT</button>
                            </div>
                            <textarea name="shipping_address" id="shippingAddressInput" rows="2" class="form-control form-input-custom bg-light" required>{{ old('shipping_address', $defaultShippingAddress) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. DAFTAR BARANG PESANAN --}}
            <div class="mt-4 mb-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 text-dark fw-bolder"><i class="bi bi-box-seam me-2 text-primary"></i>Daftar Barang Pesanan</h5>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="checkAllItems" checked style="cursor: pointer;">
                    <label class="form-check-label small fw-bold text-muted" for="checkAllItems">Pilih Semua</label>
                </div>
            </div>

            <div id="itemsContainer">
                @foreach($pr->items as $index => $item)
                    @php
                        $masterItem  = $item->item;
                        $baseUomId   = optional($masterItem)->uom_id;
                        $baseUomName = strtoupper(optional(optional($masterItem)->uom)->name ?? optional($masterItem)->unit ?? '');

                        $nativePrItem = \Illuminate\Support\Facades\DB::table('purchase_request_items')->where('id', $item->id)->first();

                        $prUomId    = $nativePrItem->uom_id ?? null;
                        $rawPrUom   = $nativePrItem->uom ?? $baseUomName;
                        $prConvRate = 1;
                        $cleanPrUom = $baseUomName;

                        $matchedAltById = null;
                        if ($prUomId && $prUomId != $baseUomId && $masterItem) {
                            $matchedAltById = \Illuminate\Support\Facades\DB::table('item_uoms')
                                ->where('id', $prUomId)
                                ->where('item_id', $masterItem->id)
                                ->first();
                        }

                        if ($matchedAltById) {
                            $prConvRate = (float) $matchedAltById->conversion_qty;
                            $cleanPrUom = strtoupper($matchedAltById->uom_name);
                            $prUomId    = $matchedAltById->id;
                        } else {
                            if (is_string($rawPrUom) && str_starts_with(trim($rawPrUom), '{')) {
                                $uomObj = json_decode($rawPrUom, true);
                                if ($uomObj) {
                                    $uomObjLower = array_change_key_case($uomObj, CASE_LOWER);
                                    $rawPrUom = $uomObjLower['uom_name'] ?? $uomObjLower['name'] ?? $uomObjLower['code'] ?? $baseUomName;
                                }
                            }

                            $stringToMatch = strtoupper(trim(preg_replace('/ \(Isi:.*\)/i', '', $rawPrUom)));
                            $stringToMatch = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', $stringToMatch));

                            if ($masterItem && $stringToMatch !== '' && $stringToMatch !== $baseUomName) {
                                $matchedAltByName = \Illuminate\Support\Facades\DB::table('item_uoms')
                                    ->where('item_id', $masterItem->id)
                                    ->whereRaw('UPPER(uom_name) = ?', [$stringToMatch])
                                    ->first();

                                if ($matchedAltByName) {
                                    $prConvRate = (float) $matchedAltByName->conversion_qty;
                                    $cleanPrUom = strtoupper($matchedAltByName->uom_name);
                                    $prUomId    = $matchedAltByName->id;
                                }
                            } else {
                                $prUomId    = $baseUomId;
                                $cleanPrUom = $baseUomName;
                            }
                        }

                        $safePrUom = $prConvRate > 1 ? $cleanPrUom . ' (Isi: ' . $prConvRate . ' ' . $baseUomName . ')' : $cleanPrUom;

                        $targetBaseQty    = (float) $nativePrItem->qty * $prConvRate;
                        $orderedBaseQty   = (float) ($nativePrItem->ordered_qty ?? 0) * $prConvRate;
                        $sisaBaseQty      = max(0, $targetBaseQty - $orderedBaseQty);
                        $remainingNominal = $prConvRate > 0 ? round($sisaBaseQty / $prConvRate, 4) : 0;

                        $itemStatus = strtoupper(trim($nativePrItem->status ?? ''));
                        if ($sisaBaseQty <= 0 || !in_array($itemStatus, ['APPROVED', 'PARTIAL', 'PARTIAL_PO'])) { continue; }

                        $itemQuotes = $vendorQuotesDb->where('pr_item_id', $item->id)->values();
                        $suggestedVendorId = $item->suggested_vendor_id;
                        $quote = $suggestedVendorId
                            ? $itemQuotes->firstWhere('vendor_id', $suggestedVendorId)
                            : $itemQuotes->first();
                        $price = $quote ? (float) ($quote->quoted_price ?? 0) : 0;

                        $existingAliases = optional($masterItem)->aliases ?? collect();

                        // Alokasi Gudang dari PR
                        $prWarehouseId   = $nativePrItem->warehouse_id ?? null;
                        $prAllocationTxt = $nativePrItem->allocation_notes ?? null;
                        $prWarehouseName = ($prWarehouseId && isset($warehousesMap[$prWarehouseId])) ? $warehousesMap[$prWarehouseId] : null;
                    @endphp

                    <div class="mb-4 border-0 shadow-sm card item-card item-row" data-original-idx="{{ $index }}" data-pr-item-id="{{ $item->id }}" style="border-radius: 12px; overflow: hidden;">
                        <div class="px-4 py-3 bg-light border-bottom card-header d-flex justify-content-between align-items-center">
                            <div class="gap-3 d-flex align-items-center w-75">
                                <input type="checkbox" name="po_items[{{ $index }}][is_selected]" class="m-0 form-check-input row-checkbox" checked onchange="toggleRow(this)" style="transform: scale(1.3); cursor: pointer;">
                                <div>
                                    <div class="text-dark fw-bolder fs-6">{{ optional($masterItem)->name ?? 'Item Terhapus' }}</div>
                                    <div class="d-flex flex-wrap gap-1 mt-1 align-items-center">
                                        <span class="border badge bg-secondary-subtle text-secondary">{{ optional($masterItem)->code }}</span>
                                        @if($prWarehouseName)
                                            <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle">
                                                <i class="bi bi-building me-1"></i>Tujuan: {{ $prWarehouseName }}
                                            </span>
                                        @endif
                                        @if($itemQuotes->count() > 0)
                                            <button type="button" class="px-2 py-0 btn btn-sm btn-outline-primary rounded-pill fw-bold" style="font-size: 0.68rem;" onclick="openIntipPrModal({{ $item->id }})">
                                                <i class="bi bi-shop me-1"></i>{{ $itemQuotes->count() }} Penawaran PR
                                            </button>
                                        @endif
                                    </div>
                                    <input type="hidden" name="po_items[{{ $index }}][item_id]" value="{{ $item->item_id }}">
                                    <input type="hidden" name="po_items[{{ $index }}][pr_item_id]" value="{{ $item->id }}">
                                    <input type="hidden" name="po_items[{{ $index }}][warehouse_id]" value="{{ $prWarehouseId }}">
                                    <input type="hidden" name="po_items[{{ $index }}][allocation_notes]" value="{{ $prAllocationTxt }}">
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="mb-1 small text-muted fw-bold text-uppercase">Netto Item</div>
                                <h5 class="mb-0 text-primary fw-bolder"><span class="currency-label fs-6 text-muted me-1">{{ $defaultCurrencyCode }}</span><span class="subtotal-display">0</span></h5>
                                <input type="hidden" class="subtotal-input" value="0">
                            </div>
                        </div>

                        <div class="p-4 card-body">
                            <div class="pb-4 mb-4 row g-3 border-bottom">
                                <div class="col-md-5">
                                    <label class="form-label small fw-bold text-dark">Vendor Aktual <span class="text-danger">*</span></label>
                                    <select name="po_items[{{ $index }}][vendor_id]" class="form-select select2-init vendor-select" required>
                                        <option value="">- Pilih Vendor -</option>
                                        @foreach($vendors as $v)
                                            <option value="{{ $v->id }}" {{ ($quote && $quote->vendor_id == $v->id) ? 'selected' : '' }}>{{ $v->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="gap-2 mt-2 d-flex">
                                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill fw-bold btn-pecah" onclick="splitItem(this)"><i class="bi bi-diagram-2-fill"></i> Pecah Vendor</button>
                                    </div>

                                    {{-- INPUT NAMA TOKO SPESIFIK --}}
                                    <div class="mt-3">
                                        <label class="form-label small fw-bold text-dark">Nama Toko Spesifik (Opsional)</label>
                                        <input type="text" name="po_items[{{ $index }}][vendor_sub_name]" class="form-control form-input-custom" value="{{ old("po_items.$index.vendor_sub_name") }}" placeholder="Contoh: Toko Kertas Online">
                                        <div class="mt-1 text-muted form-text" style="font-size: 0.68rem;">Gunakan ini jika Anda memilih vendor berupa Marketplace.</div>
                                    </div>
                                </div>

                                <div class="col-md-7">
                                    <div class="row g-3">
                                        <div class="col-md-7">
                                            <div class="mb-3">
                                                <label class="form-label small fw-bold text-dark">
                                                    Nama Alternatif / Nama Barang di PO
                                                    <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle ms-1" style="font-size: 0.65rem;">Auto-Simpan Varian</span>
                                                </label>
                                                <input type="text"
                                                       name="po_items[{{ $index }}][item_name_override]"
                                                       list="pr_alias_list_{{ $index }}"
                                                       class="form-control form-input-custom fw-bold text-primary input-alias-override"
                                                       value="{{ $item->item_name ?? optional($masterItem)->name }}"
                                                       placeholder="Pilih saran atau ketik nama alternatif...">
                                                <datalist id="pr_alias_list_{{ $index }}">
                                                    @foreach($existingAliases as $al)
                                                        <option value="{{ $al->alias_name }}"></option>
                                                    @endforeach
                                                </datalist>
                                            </div>
                                            <label class="form-label small fw-bold text-dark">Spesifikasi Detail (Bisa diedit)</label>
                                            <textarea name="po_items[{{ $index }}][notes]" id="spec_{{ $index }}" class="form-control ckeditor-spec" placeholder="Ketik spesifikasi detail di sini...">{!! $item->specification ?? $item->notes !!}</textarea>

                                            <div class="mt-3">
                                                <label class="form-label small fw-bold text-dark">Remark (Opsional)</label>
                                                <input type="text" name="po_items[{{ $index }}][remark]" class="form-control form-input-custom" placeholder="Ketik remark di sini...">
                                            </div>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label small fw-bold text-dark"><i class="bi bi-paperclip text-primary"></i> Dokumen Pendukung Item</label>
                                            <div class="p-3 border rounded shadow-sm bg-light border-secondary-subtle">
                                                <div class="mb-2"><span class="small fw-bold text-muted">File Lampiran PO:</span></div>
                                                <div id="fileListContainer_{{ $index }}" class="gap-1 mb-2 d-flex flex-column"></div>
                                                <div id="hiddenFileInputs_{{ $index }}" style="display: none;"></div>
                                                <button type="button" class="py-2 mb-2 bg-white btn btn-sm btn-outline-primary w-100 fw-bold" style="border-style: dashed; border-width: 2px;" onclick="triggerFilePicker('{{ $index }}')">
                                                    <i class="bi bi-plus-lg me-1"></i> Tambah File
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-dark w-100 rounded-pill fw-bold" style="font-size: 0.72rem;" onclick="openIntipPrModal({{ $item->id }})">
                                                    <i class="bi bi-eye me-1"></i> Lihat Referensi PR
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Qty &amp; Satuan <span class="text-danger">*</span></label>
                                    <div class="mb-1 shadow-sm input-group-modern">
                                        <input type="number" name="po_items[{{ $index }}][qty]" id="qty-input-{{ $index }}" class="text-center form-control fw-bolder qty-input text-primary" value="{{ $remainingNominal }}" max="{{ $remainingNominal }}" min="0.01" step="0.01" data-base-remaining="{{ $sisaBaseQty }}" oninput="calculateRow(this)" required>
                                    </div>
                                    <select name="po_items[{{ $index }}][uom_id]" class="shadow-sm form-select border-primary text-primary fw-bold uom-selector" data-current-conv="{{ $prConvRate }}" onchange="updateRowUom(this, {{ $index }})">
                                        <option value="{{ $prUomId }}" data-name="{{ $safePrUom }}" data-conv="{{ $prConvRate }}" selected>
                                            {{ $cleanPrUom }} @if($prConvRate > 1) (Isi: {{ (float) $prConvRate }} {{ $baseUomName }}) @endif [PR]
                                        </option>
                                        @if($prConvRate != 1)
                                            <option value="{{ $baseUomId }} " data-name="{{ $baseUomName }}" data-conv="1">{{ $baseUomName }} (Ecer)</option>
                                        @endif
                                        @if(optional($masterItem)->itemUoms)
                                            @foreach($masterItem->itemUoms as $altUom)
                                                @php
                                                    $altVal          = $altUom->uom_id ?? $altUom->id;
                                                    $altConv         = (float) $altUom->conversion_qty;
                                                    $safeAltVal      = $altVal . str_repeat(' ', $loop->iteration + 1);
                                                    $isExactSameAsPr = ($altConv == $prConvRate && strtoupper(trim($altUom->uom_name)) === strtoupper($cleanPrUom));
                                                @endphp
                                                @if($altConv != 1 && !$isExactSameAsPr)
                                                    <option value="{{ $safeAltVal }}" data-name="{{ strtoupper($altUom->uom_name) }} (Isi: {{ $altConv }} {{ $baseUomName }})" data-conv="{{ $altConv }}">
                                                        {{ strtoupper($altUom->uom_name) }} (Isi: {{ $altConv }})
                                                    </option>
                                                @endif
                                            @endforeach
                                        @endif
                                    </select>
                                    <input type="hidden" name="po_items[{{ $index }}][uom]" id="uom-name-{{ $index }}" value="{{ $safePrUom }}">
                                    <div class="mt-1 text-muted" style="font-size: 0.7rem;" id="max-help-{{ $index }}">
                                        Sisa Jatah PR: <strong class="text-danger" id="max-val-{{ $index }}">{{ $remainingNominal }}</strong>
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Harga Satuan <span class="text-danger">*</span></label>
                                    <div class="shadow-sm input-group-modern">
                                        <span class="input-group-text currency-label">{{ $defaultCurrencyCode }}</span>
                                        <input type="number" name="po_items[{{ $index }}][unit_price]" class="form-control text-end fw-bold price-input" value="{{ $price }}" min="0" step="any" oninput="calculateRow(this)" required>
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Diskon per Item</label>
                                    <div class="shadow-sm input-group-modern">
                                        <select name="po_items[{{ $index }}][discount_type]" class="text-center form-select fw-bold text-secondary disc-type" style="flex: 0 0 85px;" onchange="calculateRow(this)">
                                            <option value="PERCENT">%</option>
                                            <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                                        </select>
                                        <input type="number" name="po_items[{{ $index }}][discount_value]" class="form-control text-end fw-bold text-danger disc-val" value="0" min="0" step="any" oninput="calculateRow(this)">
                                    </div>
                                    <input type="hidden" name="po_items[{{ $index }}][discount_amount]" class="disc-amt-hidden" value="0">
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Pajak</label>
                                    <div class="shadow-sm input-group-modern">
                                        <select name="po_items[{{ $index }}][tax_type]" class="text-center form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleTaxUI(this); calculateRow(this)">
                                            <option value="PERCENT">%</option>
                                            <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                                        </select>
                                        <select name="po_items[{{ $index }}][tax_id]" class="form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateRow(this)">
                                            <option value="" data-rate="0">- Tanpa Pajak -</option>
                                            <option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                                            @foreach($taxes as $tax)
                                                <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}">{{ $tax->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" name="po_items[{{ $index }}][tax_value]" class="form-control text-end fw-bold text-info tax-val-input d-none" value="0" min="0" step="any" oninput="calculateRow(this)">
                                    </div>
                                    <input type="hidden" name="po_items[{{ $index }}][tax_amount]" class="tax-amt-hidden" value="0">
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- 3. BIAYA LAIN & POTONGAN LAIN --}}
            <div class="mt-2 mb-4 row g-4">
                <div class="col-md-6">
                    <div class="border-0 shadow-sm card rounded-4 h-100">
                        <div class="py-3 bg-white border-bottom card-header d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 text-dark fw-bold"><i class="bi bi-truck text-success me-2"></i>Biaya Tambahan (+)</h6>
                            <button type="button" class="border btn btn-sm btn-light text-primary rounded-pill fw-bold" onclick="addChargeRow()"><i class="bi bi-plus-lg"></i> Baris</button>
                        </div>
                        <div class="p-3 bg-light card-body rounded-bottom-4">
                            <table class="table mb-0 table-borderless table-sm">
                                <tbody id="chargesContainer"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border-0 shadow-sm card rounded-4 h-100">
                        <div class="py-3 bg-white border-bottom card-header d-flex justify-content-between align-items-center">
                            <h6 class="mb-0 text-dark fw-bold"><i class="bi bi-ticket-perforated text-danger me-2"></i>Potongan Voucher (-)</h6>
                            <button type="button" class="border btn btn-sm btn-light text-danger rounded-pill fw-bold" onclick="addExtraDiscRow()"><i class="bi bi-plus-lg"></i> Baris</button>
                        </div>
                        <div class="p-3 bg-light card-body rounded-bottom-4">
                            <table class="table mb-0 table-borderless table-sm">
                                <tbody id="extraDiscContainer"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- CATATAN & UPLOAD HEADER PO --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-file-text me-2 text-primary"></i>Catatan Internal / Pesan Utama PO</label>
                            <textarea name="notes" class="form-control form-input-custom bg-light" rows="3">{{ old('notes', $pr->description ?? '') }}</textarea>
                        </div>
                        <div class="border-start col-md-6 ps-md-4">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-cloud-upload me-1 text-primary"></i>Upload Dokumen Header PO</label>
                            <div class="mt-1 mb-2 form-text text-muted" style="font-size: 0.75rem;">Opsional: Lampirkan dokumen global seperti Kontrak Kerja, dll.</div>
                            <input type="file" name="header_attachments[]" class="border-secondary-subtle form-control form-control-sm" multiple accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.doc,.docx">
                        </div>
                    </div>
                </div>
            </div>

            {{-- JALUR PERSETUJUAN KHUSUS --}}
            <div class="mb-4 border-0 border-4 shadow-sm card rounded-4 border-start border-warning">
                <div class="py-3 bg-white border-bottom card-header d-flex align-items-center">
                    <div class="p-2 me-3 bg-warning bg-opacity-10 text-warning rounded-circle d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                        <i class="bi bi-diagram-3-fill"></i>
                    </div>
                    <h6 class="mb-0 fw-bold">Jalur Persetujuan Khusus (Opsional)</h6>
                </div>
                <div class="p-4 bg-light card-body rounded-bottom-4">
                    <select name="custom_workflow_id" class="form-select select2-init border-warning-subtle fw-bold text-dark">
                        <option value="">-- Ikuti Standar Departemen (Default) --</option>
                        @if(isset($customWorkflows) && count($customWorkflows) > 0)
                            @foreach($customWorkflows as $cw)
                                <option value="{{ $cw->id }}" {{ old('custom_workflow_id') == $cw->id ? 'selected' : '' }}>{{ $cw->name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>
            </div>
        </div>

        {{-- ================= AREA KANAN (RINGKASAN & JADWAL) ================= --}}
        <div class="col-xl-4 col-lg-5">
            <div class="overflow-hidden bg-white shadow-lg card summary-card">
                <div class="p-4 text-center text-white bg-primary">
                    <div class="mb-2 small fw-bolder text-white-50 text-uppercase" style="letter-spacing: 1.5px;">Estimasi Total PO</div>
                    <div class="d-flex justify-content-center align-items-center">
                        <span class="opacity-75 currency-label fs-5 me-2 fw-bold">{{ $defaultCurrencyCode }}</span>
                        <h1 class="mb-0 fw-bolder" id="lblGrandTotal" style="font-size: 2.5rem;">0</h1>
                    </div>
                </div>

                <div class="p-4 card-body">
                    <div class="p-3 mb-3 border bg-light rounded-3 border-warning-subtle">
                        <label class="mb-2 form-label small fw-bold text-dark"><i class="bi bi-tags-fill me-1 text-danger"></i> Diskon Global (Header PO)</label>
                        <div id="globalDiscContainer">
                            <div class="pb-2 mb-2 border-white global-disc-row border-bottom position-relative">
                                <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                                    <select name="global_discounts[0][vendor_id]" class="bg-white border-0 form-select text-dark small fw-bold dynamic-vendor-select" style="max-width: 120px;">
                                        <option value="ALL">- Semua Vendor -</option>
                                    </select>
                                    <select name="global_discounts[0][type]" class="px-1 text-center border-0 form-select bg-light fw-bold" style="flex: 0 0 75px;" onchange="calculateGrandTotal()">
                                        <option value="PERCENT">%</option>
                                        <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                                    </select>
                                    <input type="number" name="global_discounts[0][value]" class="px-2 border-0 form-control text-end fw-bold text-danger global-disc-val" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                                </div>
                            </div>
                        </div>
                        <button type="button" class="p-0 btn btn-sm btn-link text-decoration-none small" onclick="addGlobalDiscRow()"><i class="bi bi-plus-circle"></i> Tambah Diskon Vendor Lain</button>
                    </div>

                    <div class="p-3 mb-3 border bg-light rounded-3 border-primary-subtle">
                        <label class="mb-2 form-label small fw-bold text-dark"><i class="bi bi-bank me-1 text-primary"></i> Pajak Global (Header PO)</label>
                        <div id="globalTaxContainer">
                            <div class="pb-2 mb-2 border-white global-tax-row border-bottom position-relative">
                                <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                                    <select name="global_taxes[0][vendor_id]" class="bg-white border-0 form-select text-dark small fw-bold dynamic-vendor-select" style="max-width: 120px;">
                                        <option value="ALL">- Semua Vendor -</option>
                                    </select>
                                    <select name="global_taxes[0][type]" class="px-1 text-center bg-white border-0 form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 75px;" onchange="toggleTaxUI(this); calculateGrandTotal()">
                                        <option value="PERCENT">%</option>
                                        <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                                    </select>
                                    <select name="global_taxes[0][tax_id]" class="bg-white border-0 form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateGrandTotal()">
                                        <option value="" data-rate="0">- Tanpa Pajak -</option>
                                        <option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                                        @foreach($taxes as $tax)
                                            <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}">{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="global_taxes[0][value]" class="px-2 border-0 form-control text-end fw-bold text-primary tax-val-input global-tax-val d-none" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                                </div>
                            </div>
                        </div>
                        <button type="button" class="p-0 btn btn-sm btn-link text-decoration-none small" onclick="addGlobalTaxRow()"><i class="bi bi-plus-circle"></i> Tambah Pajak Vendor Lain</button>
                    </div>

                    <div class="p-3 mb-4 border bg-light rounded-3 border-secondary-subtle">
                        <label for="rounding_mode" class="mb-2 form-label small fw-bold text-dark">
                            <i class="bi bi-calculator me-1 text-primary"></i> Mode Pembulatan (Per PO Vendor)
                        </label>
                        <select name="rounding_mode"
                                id="rounding_mode"
                                class="bg-white shadow-sm form-select form-select-sm fw-semibold"
                                data-up-step="{{ $rConfig['up_step'] }}"
                                data-down-step="{{ $rConfig['down_step'] }}"
                                onchange="calculateGrandTotal()">
                            <option value="none" {{ $activeRoundingMode === 'none' ? 'selected' : '' }}>Tanpa Pembulatan (Murni)</option>
                            <option value="up" {{ $activeRoundingMode === 'up' ? 'selected' : '' }}>Pembulatan Ke Atas (Kelipatan {{ $upStepFormatted }})</option>
                            <option value="down" {{ $activeRoundingMode === 'down' ? 'selected' : '' }}>Pembulatan Ke Bawah (Kelipatan {{ $downStepFormatted }})</option>
                            <option value="nearest" {{ $activeRoundingMode === 'nearest' ? 'selected' : '' }}>Pembulatan Terdekat (Kelipatan {{ $upStepFormatted }})</option>
                        </select>
                    </div>

                    <h6 class="pb-2 mb-3 text-dark fw-bold border-bottom">Rincian Kalkulasi</h6>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Bruto (Item)</span><span class="text-dark fw-bold" id="lblSubtotal">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger"><span>Total Diskon Item (-)</span><span class="fw-bold" id="lblTotalItemDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-primary fw-bolder"><span>DPP (Dasar Pajak)</span><span id="lblDpp">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger fw-bolder"><span>Diskon Global (-)</span><span id="lblGlobalDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Pajak (+)</span><span class="text-dark fw-bold" id="lblTax">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-success"><span>Biaya Tambahan (+)</span><span class="fw-bold" id="lblCharges">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger"><span>Potongan Voucher (-)</span><span class="fw-bold" id="lblExtraDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Sebelum Pembulatan</span><span class="fw-semibold" id="lblRawTotal">0</span></div>
                    <div class="pb-3 mb-4 border-bottom d-flex justify-content-between small text-primary"><span>Selisih Pembulatan</span><span class="fw-bold" id="lblRoundingDiff">0</span></div>

                    <h6 class="pt-2 pb-2 mb-3 text-dark fw-bold border-bottom">Jadwal &amp; Pembayaran</h6>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Tanggal PO <span class="text-danger">*</span></label>
                        <input type="date" name="po_date" id="poDateInput" class="form-control form-input-custom fw-bold" value="{{ old('po_date', date('Y-m-d')) }}" required onchange="calculateDueDate()">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Termin Pembayaran <span class="text-danger">*</span></label>
                        <select name="payment_term_id" id="paymentTermSelect" class="form-select form-input-custom fw-bold select2-init" required onchange="calculateDueDate()">
                            <option value="" data-days="0">- Pilih Termin -</option>
                            @foreach($paymentTerms as $term)
                                <option value="{{ $term->id }}" data-days="{{ $term->days }}" {{ old('payment_term_id') == $term->id ? 'selected' : '' }}>{{ $term->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Estimasi Kirim <span class="text-danger">*</span></label>
                        <input type="date" name="delivery_date" class="form-control form-input-custom fw-bold text-primary" value="{{ old('delivery_date') }}" required>
                    </div>
                    <div>
                        <label class="form-label small fw-bold text-danger">Jatuh Tempo Bayar</label>
                        <input type="date" name="due_date" id="dueDateInput" class="form-control form-input-custom bg-danger-subtle text-danger fw-bolder border-danger-subtle" value="{{ old('due_date') }}" readonly>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

{{-- ================= MODAL POP-UP INTIP PR, APPROVAL & REFERENSI VENDOR ================= --}}
<div class="modal fade" id="modalIntipPr" tabindex="-1" aria-labelledby="modalIntipPrLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="border-0 shadow-lg modal-content rounded-4">
            <div class="px-4 py-3 text-white modal-header bg-primary">
                <div>
                    <h5 class="mb-0 modal-title fw-bold" id="modalIntipPrLabel">
                        <i class="bi bi-file-earmark-text me-2"></i>Referensi Purchase Request: {{ $pr->pr_number }}
                    </h5>
                    <div class="small text-white-50">
                        Peminta: {{ optional($pr->user)->name ?? '-' }} &bull;
                        PT: {{ optional($pr->company)->name ?? '-' }} &bull;
                        Tgl Request: {{ \Carbon\Carbon::parse($pr->request_date)->format('d M Y') }}
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="p-4 modal-body bg-light">
                {{-- INFO DISCLAIMER --}}
                <div class="py-2 mb-3 border-0 shadow-sm alert alert-info small rounded-3">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Seluruh data vendor &amp; rekomendasi dari approver PR di bawah ini bersifat <strong>referensi (tidak mengikat)</strong>. Keputusan akhir pemilihan vendor &amp; harga tetap berada di bagian Pengadaan.
                </div>

                {{-- 1. TINGKAT APPROVAL PR --}}
                <div class="mb-4 border-0 shadow-sm card rounded-4">
                    <div class="py-2 bg-white card-header border-bottom">
                        <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-shield-check text-success me-2"></i>Riwayat &amp; Tingkat Approval PR</h6>
                    </div>
                    <div class="p-3 card-body">
                        @if($prApprovals->count() > 0)
                            <div class="flex-wrap gap-2 d-flex align-items-center">
                                @foreach($prApprovals as $appr)
                                    @php
                                        $uid = $appr->user_id ?? $appr->approver_id ?? $appr->specific_user_id ?? null;
                                        $namaAppr = $uid ? (optional(\App\Models\User::find($uid))->name ?? 'User #' . $uid) : (optional($appr->role)->name ?? 'Approver');
                                        $badgeColor = $appr->status === 'APPROVED' ? 'success' : ($appr->status === 'REJECTED' ? 'danger' : ($appr->status === 'PENDING' ? 'warning' : 'secondary'));
                                        $tglAppr = $appr->approved_at ? \Carbon\Carbon::parse($appr->approved_at)->format('d/m/Y H:i') : null;
                                    @endphp
                                    <div class="px-3 py-2 bg-white border rounded-3 border-{{ $badgeColor }} shadow-sm">
                                        <div class="fw-bold text-dark small">{{ $loop->iteration }}. {{ $namaAppr }}</div>
                                        <div class="mt-1 d-flex align-items-center gap-2">
                                            <span class="badge bg-{{ $badgeColor }} bg-opacity-10 text-{{ $badgeColor }} border border-{{ $badgeColor }}" style="font-size: 0.65rem;">{{ $appr->status }}</span>
                                            @if($tglAppr)
                                                <span class="text-muted" style="font-size: 0.68rem;">{{ $tglAppr }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    @if(!$loop->last)
                                        <i class="bi bi-arrow-right text-muted"></i>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <div class="small text-muted fst-italic">Tidak ada riwayat approval bertingkat tercatat untuk PR ini.</div>
                        @endif
                    </div>
                </div>

                {{-- 2. REFERENSI VENDOR & PENAWARAN PER ITEM --}}
                @foreach($pr->items as $mItem)
                    @php
                        $mQuotes = $vendorQuotesDb->where('pr_item_id', $mItem->id)->values();
                        $mLowest = $mQuotes->count() > 0 ? $mQuotes->min(fn($q) => (float) ($q->quoted_price ?? 0)) : 0;
                        $mRecVendor = $mItem->suggested_vendor_id ? $vendorsById->get($mItem->suggested_vendor_id) : null;
                        $mWhName = (!empty($mItem->warehouse_id) && isset($warehousesMap[$mItem->warehouse_id])) ? $warehousesMap[$mItem->warehouse_id] : null;
                    @endphp
                    <div class="mb-3 border-0 shadow-sm card rounded-4 modal-pr-item-card" id="modal-pr-item-{{ $mItem->id }}">
                        <div class="px-4 py-2 bg-white card-header border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <div class="fw-bold text-dark">{{ optional($mItem->item)->name ?? $mItem->item_name ?? 'Item #' . $mItem->id }}</div>
                                <div class="small text-muted">
                                    Qty PR: <strong>{{ (float) $mItem->qty }} {{ $mItem->uom ?? '' }}</strong>
                                    @if($mWhName)
                                        &bull; Gudang Tujuan: <span class="badge bg-info-subtle text-info-emphasis border">{{ $mWhName }}</span>
                                    @endif
                                </div>
                            </div>
                            @if($mRecVendor)
                                <span class="px-3 py-1 badge bg-primary-subtle text-primary border border-primary-subtle">
                                    <i class="bi bi-star-fill me-1"></i>Rekomendasi PR: {{ $mRecVendor->name }}
                                </span>
                            @endif
                        </div>

                        <div class="p-3 card-body">
                            @if($mQuotes->count() > 0)
                                <div class="row g-3">
                                    @foreach($mQuotes as $mq)
                                        @php
                                            $vObj = $vendorsById->get($mq->vendor_id);
                                            $mqCurr = optional($currenciesById->get($mq->currency_id))->code ?? $defaultCurrencyCode;
                                            $mqPrice = (float) ($mq->quoted_price ?? 0);
                                            $isLowest = $mQuotes->count() > 1 && $mqPrice > 0 && $mqPrice == $mLowest;
                                            $isRec = !empty($mItem->suggested_vendor_id) && $mItem->suggested_vendor_id == $mq->vendor_id;
                                            $mqFiles = $quoteAttachmentsMap->get($mq->id, collect());
                                        @endphp
                                        <div class="col-md-6">
                                            <div class="p-3 bg-white border rounded-3 h-100 {{ $isRec ? 'border-primary' : ($isLowest ? 'border-success' : 'border-secondary-subtle') }}">
                                                <div class="pb-2 mb-2 d-flex justify-content-between align-items-start border-bottom gap-2">
                                                    <div>
                                                        <div class="fw-bold text-dark"><i class="bi bi-shop text-muted me-1"></i>{{ optional($vObj)->name ?? 'Vendor #' . $mq->vendor_id }}</div>
                                                        <div class="mt-1 d-flex flex-wrap gap-1">
                                                            @if($isRec)
                                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.65rem;">Rekomendasi PR</span>
                                                            @endif
                                                            @if($isLowest)
                                                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.65rem;">Termurah</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="text-end text-success fw-bolder text-nowrap">
                                                        {{ $mqCurr }} {{ number_format($mqPrice, 0, ',', '.') }}
                                                    </div>
                                                </div>

                                                <div class="mb-2 small">
                                                    <div class="mb-1">
                                                        <span class="fw-bold text-muted">Link Produk:</span>
                                                        @if(!empty($mq->reference_link))
                                                            <a href="{{ $mq->reference_link }}" target="_blank" class="text-decoration-none fw-bold text-primary">
                                                                Buka Link <i class="bi bi-box-arrow-up-right" style="font-size: 0.7rem;"></i>
                                                            </a>
                                                        @else
                                                            <span class="text-muted fst-italic">-</span>
                                                        @endif
                                                    </div>
                                                    <div class="mb-1">
                                                        <span class="fw-bold text-muted">Catatan untuk Vendor:</span>
                                                        <div class="text-dark fst-italic">{{ $mq->notes ?: '-' }}</div>
                                                    </div>
                                                    <div>
                                                        <span class="fw-bold text-muted">Lampiran Penawaran:</span>
                                                        @if($mqFiles->count() > 0)
                                                            <div class="mt-1 d-flex flex-wrap gap-1">
                                                                @foreach($mqFiles as $att)
                                                                    <a href="{{ asset('storage/' . $att->file_path) }}" target="_blank" class="px-2 py-1 btn btn-sm btn-outline-secondary" style="font-size: 0.7rem;">
                                                                        <i class="bi bi-paperclip me-1"></i>{{ $att->file_name }}
                                                                    </a>
                                                                @endforeach
                                                            </div>
                                                        @else
                                                            <span class="text-muted fst-italic">-</span>
                                                        @endif
                                                    </div>
                                                </div>

                                                <button type="button"
                                                        class="mt-2 btn btn-sm btn-outline-success w-100 fw-bold rounded-pill"
                                                        onclick="applyPrQuoteFromModal('{{ $mItem->id }}', '{{ $mq->vendor_id }}', '{{ $mqPrice }}')">
                                                    <i class="bi bi-check2-circle me-1"></i> Pakai Vendor &amp; Harga Ini
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div class="small text-muted fst-italic">Belum ada data referensi vendor &amp; penawaran untuk item ini.</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="px-4 py-2 bg-white modal-footer border-top">
                <a href="{{ route('pr.show', $pr->pr_number) }}" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill fw-bold">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Buka Halaman Penuh PR
                </a>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<datalist id="chargeTypeList">@foreach($chargeTypes as $type) <option value="{{ $type->name }}"></option> @endforeach</datalist>
<datalist id="discountTypeList">@foreach($discountTypes as $type) <option value="{{ $type->name }}"></option> @endforeach</datalist>

<template id="chargeRowTemplate">
    <tr class="charge-row border-bottom">
        <td width="35%" class="p-1 pb-2"><input type="text" name="charges[INDEX][charge_type_id]" class="form-control form-input-custom" list="chargeTypeList" placeholder="Ketik Biaya..." required></td>
        <td width="30%" class="p-1 pb-2"><select name="charges[INDEX][vendor_id]" class="form-select form-input-custom text-secondary dynamic-vendor-select" style="font-size: 0.75rem;" required><option value="ALL">- Semua Vendor -</option></select></td>
        <td width="25%" class="p-1 pb-2"><input type="number" name="charges[INDEX][amount]" class="form-control form-input-custom text-end fw-bold text-success charge-input" placeholder="0" min="0" step="any" oninput="calculateGrandTotal()" required></td>
        <td width="10%" class="p-1 pb-2 text-center"><button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button></td>
    </tr>
</template>

<template id="extraDiscRowTemplate">
    <tr class="extradisc-row border-bottom">
        <td width="35%" class="p-1 pb-2"><input type="text" name="extra_discounts[INDEX][discount_type_id]" class="form-control form-input-custom" list="discountTypeList" placeholder="Ketik Voucher..." required></td>
        <td width="30%" class="p-1 pb-2"><select name="extra_discounts[INDEX][vendor_id]" class="form-select form-input-custom text-secondary dynamic-vendor-select" style="font-size: 0.75rem;" required><option value="ALL">- Semua Vendor -</option></select></td>
        <td width="25%" class="p-1 pb-2"><input type="number" name="extra_discounts[INDEX][amount]" class="form-control form-input-custom text-end fw-bold text-danger extradisc-input" placeholder="0" min="0" step="any" oninput="calculateGrandTotal()" required></td>
        <td width="10%" class="p-1 pb-2 text-center"><button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button></td>
    </tr>
</template>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>

<script>
    let chargeIdx = 100; let discIdx = 100; let splitIdx = 5000; let gDiscIdx = 0; let gTaxIdx = 0; let myEditors = {};

    function initSelect2() { $('.select2-init').select2({ theme: 'bootstrap-5', width: '100%' }); }

    function initCKEditor(selectorId) {
        let domElement = document.querySelector('#' + selectorId);
        if (domElement && !domElement.ckeditorInstance) {
            ClassicEditor.create(domElement, { toolbar: [ 'heading', '|', 'bold', 'italic', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo' ] })
                .then(editor => { myEditors[selectorId] = editor; domElement.ckeditorInstance = editor; })
                .catch(error => { console.error(error); });
        }
    }

    function openIntipPrModal(prItemId) {
        let modalEl = document.getElementById('modalIntipPr');
        let modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        if (prItemId) {
            setTimeout(() => {
                let target = document.getElementById('modal-pr-item-' + prItemId);
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    target.classList.add('border', 'border-primary', 'border-2');
                    setTimeout(() => target.classList.remove('border', 'border-primary', 'border-2'), 1800);
                }
            }, 250);
        }
    }

    function applyPrQuoteFromModal(prItemId, vendorId, price) {
        let card = $('.item-card[data-pr-item-id="' + prItemId + '"]').first();
        if (card.length) {
            let vendorSelect = card.find('.vendor-select');
            let priceInput = card.find('.price-input');

            if (vendorSelect.length && vendorId) {
                vendorSelect.val(vendorId).trigger('change');
            }
            if (priceInput.length) {
                priceInput.val(parseFloat(price) || 0);
                calculateRow(priceInput[0]);
            }
        }

        let modalEl = document.getElementById('modalIntipPr');
        let modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) modalInstance.hide();

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Vendor & harga dari PR berhasil diterapkan!',
            showConfirmButton: false,
            timer: 1800
        });
    }

    function updateCurrencySymbol() {
        let currencySelect = document.getElementById('currencySelect');
        if (!currencySelect) return;
        let currency = currencySelect.value;
        document.querySelectorAll('.currency-label').forEach(el => { el.innerText = currency; });
        document.querySelectorAll('.dynamic-currency-text').forEach(opt => { opt.innerText = currency; });
    }

    function applyRounding(amount, mode) {
        const cleanAmount = Math.round(amount * 10000) / 10000;
        const selectEl    = document.getElementById('rounding_mode');
        const upStep      = parseFloat(selectEl?.dataset.upStep) || 1;
        const downStep    = parseFloat(selectEl?.dataset.downStep) || 1;

        switch (mode) {
            case 'up':      return Math.ceil(cleanAmount / upStep) * upStep;
            case 'down':    return Math.floor(cleanAmount / downStep) * downStep;
            case 'nearest': return Math.round(cleanAmount / upStep) * upStep;
            case 'none':
            default:        return Math.round(cleanAmount * 100) / 100;
        }
    }

    function syncVendorDropdowns() {
        let selectedVendors = new Map();
        document.querySelectorAll('.item-row').forEach(row => {
            let checkbox = row.querySelector('.row-checkbox');
            if (checkbox && checkbox.checked) {
                let vendorSelect = row.querySelector('.vendor-select');
                if (vendorSelect) {
                    let vId = vendorSelect.value;
                    let vName = vendorSelect.options[vendorSelect.selectedIndex]?.text;
                    if (vId && vName && vId !== '') selectedVendors.set(vId, vName);
                }
            }
        });

        let optionsHtml = '<option value="ALL">- Semua Vendor Terpilih -</option>';
        selectedVendors.forEach((name, id) => { optionsHtml += `<option value="${id}">${name}</option>`; });

        document.querySelectorAll('.dynamic-vendor-select').forEach(dropdown => {
            let currentVal = dropdown.value;
            dropdown.innerHTML = optionsHtml;
            dropdown.value = dropdown.querySelector(`option[value="${currentVal}"]`) ? currentVal : "ALL";
        });

        updateTemplateSelect('chargeRowTemplate', optionsHtml);
        updateTemplateSelect('extraDiscRowTemplate', optionsHtml);
    }

    function updateTemplateSelect(templateId, optionsHtml) {
        let tmpl = document.getElementById(templateId);
        if (tmpl) {
            let tempDiv = document.createElement('div');
            tempDiv.innerHTML = tmpl.innerHTML;
            let sel = tempDiv.querySelector('.dynamic-vendor-select');
            if (sel) sel.innerHTML = optionsHtml;
            tmpl.innerHTML = tempDiv.innerHTML;
        }
    }

    $(document).on('change', '.vendor-select', function() {
        syncVendorDropdowns();
        calculateGrandTotal();
    });

    function updateShippingAddress(forceReset = false) {
        var select = document.getElementById('billToSelect');
        var textarea = document.getElementById('shippingAddressInput');
        var address = select.options[select.selectedIndex]?.getAttribute('data-address');
        if (address && (forceReset || textarea.value.trim() === '')) textarea.value = address;
    }

    function calculateDueDate() {
        let poDateVal = document.getElementById('poDateInput').value;
        let termSelect = document.getElementById('paymentTermSelect');
        let daysToAdd = parseInt(termSelect.options[termSelect.selectedIndex]?.getAttribute('data-days')) || 0;
        if (poDateVal && daysToAdd > 0) {
            let poDate = new Date(poDateVal);
            poDate.setDate(poDate.getDate() + daysToAdd);
            document.getElementById('dueDateInput').value = poDate.toISOString().split('T')[0];
        } else if (poDateVal) {
            document.getElementById('dueDateInput').value = poDateVal;
        }
    }

    function addChargeRow() {
        chargeIdx++;
        document.getElementById('chargesContainer').insertAdjacentHTML('beforeend', document.getElementById('chargeRowTemplate').innerHTML.replace(/INDEX/g, chargeIdx));
    }

    function addExtraDiscRow() {
        discIdx++;
        document.getElementById('extraDiscContainer').insertAdjacentHTML('beforeend', document.getElementById('extraDiscRowTemplate').innerHTML.replace(/INDEX/g, discIdx));
    }

    function addGlobalDiscRow() {
        gDiscIdx++;
        let vendorsHtml = document.querySelector('.dynamic-vendor-select').innerHTML;
        let currentCurrency = document.getElementById('currencySelect').value || '';
        document.getElementById('globalDiscContainer').insertAdjacentHTML('beforeend', `
            <div class="pb-2 mb-2 border-white global-disc-row border-bottom position-relative">
                <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                    <select name="global_discounts[${gDiscIdx}][vendor_id]" class="bg-white border-0 form-select text-dark small fw-bold dynamic-vendor-select" style="max-width: 120px;">${vendorsHtml}</select>
                    <select name="global_discounts[${gDiscIdx}][type]" class="px-1 text-center border-0 form-select bg-light fw-bold" style="flex: 0 0 75px;" onchange="calculateGrandTotal()">
                        <option value="PERCENT">%</option>
                        <option value="FIXED" class="dynamic-currency-text">${currentCurrency}</option>
                    </select>
                    <input type="number" name="global_discounts[${gDiscIdx}][value]" class="px-2 border-0 form-control text-end fw-bold text-danger global-disc-val" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                </div>
                <button type="button" class="top-0 p-0 btn btn-sm text-danger position-absolute end-0" onclick="this.closest('.global-disc-row').remove(); calculateGrandTotal();" style="margin-top:-10px; margin-right:-5px;"><i class="bi bi-x-circle-fill"></i></button>
            </div>
        `);
    }

    function addGlobalTaxRow() {
        gTaxIdx++;
        let vendorsHtml = document.querySelector('.dynamic-vendor-select').innerHTML;
        let currentCurrency = document.getElementById('currencySelect').value || '';
        let taxesOptions = `<option value="" data-rate="0">- Tanpa Pajak -</option><option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>@foreach($taxes as $tax)<option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}">{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>@endforeach`;
        document.getElementById('globalTaxContainer').insertAdjacentHTML('beforeend', `
            <div class="pb-2 mb-2 border-white global-tax-row border-bottom position-relative">
                <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                    <select name="global_taxes[${gTaxIdx}][vendor_id]" class="bg-white border-0 form-select text-dark small fw-bold dynamic-vendor-select" style="max-width: 120px;">${vendorsHtml}</select>
                    <select name="global_taxes[${gTaxIdx}][type]" class="px-1 text-center bg-white border-0 form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 75px;" onchange="toggleTaxUI(this); calculateGrandTotal()">
                        <option value="PERCENT">%</option>
                        <option value="FIXED" class="dynamic-currency-text">${currentCurrency}</option>
                    </select>
                    <select name="global_taxes[${gTaxIdx}][tax_id]" class="bg-white border-0 form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateGrandTotal()">${taxesOptions}</select>
                    <input type="number" name="global_taxes[${gTaxIdx}][value]" class="px-2 border-0 form-control text-end fw-bold text-primary tax-val-input global-tax-val d-none" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                </div>
                <button type="button" class="top-0 p-0 btn btn-sm text-danger position-absolute end-0" onclick="this.closest('.global-tax-row').remove(); calculateGrandTotal();" style="margin-top:-10px; margin-right:-5px;"><i class="bi bi-x-circle-fill"></i></button>
            </div>
        `);
        toggleTaxUI(document.getElementById('globalTaxContainer').lastElementChild.querySelector('.tax-type-select'), true);
    }

    function removeRow(btn) { btn.closest('tr').remove(); calculateGrandTotal(); }

    function updateRowUom(selectEl, index) {
        let selectedOption = selectEl.options[selectEl.selectedIndex];
        let newConvRate = parseFloat(selectedOption.getAttribute('data-conv')) || 1;
        let newUomName = selectedOption.getAttribute('data-name') || '';

        let uomNameInput = document.getElementById(`uom-name-${index}`);
        if (uomNameInput) uomNameInput.value = newUomName;

        let qtyInput = document.getElementById(`qty-input-${index}`);
        let sisaBaseQty = parseFloat(qtyInput.getAttribute('data-base-remaining')) || 0;
        let newMaxVal = sisaBaseQty / newConvRate;

        qtyInput.max = newMaxVal;
        qtyInput.value = parseFloat(newMaxVal.toFixed(2));
        selectEl.setAttribute('data-current-conv', newConvRate);

        let helpText = document.getElementById(`max-val-${index}`);
        if (helpText) helpText.innerText = newMaxVal.toFixed(2);

        calculateRow(qtyInput);
    }

    function splitItem(btn) {
        let originalCard = $(btn).closest('.item-card');
        let originalIdx = originalCard.attr('data-original-idx');
        originalCard.find('.select2-init').select2('destroy');

        let clonedCard = originalCard.clone();
        splitIdx++;
        clonedCard.attr('data-parent-idx', originalIdx);
        clonedCard.find('.ck-editor').remove();
        let clonedTextarea = clonedCard.find('.ckeditor-spec');
        clonedTextarea.show().css('display', '');

        clonedCard.find('input, select, textarea').each(function() {
            let name = $(this).attr('name');
            if (name) { $(this).attr('name', name.replace(/po_items\[\d+\]/, 'po_items[' + splitIdx + ']')); }
            if (!$(this).hasClass('ckeditor-spec')) { $(this).removeAttr('id'); }
        });

        let origListAttr = originalCard.find('.input-alias-override').attr('list');
        if (origListAttr) clonedCard.find('.input-alias-override').attr('list', origListAttr);

        let newSpecId = 'spec_' + splitIdx;
        clonedTextarea.attr('id', newSpecId);
        clonedCard.find('[id^="fileListContainer_"]').empty().attr('id', 'fileListContainer_' + splitIdx);
        clonedCard.find('[id^="hiddenFileInputs_"]').empty().attr('id', 'hiddenFileInputs_' + splitIdx);
        clonedCard.find('button[onclick^="triggerFilePicker"]').attr('onclick', 'triggerFilePicker(' + splitIdx + ')');

        clonedCard.find('.btn-pecah').replaceWith(`
            <button type="button" class="mt-2 btn btn-sm btn-outline-danger rounded-pill fw-bold" onclick="removeSplitItem(this, '${newSpecId}')">
                <i class="bi bi-trash-fill"></i> Hapus Pecahan
            </button>
        `);

        clonedCard.find('.qty-input').attr('id', `qty-input-${splitIdx}`);
        clonedCard.find('.uom-selector').attr('onchange', `updateRowUom(this, ${splitIdx})`);
        clonedCard.find('input[id^="uom-name-"]').attr('id', `uom-name-${splitIdx}`);

        let helpMaxText = clonedCard.find('[id^="max-help-"]');
        helpMaxText.attr('id', `max-help-${splitIdx}`);
        helpMaxText.find('strong').attr('id', `max-val-${splitIdx}`);

        let origQtyInput = originalCard.find('.qty-input');
        let origQty = parseFloat(origQtyInput.val());
        if (origQty > 0) {
            let half = parseFloat((origQty / 2).toFixed(2));
            let rest = parseFloat((origQty - half).toFixed(2));
            origQtyInput.val(rest);
            clonedCard.find('.qty-input').val(half);
        }

        originalCard.after(clonedCard);
        initSelect2();
        initCKEditor(newSpecId);
        calculateRow(origQtyInput[0]);
        calculateRow(clonedCard.find('.qty-input')[0]);
        syncVendorDropdowns();
        toggleTaxUI(clonedCard.find('.tax-type-select')[0], true);
    }

    function removeSplitItem(btn, editorId) {
        let cardToDelete = $(btn).closest('.item-card');
        let parentIdx = cardToDelete.attr('data-parent-idx');
        let parentCard = $('.item-card[data-original-idx="' + parentIdx + '"]').first();

        if (parentCard.length > 0) {
            let deletedQty = parseFloat(cardToDelete.find('.qty-input').val()) || 0;
            let deletedConv = parseFloat(cardToDelete.find('.uom-selector').attr('data-current-conv')) || 1;
            let parentQtyInput = parentCard.find('.qty-input');
            let parentConv = parseFloat(parentCard.find('.uom-selector').attr('data-current-conv')) || 1;
            parentQtyInput.val(parseFloat(((parseFloat(parentQtyInput.val()) || 0) + (deletedQty * deletedConv / parentConv)).toFixed(2)));
            calculateRow(parentQtyInput[0]);
        }

        if (myEditors[editorId]) { myEditors[editorId].destroy(); delete myEditors[editorId]; }
        cardToDelete.remove();
        calculateGrandTotal();
        syncVendorDropdowns();
    }

    function toggleRow(checkbox) {
        let row = checkbox.closest('.item-row');
        let inputs = row.querySelectorAll('input:not([type="checkbox"]), select, textarea');
        row.classList.toggle('opacity-50', !checkbox.checked);
        inputs.forEach(i => i.disabled = !checkbox.checked);
        calculateGrandTotal();
        syncVendorDropdowns();
    }

    function triggerFilePicker(index) {
        let fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.name = `po_items[${index}][attachments][]`;
        fileInput.multiple = true;
        fileInput.accept = '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx';
        fileInput.onchange = function() {
            if (this.files.length > 0) {
                let hiddenContainer = document.getElementById('hiddenFileInputs_' + index);
                let listContainer = document.getElementById('fileListContainer_' + index);
                let inputId = 'fileInput_' + Date.now() + Math.random().toString(36).substr(2, 5);
                this.id = inputId;
                hiddenContainer.appendChild(this);
                Array.from(this.files).forEach((file, fileIndex) => {
                    let pillId = 'pill_' + inputId + '_' + fileIndex;
                    listContainer.insertAdjacentHTML('beforeend', `
                        <div id="${pillId}" class="p-1 mt-1 bg-white border shadow-sm file-pill d-flex align-items-center justify-content-between rounded-3">
                            <div class="overflow-hidden d-flex align-items-center">
                                <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex justify-content-center align-items-center me-2" style="width: 25px; height: 25px; font-size: 0.7rem;"><i class="bi bi-file-earmark-text-fill"></i></div>
                                <div class="text-truncate"><div class="fw-bold text-dark text-truncate" style="max-width: 100px; font-size: 0.65rem;" title="${file.name}">${file.name}</div></div>
                            </div>
                            <button type="button" class="p-0 btn btn-link text-danger ms-1" onclick="removeSpecificFile('${inputId}', ${fileIndex}, '${pillId}')"><i class="bi bi-x-circle-fill"></i></button>
                        </div>
                    `);
                });
            }
        };
        fileInput.click();
    }

    function removeSpecificFile(inputId, fileIndexToRemove, pillId) {
        let inputEle = document.getElementById(inputId);
        if (inputEle) {
            let dt = new DataTransfer();
            for (let i = 0; i < inputEle.files.length; i++) {
                if (i !== fileIndexToRemove) dt.items.add(inputEle.files[i]);
            }
            inputEle.files = dt.files;
            if (inputEle.files.length === 0) inputEle.remove();
        }
        let pill = document.getElementById(pillId);
        if (pill) { pill.style.opacity = '0'; setTimeout(() => pill.remove(), 200); }
    }

    function calculateRow(el) {
        let row = el.closest('.item-row');
        if (row.querySelector('.row-checkbox') && !row.querySelector('.row-checkbox').checked) return;

        let qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        let price = parseFloat(row.querySelector('.price-input').value) || 0;
        let gross = qty * price;

        let discType = row.querySelector('.disc-type').value;
        let discVal = parseFloat(row.querySelector('.disc-val').value) || 0;
        let discAmt = (discType === 'PERCENT') ? (gross * discVal / 100) : discVal;
        row.querySelector('.disc-amt-hidden').value = discAmt;

        let dpp = gross - discAmt;
        let taxType = row.querySelector('.tax-type-select').value;
        let taxVal = parseFloat(row.querySelector('.tax-val-input').value) || 0;
        let taxAmt = (taxType === 'PERCENT') ? (dpp * taxVal / 100) : taxVal;
        row.querySelector('.tax-amt-hidden').value = taxAmt;

        let subtotal = dpp + taxAmt;
        row.querySelector('.subtotal-input').value = subtotal;
        row.querySelector('.subtotal-display').innerText = formatCurrency(subtotal);
        calculateGrandTotal();
    }

    function calculateGrandTotal() {
        let totalGross = 0, totalItemDisc = 0, totalTaxItem = 0;
        let vendorDpp = {}, vendorTaxItem = {};
        const roundingMode = document.getElementById('rounding_mode')?.value || 'none';

        document.querySelectorAll('.item-row').forEach(row => {
            if (row.querySelector('.row-checkbox').checked) {
                let vId = row.querySelector('.vendor-select').value || 'UNKNOWN';
                let gross = (parseFloat(row.querySelector('.qty-input').value) || 0) * (parseFloat(row.querySelector('.price-input').value) || 0);
                let discAmt = parseFloat(row.querySelector('.disc-amt-hidden').value) || 0;
                let taxAmt = parseFloat(row.querySelector('.tax-amt-hidden').value) || 0;

                totalGross += gross; totalItemDisc += discAmt; totalTaxItem += taxAmt;
                vendorDpp[vId] = (vendorDpp[vId] || 0) + (gross - discAmt);
                vendorTaxItem[vId] = (vendorTaxItem[vId] || 0) + taxAmt;
            }
        });

        let totalDpp = totalGross - totalItemDisc;
        let globalDiscAmt = 0, vendorGlobalDisc = {};
        document.querySelectorAll('.global-disc-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]').value;
            let type = row.querySelector('select[name$="[type]"]').value;
            let val = parseFloat(row.querySelector('.global-disc-val').value) || 0;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => {
                    let amt = (type === 'PERCENT') ? (vendorDpp[k] * val / 100) : val;
                    vendorGlobalDisc[k] = (vendorGlobalDisc[k] || 0) + amt; globalDiscAmt += amt;
                });
            } else {
                let amt = (type === 'PERCENT') ? ((vendorDpp[vId] || 0) * val / 100) : val;
                vendorGlobalDisc[vId] = (vendorGlobalDisc[vId] || 0) + amt; globalDiscAmt += amt;
            }
        });

        let globalTaxAmt = 0, vendorGlobalTax = {};
        document.querySelectorAll('.global-tax-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]').value;
            let type = row.querySelector('.tax-type-select').value;
            let val = parseFloat(row.querySelector('.global-tax-val').value) || 0;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => {
                    let amt = (type === 'PERCENT') ? ((vendorDpp[k] - (vendorGlobalDisc[k] || 0)) * val / 100) : val;
                    vendorGlobalTax[k] = (vendorGlobalTax[k] || 0) + amt; globalTaxAmt += amt;
                });
            } else {
                let amt = (type === 'PERCENT') ? (((vendorDpp[vId] || 0) - (vendorGlobalDisc[vId] || 0)) * val / 100) : val;
                vendorGlobalTax[vId] = (vendorGlobalTax[vId] || 0) + amt; globalTaxAmt += amt;
            }
        });

        let totalCharges = 0, vendorCharges = {};
        document.querySelectorAll('.charge-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]')?.value || 'ALL';
            let amt = parseFloat(row.querySelector('.charge-input')?.value) || 0;
            if (!amt) return;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => { vendorCharges[k] = (vendorCharges[k] || 0) + amt; totalCharges += amt; });
            } else { vendorCharges[vId] = (vendorCharges[vId] || 0) + amt; totalCharges += amt; }
        });

        let totalExtraDisc = 0, vendorExtraDisc = {};
        document.querySelectorAll('.extradisc-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]')?.value || 'ALL';
            let amt = parseFloat(row.querySelector('.extradisc-input')?.value) || 0;
            if (!amt) return;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => { vendorExtraDisc[k] = (vendorExtraDisc[k] || 0) + amt; totalExtraDisc += amt; });
            } else { vendorExtraDisc[vId] = (vendorExtraDisc[vId] || 0) + amt; totalExtraDisc += amt; }
        });

        let rawGrandTotal = 0, grandTotal = 0;
        Object.keys(vendorDpp).forEach(vId => {
            let vRaw = Math.round(Math.max(0, (vendorDpp[vId] - (vendorGlobalDisc[vId] || 0)) + (vendorTaxItem[vId] || 0) + (vendorGlobalTax[vId] || 0) + (vendorCharges[vId] || 0) - (vendorExtraDisc[vId] || 0)) * 100) / 100;
            rawGrandTotal += vRaw;
            grandTotal += (vRaw > 0 ? Math.max(0, applyRounding(vRaw, roundingMode)) : 0);
        });

        rawGrandTotal = Math.round(rawGrandTotal * 100) / 100;
        grandTotal = Math.round(grandTotal * 100) / 100;
        let totalRoundingDiff = Math.round((grandTotal - rawGrandTotal) * 100) / 100;

        document.getElementById('lblSubtotal').innerText = formatCurrency(totalGross);
        document.getElementById('lblTotalItemDisc').innerText = "-" + formatCurrency(totalItemDisc);
        document.getElementById('lblDpp').innerText = formatCurrency(totalDpp);
        document.getElementById('lblGlobalDisc').innerText = "-" + formatCurrency(globalDiscAmt);
        document.getElementById('lblTax').innerText = "+" + formatCurrency(totalTaxItem + globalTaxAmt);
        document.getElementById('lblCharges').innerText = "+" + formatCurrency(totalCharges);
        document.getElementById('lblExtraDisc').innerText = "-" + formatCurrency(totalExtraDisc);
        document.getElementById('lblRawTotal').innerText = formatCurrency(rawGrandTotal);
        document.getElementById('lblRoundingDiff').innerText = (totalRoundingDiff > 0 ? '+' : '') + formatCurrency(totalRoundingDiff);
        document.getElementById('lblGrandTotal').innerText = formatCurrency(grandTotal);
    }

    function formatCurrency(amount) {
        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(amount);
    }

    function toggleTaxUI(typeSelect, isInit = false) {
        let container = typeSelect.closest('.input-group-modern');
        if (!container) return;
        let masterSelect = container.querySelector('.tax-master-select');
        let valInput = container.querySelector('.tax-val-input');
        if (!masterSelect || !valInput) return;

        if (typeSelect.value === 'PERCENT') {
            masterSelect.classList.remove('d-none');
            if (masterSelect.value === 'MANUAL_PERCENT') {
                masterSelect.style.flex = '0 0 110px'; valInput.classList.remove('d-none');
                if (!isInit) valInput.value = 0;
            } else {
                masterSelect.style.flex = '1 1 auto'; valInput.classList.add('d-none');
                if (!isInit) valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate') || 0;
            }
        } else {
            masterSelect.classList.add('d-none'); valInput.classList.remove('d-none');
            if (!isInit) valInput.value = 0;
        }
    }

    function applyMasterTax(masterSelect) {
        let container = masterSelect.closest('.input-group-modern');
        let valInput = container.querySelector('.tax-val-input');
        if (masterSelect.value === 'MANUAL_PERCENT') {
            masterSelect.style.flex = '0 0 110px'; valInput.classList.remove('d-none'); valInput.value = 0; valInput.focus();
        } else {
            masterSelect.style.flex = '1 1 auto'; valInput.classList.add('d-none');
            valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate') || 0;
        }
    }

    $(document).ready(function() {
        initSelect2();
        document.querySelectorAll('.ckeditor-spec').forEach(ta => initCKEditor(ta.id));
        $('#checkAllItems').change(function() { $('.row-checkbox').prop('checked', this.checked).trigger('change'); });
        updateCurrencySymbol();
        document.querySelectorAll('.tax-type-select').forEach(el => toggleTaxUI(el, true));
        document.querySelectorAll('.item-row').forEach(row => calculateRow(row.querySelector('.qty-input')));
        calculateDueDate();
        syncVendorDropdowns();
    });

    document.getElementById('poForm').addEventListener('submit', function(e) {
        e.preventDefault();
        for (let editorId in myEditors) { if (myEditors[editorId]) myEditors[editorId].updateSourceElement(); }

        if (!this.checkValidity()) {
            let invalidElements = this.querySelectorAll(':invalid');
            if (invalidElements.length > 0) {
                invalidElements.forEach(el => {
                    el.classList.add('is-invalid');
                    el.addEventListener('input', function() { this.classList.remove('is-invalid'); }, {once: true});
                    el.addEventListener('change', function() { this.classList.remove('is-invalid'); }, {once: true});
                });
                Swal.fire({
                    title: 'Data Belum Lengkap!',
                    text: 'Ada kolom wajib yang belum diisi atau format angkanya salah.',
                    icon: 'error', confirmButtonColor: '#dc3545', confirmButtonText: 'Oke, Saya Perbaiki'
                }).then(() => { invalidElements[0].scrollIntoView({behavior: 'smooth', block: 'center'}); invalidElements[0].focus(); });
            }
            return;
        }

        $('input[type="file"]').each(function() { if ($(this).val() === '') $(this).prop('disabled', true); });

        let prItemTotals = {}, isValidSisa = true, errorMessage = '';
        document.querySelectorAll('.item-row').forEach(row => {
            let checkbox = row.querySelector('.row-checkbox');
            if (checkbox && checkbox.checked) {
                let prItemId = row.querySelector('input[name$="[pr_item_id]"]').value;
                let itemName = row.querySelector('.fw-bolder.text-dark').innerText;
                let qtyInput = row.querySelector('.qty-input');
                let convRate = parseFloat(row.querySelector('.uom-selector').getAttribute('data-current-conv')) || 1;
                let baseRemaining = parseFloat(qtyInput.getAttribute('data-base-remaining')) || 0;
                let baseQtyOrdered = (parseFloat(qtyInput.value) || 0) * convRate;

                if (!prItemTotals[prItemId]) prItemTotals[prItemId] = { total: 0, max: baseRemaining, name: itemName };
                prItemTotals[prItemId].total += baseQtyOrdered;
            }
        });

        for (const [prItemId, data] of Object.entries(prItemTotals)) {
            if (parseFloat(data.total.toFixed(4)) > parseFloat(data.max.toFixed(4))) {
                isValidSisa = false;
                errorMessage += `Barang <b>${data.name}</b> melebihi sisa jatah PR!<br><small>Total Input: ${data.total} | Sisa Jatah: ${data.max}</small><br><br>`;
            }
        }

        if (!isValidSisa) {
            $('input[type="file"]').prop('disabled', false);
            Swal.fire({ title: 'Kuantitas Melebihi PR!', html: errorMessage, icon: 'error', confirmButtonColor: '#dc3545' });
            return;
        }

        Swal.fire({
            title: 'Terbitkan Purchase Order?',
            text: "Sistem otomatis akan memecah PO jika Anda memilih vendor yang berbeda.",
            icon: 'question', showCancelButton: true, confirmButtonColor: '#0d6efd', cancelButtonColor: '#6c757d', confirmButtonText: 'Ya, Terbitkan PO!'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'Menerbitkan Dokumen PO...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                this.submit();
            } else { $('input[type="file"]').prop('disabled', false); }
        });
    });
</script>
@endpush
