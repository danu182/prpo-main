@extends('layouts.app')

@push('css')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

<style>
    .select2-container--bootstrap-5 .select2-selection { border-radius: 8px; min-height: 40px; font-size: 0.85rem; border-color: #dee2e6; }
    .select2-container--bootstrap-5.select2-container--focus .select2-selection { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15); }
    .form-input-custom { border: 1px solid #dee2e6; border-radius: 8px; font-size: 0.85rem; min-height: 40px; transition: all 0.2s; }
    .form-input-custom:focus { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15); background-color: #fff; }
    .input-group-modern { border-radius: 8px; overflow: hidden; border: 1px solid #dee2e6; display: flex; }
    .input-group-modern:focus-within { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.15); }
    .input-group-modern input, .input-group-modern select, .input-group-modern .input-group-text { border: none !important; background: transparent; }
    .input-group-modern .input-group-text { background-color: #f8f9fa; color: #6c757d; font-weight: 600; border-right: 1px solid #dee2e6 !important; }
    .summary-card { position: sticky; top: 20px; border-radius: 16px; border: 1px solid #e9ecef; }
    .is-invalid { border-color: #dc3545 !important; background-color: #fff8f8 !important; }
    .input-group-modern:has(.is-invalid) { border-color: #dc3545 !important; box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25) !important; }
    .ck-editor__editable_inline { min-height: 120px; font-size: 0.85rem; }
    .accordion-button:not(.collapsed) { background-color: #f8f9fa; color: #0d6efd; box-shadow: none; }
    input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
</style>
@endpush


@section('content')
@php
    // 1. Baca semua baris konfigurasi pembulatan dari tabel system_settings
    $rSettings = \Illuminate\Support\Facades\DB::table('system_settings')
        ->where('setting_key', 'like', '%rounding%')
        ->pluck('setting_value', 'setting_key');

    // 2. Periksa semua kemungkinan key dari RoundingService::getConfig() dan system_settings
    $serviceCfg = $roundingConfig ?? \App\Services\RoundingService::getConfig();
    $rawDefault = $serviceCfg['mode']
        ?? $serviceCfg['default_mode']
        ?? $serviceCfg['rounding_mode']
        ?? $serviceCfg['default']
        ?? ($rSettings['rounding_default_mode']
            ?? $rSettings['rounding_mode']
            ?? $rSettings['default_rounding_mode']
            ?? 'none');

    $defaultMode = strtolower(trim((string) $rawDefault));

    // Normalisasi nilai agar tetap terbaca baik tersimpan dalam bahasa Inggris maupun Indonesia
    $modeMap = [
        'nearest'  => 'nearest',
        'terdekat' => 'nearest',
        'round'    => 'nearest',
        'up'       => 'up',
        'ceil'     => 'up',
        'ke atas'  => 'up',
        'down'     => 'down',
        'floor'    => 'down',
        'ke bawah' => 'down',
        'none'     => 'none',
        'murni'    => 'none',
        ''         => 'none',
    ];
    $normalizedMode = $modeMap[$defaultMode] ?? 'none';

    $upStepVal   = (float) ($serviceCfg['up_step'] ?? $serviceCfg['step_up'] ?? $serviceCfg['step'] ?? $rSettings['rounding_up_step'] ?? $rSettings['rounding_step'] ?? 1);
    $downStepVal = (float) ($serviceCfg['down_step'] ?? $serviceCfg['step_down'] ?? $serviceCfg['step'] ?? $rSettings['rounding_down_step'] ?? $rSettings['rounding_step'] ?? 1);

    $rConfig = [
        'default_mode' => $normalizedMode,
        'up_step'      => max(0.01, $upStepVal),
        'down_step'    => max(0.01, $downStepVal),
    ];

    $activeRoundingMode = strtolower(trim((string) old('rounding_mode', $rConfig['default_mode'])));
    $upStepFormatted    = fmod($rConfig['up_step'], 1) == 0 ? number_format($rConfig['up_step'], 0, ',', '.') : number_format($rConfig['up_step'], 2, ',', '.');
    $downStepFormatted  = fmod($rConfig['down_step'], 1) == 0 ? number_format($rConfig['down_step'], 0, ',', '.') : number_format($rConfig['down_step'], 2, ',', '.');
@endphp


<form action="{{ route('po.store_from_pr', $pr->pr_number) }}" method="POST" id="poForm" enctype="multipart/form-data" novalidate>
    @csrf

    <div class="pb-3 mb-4 d-flex justify-content-between align-items-center border-bottom">
        <div>
            <h4 class="mb-1 fw-bolder text-dark"><i class="bi bi-cart-plus me-2 text-primary"></i> Terbitkan Purchase Order</h4>
            <div class="text-muted small">Konversi PR <strong class="text-primary">{{ $pr->pr_number }}</strong> menjadi dokumen PO resmi.</div>
        </div>
        <div class="gap-2 d-flex">
            <a href="{{ route('po.index') }}" class="px-4 border btn btn-light fw-bold rounded-pill"><i class="bi bi-x-lg me-1"></i> Batal</a>
            <button type="submit" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill"><i class="bi bi-send-check me-1"></i> Terbitkan PO</button>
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
        <div class="col-xl-8 col-lg-7">

            @if(isset($existingPos) && $existingPos->count() > 0)
            <div class="mb-4 border-0 border-4 shadow-sm card rounded-4 border-start border-info bg-info bg-opacity-10">
                <div class="p-4 card-body">
                    <h6 class="mb-3 fw-bold text-dark"><i class="bi bi-clock-history me-2 text-info"></i>Riwayat PO dari PR Ini</h6>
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
                                    <td class="py-2 text-end text-success fw-bold">{{ $epo->currency ?? 'IDR' }} {{ number_format($epo->grand_total, 2, ',', '.') }}</td>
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

            <div class="mb-4 border-0 border-4 shadow-sm card rounded-4 border-start border-primary">
                <div class="p-4 card-body">
                    <h6 class="mb-3 fw-bold text-dark"><i class="bi bi-info-circle-fill me-2 text-primary"></i>Informasi Pengiriman &amp; Pembayaran</h6>
                    <div class="row g-4">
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
                                    @php
                                        $isCurrSelected = old('currency')
                                            ? (strtoupper(old('currency')) === strtoupper($curr->code))
                                            : (strtoupper($curr->code) === strtoupper($defaultCurrency ?? 'IDR'));
                                    @endphp
                                    <option value="{{ $curr->code }}" {{ $isCurrSelected ? 'selected' : '' }}>{{ $curr->code }} - {{ $curr->name }}</option>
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
                                <button type="button" class="p-0 btn btn-sm btn-link text-decoration-none" onclick="updateShippingAddress(true)"><i class="bi bi-arrow-counterclockwise"></i> Reset ke Alamat PT</button>
                            </div>
                            <textarea name="shipping_address" id="shippingAddressInput" rows="2" class="form-control form-input-custom bg-light" required>{{ old('shipping_address', $defaultShippingAddress) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-5 mb-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bolder text-dark"><i class="bi bi-box-seam me-2 text-primary"></i>Daftar Barang Pesanan</h5>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="checkAllItems" checked style="cursor: pointer;">
                    <label class="form-check-label small fw-bold text-muted" for="checkAllItems">Pilih Semua</label>
                </div>
            </div>

            <div id="itemsContainer">
                @foreach($pr->items as $index => $item)
                    @php
                        // =========================================================================
                        // PURE NATIVE QUERY MYSQL UNTUK KEMASAN & SISA JATAH PR
                        // =========================================================================
                        $masterItem = $item->item;
                        $baseUomId = optional($masterItem)->uom_id;
                        $baseUomName = strtoupper(optional(optional($masterItem)->uom)->name ?? 'PCS');

                        $nativePrItem = \Illuminate\Support\Facades\DB::table('purchase_request_items')->where('id', $item->id)->first();

                        $prUomId = $nativePrItem->uom_id ?? null;
                        $rawPrUom = $nativePrItem->uom ?? $baseUomName;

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
                            $prUomId = $matchedAltById->id;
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

                            if ($masterItem && $stringToMatch !== $baseUomName && $stringToMatch !== 'PCS' && $stringToMatch !== 'UNIT') {
                                $matchedAltByName = \Illuminate\Support\Facades\DB::table('item_uoms')
                                    ->where('item_id', $masterItem->id)
                                    ->whereRaw('UPPER(uom_name) = ?', [$stringToMatch])
                                    ->first();

                                if ($matchedAltByName) {
                                    $prConvRate = (float) $matchedAltByName->conversion_qty;
                                    $cleanPrUom = strtoupper($matchedAltByName->uom_name);
                                    $prUomId = $matchedAltByName->id;
                                }
                            } else {
                                $prUomId = $baseUomId;
                                $cleanPrUom = $baseUomName;
                            }
                        }

                        $safePrUom = $prConvRate > 1 ? $cleanPrUom . ' (Isi: ' . $prConvRate . ' ' . $baseUomName . ')' : $cleanPrUom;

                        $targetBaseQty = (float)$nativePrItem->qty * $prConvRate;
                        $orderedBaseQty = (float)($nativePrItem->ordered_qty ?? 0) * $prConvRate;
                        $sisaBaseQty = max(0, $targetBaseQty - $orderedBaseQty);

                        $remainingNominal = $prConvRate > 0 ? ($sisaBaseQty / $prConvRate) : 0;
                        $remainingNominal = round($remainingNominal, 4);

                        $itemStatus = strtoupper(trim($nativePrItem->status ?? ''));
                        if ($sisaBaseQty <= 0 || !in_array($itemStatus, ['APPROVED', 'PARTIAL', 'PARTIAL_PO'])) { continue; }

                        $suggestedVendorId = $item->suggested_vendor_id;
                        $quote = $suggestedVendorId ? optional($item->vendorQuotes)->where('vendor_id', $suggestedVendorId)->first() : optional($item->vendorQuotes)->first();
                        $price = $quote ? ($quote->quoted_price ?? $quote->price ?? 0) : 0;

                        $existingAliases = optional($masterItem)->aliases ?? collect();
                    @endphp

                    <div class="mb-4 border-0 shadow-sm card item-card item-row" data-original-idx="{{ $index }}">
                        <div class="px-4 py-3 card-header bg-light border-bottom d-flex justify-content-between align-items-center" style="border-radius: 12px 12px 0 0;">
                            <div class="gap-3 d-flex align-items-center w-75">
                                <input type="checkbox" name="po_items[{{ $index }}][is_selected]" class="m-0 form-check-input row-checkbox" checked onchange="toggleRow(this)" style="transform: scale(1.4); cursor: pointer;">
                                <div>
                                    <div class="fw-bolder text-dark fs-6">{{ optional($masterItem)->name ?? 'Item Terhapus' }}</div>
                                    <span class="mt-1 border badge bg-secondary-subtle text-secondary border-secondary-subtle">{{ optional($masterItem)->code }}</span>
                                    <input type="hidden" name="po_items[{{ $index }}][item_id]" value="{{ $item->item_id }}">
                                    <input type="hidden" name="po_items[{{ $index }}][pr_item_id]" value="{{ $item->id }}">
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="mb-1 small text-muted fw-bold text-uppercase">Netto Item</div>
                                <h5 class="mb-0 fw-bolder text-primary"><span class="currency-label fs-6 text-muted me-1">IDR</span><span class="subtotal-display">0</span></h5>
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
                                    <div class="gap-2 mt-3 d-flex">
                                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill fw-bold btn-pecah" onclick="splitItem(this)"><i class="bi bi-diagram-2-fill"></i> Pecah Vendor</button>
                                    </div>

                                    {{-- INPUT NAMA TOKO SPESIFIK --}}
                                    <div class="mt-3 form-group">
                                        <label class="form-label small fw-bold text-dark">Nama Toko Spesifik (Opsional)</label>
                                        <input type="text" name="vendor_sub_name" class="form-control form-input-custom" value="{{ old('vendor_sub_name') }}" placeholder="Contoh: Vortexindo.Computer (Jika beli di Tokopedia)">
                                        <small class="text-muted">Gunakan ini jika Anda memilih vendor berupa Marketplace.</small>
                                    </div>
                                </div>

                                <div class="col-md-7">
                                    <div class="row">
                                        <div class="col-md-7">
                                            <div class="mb-3">
                                                <label class="form-label small fw-bold text-dark">
                                                    Nama Alternatif / Nama Barang di PO (Bisa disesuaikan)
                                                    <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle ms-1" style="font-size: 0.68rem;">Auto-Simpan Kamus Varian</span>
                                                </label>
                                                <input type="text"
                                                       name="po_items[{{ $index }}][item_name_override]"
                                                       list="pr_alias_list_{{ $index }}"
                                                       class="form-control form-input-custom fw-bold text-primary input-alias-override"
                                                       value="{{ $item->item_name ?? optional($masterItem)->name }}"
                                                       placeholder="Pilih dari saran varian atau ketik nama alternatif...">
                                                <datalist id="pr_alias_list_{{ $index }}">
                                                    @foreach($existingAliases as $al)
                                                        <option value="{{ $al->alias_name }}"></option>
                                                    @endforeach
                                                </datalist>
                                                @if($existingAliases->count() > 0)
                                                    <div class="form-text text-muted" style="font-size: 0.72rem;">
                                                        <i class="bi bi-lightbulb-fill text-warning me-1"></i>Tersedia <strong>{{ $existingAliases->count() }} saran nama alternatif</strong> tersimpan. Klik kolom di atas untuk memilih atau ketik nama baru.
                                                    </div>
                                                @endif
                                            </div>
                                            <label class="form-label small fw-bold text-dark">Spesifikasi Detail (Bisa diedit)</label>
                                            <textarea name="po_items[{{ $index }}][notes]" id="spec_{{ $index }}" class="form-control form-input-custom ckeditor-spec" placeholder="Ketik spesifikasi detail di sini...">{!! $item->specification ?? $item->notes !!}</textarea>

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
                                                <button type="button" class="py-2 mb-3 bg-white btn btn-sm btn-outline-primary w-100 fw-bold" style="border-style: dashed; border-width: 2px;" onclick="triggerFilePicker('{{ $index }}')">
                                                    <i class="bi bi-plus-lg me-1"></i> Tambah File
                                                </button>

                                                @if($item->vendorQuotes && $item->vendorQuotes->count() > 0)
                                                <div class="pt-2 border-top">
                                                    <button class="bg-white shadow-sm btn btn-outline-secondary btn-sm w-100 rounded-3 fw-bold d-flex justify-content-between align-items-center vendor-pr-header" type="button" data-bs-toggle="collapse" data-bs-target="#vendorData{{ $index }}" aria-expanded="false">
                                                        <span class="text-primary"><i class="bi bi-search me-1"></i> Intip Penawaran PR</span>
                                                        <span class="shadow-sm badge bg-primary rounded-pill">{{ $item->vendorQuotes->count() }} Vendor</span>
                                                    </button>
                                                    <div class="mt-2 collapse vendor-pr-body" id="vendorData{{ $index }}">
                                                        <div class="gap-2 d-flex flex-column">
                                                            @foreach($item->vendorQuotes as $vq)
                                                                @php
                                                                    $vqCurr = 'IDR';
                                                                    if($vq->currency_id) {
                                                                        $currObj = \App\Models\Currency::find($vq->currency_id);
                                                                        if($currObj) $vqCurr = $currObj->code;
                                                                    }
                                                                @endphp
                                                                <div class="p-2 bg-white border border-opacity-50 shadow-sm border-info rounded-3">
                                                                    <div class="pb-2 mb-1 border-bottom border-info-subtle">
                                                                        <div class="mb-1 fw-bold text-dark" style="font-size: 0.8rem; word-break: break-word; line-height: 1.2;">
                                                                            <i class="bi bi-shop text-muted me-1"></i>{{ optional($vq->vendor)->name }}
                                                                        </div>
                                                                        <div class="text-success fw-bolder" style="font-size: 0.8rem;">
                                                                            <i class="opacity-75 bi bi-tag-fill me-1"></i>{{ $vqCurr }} {{ number_format($vq->quoted_price ?? $vq->price ?? 0, 0, ',', '.') }}
                                                                        </div>
                                                                    </div>
                                                                    <div style="font-size: 0.75rem; line-height: 1.4;" class="pt-1">
                                                                        @if($vq->reference_link)
                                                                            <a href="{{ $vq->reference_link }}" target="_blank" onclick="event.stopPropagation();" class="mb-1 text-decoration-none fw-bold me-2 d-inline-block"><i class="bi bi-link-45deg"></i> Link Toko/Bukti</a>
                                                                        @endif
                                                                        <span class="mb-1 text-muted fst-italic d-block">{{ $vq->notes ?? 'Tidak ada catatan.' }}</span>
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Kuantitas &amp; Satuan <span class="text-danger">*</span></label>
                                    <div class="mb-1 shadow-sm input-group-modern">
                                        <input type="number" name="po_items[{{ $index }}][qty]" id="qty-input-{{ $index }}" class="text-center form-control fw-bolder qty-input text-primary" value="{{ $remainingNominal }}" max="{{ $remainingNominal }}" min="0.01" step="0.01" data-base-remaining="{{ $sisaBaseQty }}" oninput="calculateRow(this)" required>
                                    </div>

                                    <select name="po_items[{{ $index }}][uom_id]" class="shadow-sm form-select border-primary text-primary fw-bold uom-selector" data-current-conv="{{ $prConvRate }}" onchange="updateRowUom(this, {{ $index }})">
                                        <option value="{{ $prUomId }}" data-name="{{ $safePrUom }}" data-conv="{{ $prConvRate }}" selected>
                                            {{ $cleanPrUom }} @if($prConvRate > 1) (Isi: {{(float)$prConvRate}} {{ $baseUomName }}) @endif [PR]
                                        </option>

                                        @if($prConvRate != 1)
                                            <option value="{{ $baseUomId }} " data-name="{{ $baseUomName }}" data-conv="1">{{ $baseUomName }} (Ecer)</option>
                                        @endif

                                        @if(optional($masterItem)->itemUoms)
                                            @foreach($masterItem->itemUoms as $altUom)
                                                @php
                                                    $altVal = $altUom->uom_id ?? $altUom->id;
                                                    $altConv = (float)$altUom->conversion_qty;
                                                    $safeAltVal = $altVal . str_repeat(' ', $loop->iteration + 1);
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
                                    <div class="mt-1 text-muted" style="font-size: 0.7rem;" id="max-help-{{ $index }}">Sisa Jatah PR: <strong class="text-danger" id="max-val-{{ $index }}">{{ $remainingNominal }}</strong></div>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Harga Satuan <span class="text-danger">*</span></label>
                                    <div class="shadow-sm input-group-modern">
                                        <span class="input-group-text currency-label">IDR</span>
                                        <input type="number" name="po_items[{{ $index }}][unit_price]" class="form-control text-end fw-bold price-input" value="{{ $price }}" min="0" step="any" oninput="calculateRow(this)" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Diskon per Item</label>
                                    <div class="shadow-sm input-group-modern">
                                        <select name="po_items[{{ $index }}][discount_type]" class="text-center form-select fw-bold text-secondary disc-type" style="flex: 0 0 85px;" onchange="calculateRow(this)"><option value="PERCENT">%</option><option value="FIXED">IDR</option></select>
                                        <input type="number" name="po_items[{{ $index }}][discount_value]" class="form-control text-end fw-bold text-danger disc-val" value="0" min="0" step="any" oninput="calculateRow(this)">
                                    </div>
                                    <input type="hidden" name="po_items[{{ $index }}][discount_amount]" class="disc-amt-hidden" value="0">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Pajak (VAT/PPN)</label>
                                    <div class="shadow-sm input-group-modern">
                                        <select name="po_items[{{ $index }}][tax_type]" class="text-center form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleTaxUI(this); calculateRow(this)"><option value="PERCENT">%</option><option value="FIXED">IDR</option></select>
                                        <select name="po_items[{{ $index }}][tax_id]" class="form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateRow(this)">
                                            <option value="" data-rate="0">- Tanpa Pajak -</option><option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                                            @foreach($taxes as $tax)<option value="{{ $tax->id }}" data-rate="{{ (float)$tax->percent }}">{{ $tax->name }}</option>@endforeach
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

            <div class="mt-2 mb-4 row g-4">
                <div class="col-md-6">
                    <div class="border-0 shadow-sm card rounded-4 h-100">
                        <div class="py-3 bg-white card-header d-flex justify-content-between align-items-center border-bottom">
                            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-truck text-success me-2"></i>Biaya Tambahan (+)</h6>
                            <button type="button" class="border btn btn-sm btn-light text-primary rounded-pill fw-bold" onclick="addChargeRow()"><i class="bi bi-plus-lg"></i> Baris</button>
                        </div>
                        <div class="p-3 card-body bg-light rounded-bottom-4">
                            <table class="table mb-0 table-borderless table-sm">
                                <tbody id="chargesContainer"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border-0 shadow-sm card rounded-4 h-100">
                        <div class="py-3 bg-white card-header d-flex justify-content-between align-items-center border-bottom">
                            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-ticket-perforated text-danger me-2"></i>Potongan Voucher (-)</h6>
                            <button type="button" class="border btn btn-sm btn-light text-danger rounded-pill fw-bold" onclick="addExtraDiscRow()"><i class="bi bi-plus-lg"></i> Baris</button>
                        </div>
                        <div class="p-3 card-body bg-light rounded-bottom-4">
                            <table class="table mb-0 table-borderless table-sm">
                                <tbody id="extraDiscContainer"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-file-text me-2 text-primary"></i>Catatan Internal / Pesan Utama PO</label>
                            <textarea name="notes" class="form-control form-input-custom bg-light" rows="3">{{ old('notes', $pr->description ?? '') }}</textarea>
                        </div>
                        <div class="col-md-6 border-start ps-md-4">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-cloud-upload me-1 text-primary"></i>Upload Dokumen Header PO</label>
                            <div class="mt-1 mb-2 form-text text-muted" style="font-size: 0.75rem;">Opsional: Lampirkan dokumen global seperti Kontrak Kerja, dll.</div>
                            <input type="file" name="header_attachments[]" class="form-control form-control-sm border-secondary-subtle" multiple accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.doc,.docx">
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-4 border-0 border-4 shadow-sm card rounded-4 border-start border-warning">
                <div class="py-3 bg-white card-header border-bottom d-flex align-items-center">
                    <div class="p-2 bg-warning bg-opacity-10 text-warning rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                        <i class="bi bi-diagram-3-fill"></i>
                    </div>
                    <h6 class="mb-0 fw-bold">Jalur Persetujuan Khusus (Opsional)</h6>
                </div>
                <div class="p-4 card-body bg-light rounded-bottom-4">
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

        <div class="col-xl-4 col-lg-5">
            <div class="overflow-hidden bg-white shadow-lg card summary-card">
                <div class="p-4 text-center text-white bg-primary">
                    <div class="mb-2 small fw-bolder text-white-50 text-uppercase" style="letter-spacing: 1.5px;">Estimasi Total PO</div>
                    <div class="d-flex justify-content-center align-items-center">
                        <span class="opacity-75 currency-label fs-5 me-2 fw-bold">IDR</span>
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
                                        <option value="FIXED" class="dynamic-currency-text">IDR</option>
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
                                        <option value="FIXED" class="dynamic-currency-text">IDR</option>
                                    </select>
                                    <select name="global_taxes[0][tax_id]" class="bg-white border-0 form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateGrandTotal()">
                                        <option value="" data-rate="0">- Tanpa Pajak -</option>
                                        <option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                                        @foreach($taxes as $tax)
                                            <option value="{{ $tax->id }}" data-rate="{{ (float)$tax->percent }}">{{ $tax->name }} ({{ (float)$tax->percent }}%)</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="global_taxes[0][value]" class="px-2 border-0 form-control text-end fw-bold text-primary tax-val-input global-tax-val d-none" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                                </div>
                            </div>
                        </div>
                        <button type="button" class="p-0 btn btn-sm btn-link text-decoration-none small" onclick="addGlobalTaxRow()"><i class="bi bi-plus-circle"></i> Tambah Pajak Vendor Lain</button>
                    </div>

                    {{-- Mode Pembulatan Dinamis dari System Settings --}}
                    <div class="p-3 mb-4 border bg-light rounded-3 border-secondary-subtle">
                        <label for="rounding_mode" class="mb-2 form-label small fw-bold text-dark">
                            <i class="bi bi-calculator me-1 text-primary"></i> Mode Pembulatan (Item #1 / Vendor)
                        </label>
                        <select name="rounding_mode"
                                id="rounding_mode"
                                class="bg-white shadow-sm form-select form-select-sm fw-semibold"
                                data-up-step="{{ $rConfig['up_step'] }}"
                                data-down-step="{{ $rConfig['down_step'] }}"
                                onchange="calculateGrandTotal()">
                            <option value="none" {{ $activeRoundingMode === 'none' ? 'selected' : '' }}>
                                Tanpa Pembulatan (Murni)
                            </option>
                            <option value="up" {{ $activeRoundingMode === 'up' ? 'selected' : '' }}>
                                Pembulatan Ke Atas (Kelipatan {{ $upStepFormatted }})
                            </option>
                            <option value="down" {{ $activeRoundingMode === 'down' ? 'selected' : '' }}>
                                Pembulatan Ke Bawah (Kelipatan {{ $downStepFormatted }})
                            </option>
                            <option value="nearest" {{ $activeRoundingMode === 'nearest' ? 'selected' : '' }}>
                                Pembulatan Terdekat (Kelipatan {{ $upStepFormatted }})
                            </option>
                        </select>
                    </div>

                    <h6 class="pb-2 mb-3 fw-bold text-dark border-bottom">Rincian Kalkulasi</h6>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Bruto (Item)</span><span class="fw-bold text-dark" id="lblSubtotal">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger"><span>Total Diskon Item (-)</span><span class="fw-bold" id="lblTotalItemDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-primary fw-bolder"><span>DPP (Dasar Pajak)</span><span id="lblDpp">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger fw-bolder"><span>Diskon Global (-)</span><span id="lblGlobalDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Pajak PPN (+)</span><span class="fw-bold text-dark" id="lblTax">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-success"><span>Biaya Tambahan (+)</span><span class="fw-bold" id="lblCharges">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger"><span>Potongan Voucher (-)</span><span class="fw-bold" id="lblExtraDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Sebelum Pembulatan</span><span class="fw-semibold" id="lblRawTotal">0</span></div>
                    <div class="pb-3 mb-4 d-flex justify-content-between small text-primary border-bottom"><span>Selisih Pembulatan (Item #1)</span><span class="fw-bold" id="lblRoundingDiff">0</span></div>

                    <h6 class="pt-2 pb-2 mb-3 fw-bold text-dark border-bottom">Jadwal &amp; Pembayaran</h6>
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

    function updateCurrencySymbol() {
        let currencySelect = document.getElementById('currencySelect');
        if (!currencySelect) return;
        let currency = currencySelect.value;
        document.querySelectorAll('.currency-label').forEach(el => { el.innerText = currency; });
        document.querySelectorAll('.dynamic-currency-text').forEach(opt => { opt.innerText = currency; });
    }

    // Fungsi Pembulatan Dinamis (sinkron dengan RoundingService)
    function applyRounding(amount, mode) {
        const cleanAmount = Math.round(amount * 10000) / 10000;
        const selectEl    = document.getElementById('rounding_mode');
        const upStep      = parseFloat(selectEl?.dataset.upStep) || 1;
        const downStep    = parseFloat(selectEl?.dataset.downStep) || 1;

        switch (mode) {
            case 'up':
                return Math.ceil(cleanAmount / upStep) * upStep;
            case 'down':
                return Math.floor(cleanAmount / downStep) * downStep;
            case 'nearest':
                return Math.round(cleanAmount / upStep) * upStep;
            case 'none':
            default:
                return Math.round(cleanAmount * 100) / 100;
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
            if (dropdown.querySelector(`option[value="${currentVal}"]`)) dropdown.value = currentVal;
            else dropdown.value = "ALL";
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
        let template = document.getElementById('chargeRowTemplate').innerHTML.replace(/INDEX/g, chargeIdx);
        document.getElementById('chargesContainer').insertAdjacentHTML('beforeend', template);
    }

    function addExtraDiscRow() {
        discIdx++;
        let template = document.getElementById('extraDiscRowTemplate').innerHTML.replace(/INDEX/g, discIdx);
        document.getElementById('extraDiscContainer').insertAdjacentHTML('beforeend', template);
    }

    function addGlobalDiscRow() {
        gDiscIdx++;
        let vendorsHtml = document.querySelector('.dynamic-vendor-select').innerHTML;
        let currentCurrency = document.getElementById('currencySelect').value || 'IDR';
        let template = `
            <div class="pb-2 mb-2 border-white global-disc-row border-bottom position-relative">
                <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                    <select name="global_discounts[${gDiscIdx}][vendor_id]" class="bg-white border-0 form-select text-dark small fw-bold dynamic-vendor-select" style="max-width: 120px;">
                        ${vendorsHtml}
                    </select>
                    <select name="global_discounts[${gDiscIdx}][type]" class="px-1 text-center border-0 form-select bg-light fw-bold" style="flex: 0 0 75px;" onchange="calculateGrandTotal()">
                        <option value="PERCENT">%</option>
                        <option value="FIXED" class="dynamic-currency-text">${currentCurrency}</option>
                    </select>
                    <input type="number" name="global_discounts[${gDiscIdx}][value]" class="px-2 border-0 form-control text-end fw-bold text-danger global-disc-val" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                </div>
                <button type="button" class="top-0 p-0 btn btn-sm text-danger position-absolute end-0" onclick="this.closest('.global-disc-row').remove(); calculateGrandTotal();" style="margin-top:-10px; margin-right:-5px;"><i class="bi bi-x-circle-fill"></i></button>
            </div>
        `;
        document.getElementById('globalDiscContainer').insertAdjacentHTML('beforeend', template);
    }

    function addGlobalTaxRow() {
        gTaxIdx++;
        let vendorsHtml = document.querySelector('.dynamic-vendor-select').innerHTML;
        let currentCurrency = document.getElementById('currencySelect').value || 'IDR';
        let taxesOptions = `<option value="" data-rate="0">- Tanpa Pajak -</option><option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>@foreach($taxes as $tax)<option value="{{ $tax->id }}" data-rate="{{ (float)$tax->percent }}">{{ $tax->name }} ({{ (float)$tax->percent }}%)</option>@endforeach`;

        let template = `
            <div class="pb-2 mb-2 border-white global-tax-row border-bottom position-relative">
                <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                    <select name="global_taxes[${gTaxIdx}][vendor_id]" class="bg-white border-0 form-select text-dark small fw-bold dynamic-vendor-select" style="max-width: 120px;">
                        ${vendorsHtml}
                    </select>
                    <select name="global_taxes[${gTaxIdx}][type]" class="px-1 text-center bg-white border-0 form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 75px;" onchange="toggleTaxUI(this); calculateGrandTotal()">
                        <option value="PERCENT">%</option>
                        <option value="FIXED" class="dynamic-currency-text">${currentCurrency}</option>
                    </select>
                    <select name="global_taxes[${gTaxIdx}][tax_id]" class="bg-white border-0 form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateGrandTotal()">
                        ${taxesOptions}
                    </select>
                    <input type="number" name="global_taxes[${gTaxIdx}][value]" class="px-2 border-0 form-control text-end fw-bold text-primary tax-val-input global-tax-val d-none" value="0" min="0" step="any" oninput="calculateGrandTotal()">
                </div>
                <button type="button" class="top-0 p-0 btn btn-sm text-danger position-absolute end-0" onclick="this.closest('.global-tax-row').remove(); calculateGrandTotal();" style="margin-top:-10px; margin-right:-5px;"><i class="bi bi-x-circle-fill"></i></button>
            </div>
        `;
        document.getElementById('globalTaxContainer').insertAdjacentHTML('beforeend', template);
        let newRow = document.getElementById('globalTaxContainer').lastElementChild;
        toggleTaxUI(newRow.querySelector('.tax-type-select'), true);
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
        if (origListAttr) {
            clonedCard.find('.input-alias-override').attr('list', origListAttr);
        }

        let newSpecId = 'spec_' + splitIdx;
        clonedTextarea.attr('id', newSpecId);

        clonedCard.find('[id^="fileListContainer_"]').empty().attr('id', 'fileListContainer_' + splitIdx);
        clonedCard.find('[id^="hiddenFileInputs_"]').empty().attr('id', 'hiddenFileInputs_' + splitIdx);
        clonedCard.find('button[onclick^="triggerFilePicker"]').attr('onclick', 'triggerFilePicker(' + splitIdx + ')');

        let accHeader = clonedCard.find('.vendor-pr-header');
        let accBody = clonedCard.find('.vendor-pr-body');
        if (accHeader.length > 0) {
            let newTarget = 'vendorDataSplit' + splitIdx;
            accHeader.attr('data-bs-target', '#' + newTarget);
            accBody.attr('id', newTarget);
        }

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
            let deletedQtyInput = cardToDelete.find('.qty-input');
            let deletedQty = parseFloat(deletedQtyInput.val()) || 0;
            let deletedConv = parseFloat(cardToDelete.find('.uom-selector').attr('data-current-conv')) || 1;
            let returningBaseQty = deletedQty * deletedConv;

            let parentQtyInput = parentCard.find('.qty-input');
            let parentConv = parseFloat(parentCard.find('.uom-selector').attr('data-current-conv')) || 1;
            let qtyToAddBack = returningBaseQty / parentConv;
            let currentParentQty = parseFloat(parentQtyInput.val()) || 0;

            parentQtyInput.val(parseFloat((currentParentQty + qtyToAddBack).toFixed(2)));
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
        if (checkbox.checked) {
            row.classList.remove('opacity-50');
            inputs.forEach(i => i.disabled = false);
        } else {
            row.classList.add('opacity-50');
            inputs.forEach(i => i.disabled = true);
        }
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
                    let pillHTML = `
                        <div id="${pillId}" class="p-1 mt-1 bg-white border shadow-sm file-pill d-flex align-items-center justify-content-between rounded-3">
                            <div class="overflow-hidden d-flex align-items-center">
                                <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex justify-content-center align-items-center me-2" style="width: 25px; height: 25px; font-size: 0.7rem;"><i class="bi bi-file-earmark-text-fill"></i></div>
                                <div class="text-truncate"><div class="fw-bold text-dark text-truncate" style="max-width: 100px; font-size: 0.65rem;" title="${file.name}">${file.name}</div></div>
                            </div>
                            <button type="button" class="p-0 btn btn-link text-danger ms-1" onclick="removeSpecificFile('${inputId}', ${fileIndex}, '${pillId}')" title="Hapus File"><i class="bi bi-x-circle-fill"></i></button>
                        </div>
                    `;
                    listContainer.insertAdjacentHTML('beforeend', pillHTML);
                });
            }
        };
        fileInput.click();
    }

    function removeSpecificFile(inputId, fileIndexToRemove, pillId) {
        let inputEle = document.getElementById(inputId);
        if (inputEle) {
            let dt = new DataTransfer();
            let files = inputEle.files;
            for (let i = 0; i < files.length; i++) {
                if (i !== fileIndexToRemove) dt.items.add(files[i]);
            }
            inputEle.files = dt.files;
            if (inputEle.files.length === 0) inputEle.remove();
        }
        let pill = document.getElementById(pillId);
        pill.style.opacity = '0';
        setTimeout(() => pill.remove(), 200);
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
        let totalGross = 0;
        let totalItemDisc = 0;
        let totalTaxItem = 0;
        let vendorDpp = {};
        let vendorTaxItem = {};
        const roundingMode = document.getElementById('rounding_mode')?.value || 'none';

        document.querySelectorAll('.item-row').forEach(row => {
            if (row.querySelector('.row-checkbox').checked) {
                let vId = row.querySelector('.vendor-select').value || 'UNKNOWN';
                let qty = parseFloat(row.querySelector('.qty-input').value) || 0;
                let price = parseFloat(row.querySelector('.price-input').value) || 0;
                let gross = qty * price;

                let discAmt = parseFloat(row.querySelector('.disc-amt-hidden').value) || 0;
                let taxAmt = parseFloat(row.querySelector('.tax-amt-hidden').value) || 0;
                let dppRow = gross - discAmt;

                totalGross += gross;
                totalItemDisc += discAmt;
                totalTaxItem += taxAmt;

                if (!vendorDpp[vId]) {
                    vendorDpp[vId] = 0;
                    vendorTaxItem[vId] = 0;
                }
                vendorDpp[vId] += dppRow;
                vendorTaxItem[vId] += taxAmt;
            }
        });

        let totalDpp = totalGross - totalItemDisc;

        let globalDiscAmt = 0;
        let vendorGlobalDisc = {};
        document.querySelectorAll('.global-disc-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]').value;
            let type = row.querySelector('select[name$="[type]"]').value;
            let val = parseFloat(row.querySelector('.global-disc-val').value) || 0;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => {
                    let amt = (type === 'PERCENT') ? (vendorDpp[k] * val / 100) : val;
                    vendorGlobalDisc[k] = (vendorGlobalDisc[k] || 0) + amt;
                    globalDiscAmt += amt;
                });
            } else {
                let targetDpp = vendorDpp[vId] || 0;
                let amt = (type === 'PERCENT') ? (targetDpp * val / 100) : val;
                vendorGlobalDisc[vId] = (vendorGlobalDisc[vId] || 0) + amt;
                globalDiscAmt += amt;
            }
        });

        let dppAfterGlobalDisc = totalDpp - globalDiscAmt;

        let globalTaxAmt = 0;
        let vendorGlobalTax = {};
        document.querySelectorAll('.global-tax-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]').value;
            let type = row.querySelector('.tax-type-select').value;
            let val = parseFloat(row.querySelector('.global-tax-val').value) || 0;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => {
                    let dppAfter = vendorDpp[k] - (vendorGlobalDisc[k] || 0);
                    let amt = (type === 'PERCENT') ? (dppAfter * val / 100) : val;
                    vendorGlobalTax[k] = (vendorGlobalTax[k] || 0) + amt;
                    globalTaxAmt += amt;
                });
            } else {
                let dppAfter = (vendorDpp[vId] || 0) - (vendorGlobalDisc[vId] || 0);
                let amt = (type === 'PERCENT') ? (dppAfter * val / 100) : val;
                vendorGlobalTax[vId] = (vendorGlobalTax[vId] || 0) + amt;
                globalTaxAmt += amt;
            }
        });

        let totalCharges = 0;
        let vendorCharges = {};
        document.querySelectorAll('.charge-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]')?.value || 'ALL';
            let amt = parseFloat(row.querySelector('.charge-input')?.value) || 0;
            if (!amt) return;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => {
                    vendorCharges[k] = (vendorCharges[k] || 0) + amt;
                    totalCharges += amt;
                });
            } else {
                vendorCharges[vId] = (vendorCharges[vId] || 0) + amt;
                totalCharges += amt;
            }
        });

        let totalExtraDisc = 0;
        let vendorExtraDisc = {};
        document.querySelectorAll('.extradisc-row').forEach(row => {
            let vId = row.querySelector('select[name$="[vendor_id]"]')?.value || 'ALL';
            let amt = parseFloat(row.querySelector('.extradisc-input')?.value) || 0;
            if (!amt) return;
            if (vId === 'ALL') {
                Object.keys(vendorDpp).forEach(k => {
                    vendorExtraDisc[k] = (vendorExtraDisc[k] || 0) + amt;
                    totalExtraDisc += amt;
                });
            } else {
                vendorExtraDisc[vId] = (vendorExtraDisc[vId] || 0) + amt;
                totalExtraDisc += amt;
            }
        });

        // Hitung pembulatan per PO Vendor (sinkron dengan PurchaseOrderController::storeFromPr)
        let rawGrandTotal = 0;
        let grandTotal = 0;
        Object.keys(vendorDpp).forEach(vId => {
            let vDppAfterDisc = vendorDpp[vId] - (vendorGlobalDisc[vId] || 0);
            let vTaxTotal     = (vendorTaxItem[vId] || 0) + (vendorGlobalTax[vId] || 0);
            let vCharge       = vendorCharges[vId] || 0;
            let vExtraDisc    = vendorExtraDisc[vId] || 0;

            let vRawTotal     = Math.round(Math.max(0, vDppAfterDisc + vTaxTotal + vCharge - vExtraDisc) * 100) / 100;
            let vRoundedTotal = vRawTotal > 0 ? Math.max(0, applyRounding(vRawTotal, roundingMode)) : 0;

            rawGrandTotal += vRawTotal;
            grandTotal    += vRoundedTotal;
        });

        rawGrandTotal = Math.round(rawGrandTotal * 100) / 100;
        grandTotal    = Math.round(grandTotal * 100) / 100;
        let totalRoundingDiff = Math.round((grandTotal - rawGrandTotal) * 100) / 100;

        document.getElementById('lblSubtotal').innerText = formatCurrency(totalGross);
        document.getElementById('lblTotalItemDisc').innerText = "-" + formatCurrency(totalItemDisc);
        document.getElementById('lblDpp').innerText = formatCurrency(totalDpp);
        document.getElementById('lblGlobalDisc').innerText = "-" + formatCurrency(globalDiscAmt);
        document.getElementById('lblTax').innerText = "+" + formatCurrency(totalTaxItem + globalTaxAmt);
        document.getElementById('lblCharges').innerText = "+" + formatCurrency(totalCharges);
        document.getElementById('lblExtraDisc').innerText = "-" + formatCurrency(totalExtraDisc);
        document.getElementById('lblRawTotal').innerText = formatCurrency(rawGrandTotal);

        const diffPrefix = totalRoundingDiff > 0 ? '+' : '';
        document.getElementById('lblRoundingDiff').innerText = diffPrefix + formatCurrency(totalRoundingDiff);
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
                masterSelect.style.flex = '0 0 110px';
                valInput.classList.remove('d-none');
                if (!isInit) valInput.value = 0;
            } else {
                masterSelect.style.flex = '1 1 auto';
                valInput.classList.add('d-none');
                if (!isInit) valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate') || 0;
            }
        } else {
            masterSelect.classList.add('d-none');
            valInput.classList.remove('d-none');
            if (!isInit) valInput.value = 0;
        }
    }

    function applyMasterTax(masterSelect) {
        let container = masterSelect.closest('.input-group-modern');
        let valInput = container.querySelector('.tax-val-input');
        if (masterSelect.value === 'MANUAL_PERCENT') {
            masterSelect.style.flex = '0 0 110px';
            valInput.classList.remove('d-none');
            valInput.value = 0;
            valInput.focus();
        } else {
            masterSelect.style.flex = '1 1 auto';
            valInput.classList.add('d-none');
            valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate') || 0;
        }
    }

    $(document).ready(function() {
        initSelect2();
        document.querySelectorAll('.ckeditor-spec').forEach(function(textarea) { initCKEditor(textarea.id); });
        $('#checkAllItems').change(function() { $('.row-checkbox').prop('checked', this.checked).trigger('change'); });

        updateCurrencySymbol();
        document.querySelectorAll('.tax-type-select').forEach(el => toggleTaxUI(el, true));
        document.querySelectorAll('.item-row').forEach(row => calculateRow(row.querySelector('.qty-input')));
        calculateDueDate();
        syncVendorDropdowns();
    });

    document.getElementById('poForm').addEventListener('submit', function(e) {
        e.preventDefault();

        for (let editorId in myEditors) {
            if (myEditors.hasOwnProperty(editorId) && myEditors[editorId]) {
                myEditors[editorId].updateSourceElement();
            }
        }

        if (!this.checkValidity()) {
            let invalidElements = this.querySelectorAll(':invalid');
            if (invalidElements.length > 0) {
                let firstInvalid = invalidElements[0];
                invalidElements.forEach(el => {
                    el.classList.add('is-invalid');
                    el.addEventListener('input', function() { this.classList.remove('is-invalid'); }, {once: true});
                    el.addEventListener('change', function() { this.classList.remove('is-invalid'); }, {once: true});
                });

                Swal.fire({
                    title: 'Data Belum Lengkap!',
                    text: 'Ada kolom wajib yang belum diisi atau format angkanya salah. Silakan periksa kotak yang berwarna MERAH.',
                    icon: 'error',
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Oke, Saya Perbaiki'
                }).then(() => {
                    firstInvalid.scrollIntoView({behavior: 'smooth', block: 'center'});
                    firstInvalid.focus();
                });
            }
            return;
        }

        $('input[type="file"]').each(function() { if ($(this).val() === '') { $(this).prop('disabled', true); } });

        let prItemTotals = {};
        let isValidSisa = true;
        let errorMessage = '';

        document.querySelectorAll('.item-row').forEach(row => {
            let checkbox = row.querySelector('.row-checkbox');
            if (checkbox && checkbox.checked) {
                let prItemId = row.querySelector('input[name$="[pr_item_id]"]').value;
                let itemName = row.querySelector('.fw-bolder.text-dark').innerText;
                let qtyInput = row.querySelector('.qty-input');
                let uomSelect = row.querySelector('.uom-selector');

                let qty = parseFloat(qtyInput.value) || 0;
                let convRate = parseFloat(uomSelect.getAttribute('data-current-conv')) || 1;
                let baseRemaining = parseFloat(qtyInput.getAttribute('data-base-remaining')) || 0;

                let baseQtyOrdered = qty * convRate;

                if (!prItemTotals[prItemId]) {
                    prItemTotals[prItemId] = { total: 0, max: baseRemaining, name: itemName };
                }
                prItemTotals[prItemId].total += baseQtyOrdered;
            }
        });

        for (const [prItemId, data] of Object.entries(prItemTotals)) {
            if (parseFloat(data.total.toFixed(4)) > parseFloat(data.max.toFixed(4))) {
                isValidSisa = false;
                errorMessage += `Barang <b>${data.name}</b> melebihi sisa jatah PR!<br><small>Total Pecahan Anda: ${data.total} (Eceran) <br>Jatah Tersedia: Hanya ${data.max} (Eceran)</small><br><br>`;
            }
        }

        if (!isValidSisa) {
            $('input[type="file"]').prop('disabled', false);
            Swal.fire({
                title: 'Kuantitas Melebihi PR!',
                html: errorMessage + '<span class="text-danger fw-bold" style="font-size:0.85rem;">Silakan kurangi angka pada pecahan item tersebut.</span>',
                icon: 'error',
                confirmButtonColor: '#dc3545',
                confirmButtonText: 'Oke, Saya Revisi'
            });
            return;
        }

        Swal.fire({
            title: 'Terbitkan Purchase Order?',
            text: "Sistem otomatis akan memecah PO jika Anda memilih vendor yang berbeda.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#0d6efd',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, Terbitkan PO!'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'Menerbitkan Dokumen PO...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                this.submit();
            } else {
                $('input[type="file"]').prop('disabled', false);
            }
        });
    });
</script>
@endpush
