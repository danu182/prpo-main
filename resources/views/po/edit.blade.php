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
    $itemAliasesMap = [];
    if (isset($masterItems)) {
        foreach ($masterItems as $mItem) {
            $itemAliasesMap[$mItem->id] = $mItem->aliases ? $mItem->aliases->pluck('alias_name')->toArray() : [];
        }
    }

    // Ambil konfigurasi pembulatan dinamis dari controller atau database (system_settings)
    $rSettings = \Illuminate\Support\Facades\DB::table('system_settings')
        ->whereIn('setting_key', ['rounding_default_mode', 'rounding_up_step', 'rounding_down_step'])
        ->pluck('setting_value', 'setting_key');

    $rConfig = $roundingConfig ?? [
        'default_mode' => $rSettings['rounding_default_mode'] ?? 'none',
        'up_step'      => max(0.01, (float) ($rSettings['rounding_up_step'] ?? 1)),
        'down_step'    => max(0.01, (float) ($rSettings['rounding_down_step'] ?? 1)),
    ];

    $savedPoRoundingMode = optional($po->rounding)->rounding_mode ?? ($po->rounding_mode ?? $rConfig['default_mode']);
    $activeRoundingMode  = strtolower(trim((string) old('rounding_mode', $savedPoRoundingMode)));
    $upStepFormatted     = fmod($rConfig['up_step'], 1) == 0 ? number_format($rConfig['up_step'], 0, ',', '.') : number_format($rConfig['up_step'], 2, ',', '.');
    $downStepFormatted   = fmod($rConfig['down_step'], 1) == 0 ? number_format($rConfig['down_step'], 0, ',', '.') : number_format($rConfig['down_step'], 2, ',', '.');

    // Cache daftar gudang untuk badge Gudang Tujuan
    $warehousesMap = \Illuminate\Support\Facades\Schema::hasTable('warehouses')
        ? \Illuminate\Support\Facades\DB::table('warehouses')->pluck('name', 'id')->toArray()
        : [];

    // Data Referensi PR (hanya dimuat jika PO berasal dari PR)
    $prRef = null;
    $prApprovals = collect();
    $vendorQuotesDb = collect();
    $quoteAttachmentsMap = collect();
    $vendorsById = $vendors->keyBy('id');
    $currenciesById = $currencies->keyBy('id');

    if (!empty($po->purchase_request_id)) {
        $prRef = \App\Models\PurchaseRequest::with(['items.item', 'user', 'company'])
            ->find($po->purchase_request_id);

        if ($prRef) {
            $prApprovals = \App\Models\DocumentApproval::with(['role'])
                ->where('document_id', $prRef->id)
                ->whereIn('document_type', [get_class($prRef), 'App\Models\PurchaseRequest', 'PR', 'PurchaseRequest'])
                ->orderBy('step_order', 'asc')
                ->get();

            $prItemIds = $prRef->items->pluck('id')->toArray();
            if (!empty($prItemIds)) {
                $vendorQuotesDb = \Illuminate\Support\Facades\DB::table('purchase_request_item_vendors')
                    ->whereIn('pr_item_id', $prItemIds)
                    ->get();
                $quoteIds = $vendorQuotesDb->pluck('id')->toArray();
                if (!empty($quoteIds)) {
                    $quoteAttachmentsMap = \Illuminate\Support\Facades\DB::table('pr_vendor_attachments')
                        ->whereIn('pr_item_vendor_id', $quoteIds)
                        ->get()
                        ->groupBy('pr_item_vendor_id');
                }
            }
        }
    }
@endphp

<form action="{{ route('po.update', $po->po_number) }}" method="POST" id="poForm" enctype="multipart/form-data" novalidate>
    @csrf

    {{-- HEADER --}}
    <div class="pb-3 mb-4 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h4 class="mb-1 text-dark fw-bolder"><i class="bi bi-pencil-square me-2 text-warning"></i> Edit Purchase Order</h4>
            <div class="text-muted small">
                Mengubah dokumen PO <strong class="text-primary">{{ $po->po_number }}</strong>
                @if($prRef)
                    &bull; Ref PR:
                    <a href="{{ route('pr.show', $prRef->pr_number) }}" target="_blank" class="fw-bold text-primary text-decoration-none">
                        {{ $prRef->pr_number }} <i class="bi bi-box-arrow-up-right" style="font-size: 0.7rem;"></i>
                    </a>
                @endif
            </div>
        </div>
        <div class="gap-2 d-flex flex-wrap">
            @if($prRef)
                <button type="button" class="px-3 btn btn-outline-primary fw-bold rounded-pill" data-bs-toggle="modal" data-bs-target="#modalIntipPr">
                    <i class="bi bi-eye me-1"></i> Intip PR &amp; Approval
                </button>
            @endif
            <a href="{{ route('po.index') }}" class="px-4 border btn btn-light fw-bold rounded-pill"><i class="bi bi-arrow-left me-1"></i> Kembali</a>
            <button type="submit" class="px-4 shadow-sm btn btn-success fw-bold rounded-pill"><i class="bi bi-save-fill me-1"></i> Simpan Perubahan</button>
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

            {{-- 1. INFORMASI VENDOR & PENAGIHAN --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header d-flex align-items-center">
                    <div class="p-2 me-3 bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <h6 class="mb-0 fw-bold">Penagihan &amp; Pengiriman</h6>
                </div>
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Vendor Penerima PO</label>
                            <div class="p-2 border rounded bg-light fw-bold text-primary"><i class="bi bi-shop me-1"></i> {{ optional($po->vendor)->name ?? 'Vendor Tidak Ditemukan' }}</div>
                            <div class="mt-1 text-danger form-text" style="font-size: 0.68rem;">*Vendor tidak bisa diubah. Jika ganti vendor, silakan Batalkan PO ini.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Nama Toko Spesifik (Opsional)</label>
                            <input type="text" name="vendor_sub_name" class="form-control form-input-custom" value="{{ old('vendor_sub_name', $po->vendor_sub_name) }}" placeholder="Contoh: Vortexindo.Computer">
                            <div class="mt-1 text-muted form-text" style="font-size: 0.68rem;">Gunakan ini jika Anda memilih vendor berupa Marketplace.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Tagihan Ke (Bill To) <span class="text-danger">*</span></label>
                            <select name="billing_company_id" id="billToSelect" class="form-select select2-init" required onchange="updateShippingAddress()">
                                @foreach($companies as $c)
                                    <option value="{{ $c->id }}" data-address="{{ $c->address ?? '' }}" {{ old('billing_company_id', $po->bill_to_company_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Mata Uang <span class="text-danger">*</span></label>
                            <select name="currency" id="currencySelect" class="form-select bg-light fw-bold text-primary form-input-custom" required onchange="updateCurrencySymbol()">
                                @foreach($currencies as $curr)
                                    <option value="{{ $curr->code }}" {{ strtoupper(old('currency', $po->currency)) == strtoupper($curr->code) ? 'selected' : '' }}>{{ $curr->code }} - {{ $curr->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">No. Invoice (Opsional)</label>
                            <input type="text" name="invoice_number" class="form-control form-input-custom fw-bold text-primary" value="{{ old('invoice_number', $po->invoice_number) }}" placeholder="Bisa dikosongkan...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">No. Rekening (Account No)</label>
                            <input type="text" name="account_number" class="form-control form-input-custom fw-bold text-success" value="{{ old('account_number', $po->account_number) }}" placeholder="Bisa dikosongkan...">
                        </div>
                        <div class="col-12">
                            <div class="mb-2 d-flex justify-content-between align-items-end">
                                <label class="mb-0 form-label small fw-bold text-dark">Lokasi Pengiriman (Ship To) <span class="text-danger">*</span></label>
                                <button type="button" class="p-0 text-decoration-none btn btn-sm btn-link" onclick="updateShippingAddress(true)"><i class="bi bi-arrow-counterclockwise"></i> Reset ke Alamat PT</button>
                            </div>
                            <textarea name="shipping_address" id="shippingAddressInput" rows="2" class="form-control form-input-custom bg-light" required>{{ old('shipping_address', $po->shipping_address) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. DETAIL PESANAN BARANG --}}
            <div class="mt-4 mb-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 text-dark fw-bolder"><i class="bi bi-box-seam me-2 text-primary"></i>Daftar Barang Pesanan</h5>

                {{-- TOMBOL TAMBAH ITEM (HANYA MUNCUL JIKA DIRECT PO / TANPA PR) --}}
                @if(empty($po->purchase_request_id))
                    <button type="button" class="px-3 shadow-sm btn btn-sm btn-primary fw-bold rounded-pill" onclick="addNewItemRow()">
                        <i class="bi bi-plus-lg me-1"></i> Tambah Item
                    </button>
                @endif
            </div>

            <div id="itemsContainer">
                @foreach($po->items as $item)
                    @php
                        $masterItem  = $item->item;
                        $baseUomId   = optional($masterItem)->uom_id;
                        $baseUomName = optional(optional($masterItem)->uom)->name ?? optional($masterItem)->unit ?? '';

                        $prItem         = $item->purchaseRequestItem ?? \App\Models\PurchaseRequestItem::find($item->purchase_request_item_id);
                        $prItemConvRate = 1;
                        $prUomId        = optional($prItem)->uom_id ?? $baseUomId;

                        if ($prUomId != $baseUomId && optional($masterItem)->itemUoms) {
                            $altUom = collect($masterItem->itemUoms)->where('id', $prUomId)->first()
                                ?? collect($masterItem->itemUoms)->where('uom_id', $prUomId)->first();
                            if ($altUom) $prItemConvRate = (float) $altUom->conversion_qty;
                        }

                        $prTargetBaseQty  = (float) (optional($prItem)->qty ?? 0) * $prItemConvRate;
                        $prOrderedBaseQty = (float) (optional($prItem)->ordered_qty ?? 0) * $prItemConvRate;

                        $currentConvRate = 1;
                        $savedUomId      = $item->uom_id ?? $item->item_uom_id ?? $baseUomId;

                        if ($savedUomId != $baseUomId && optional($masterItem)->itemUoms) {
                            $poUomDb = collect($masterItem->itemUoms)->where('id', $savedUomId)->first()
                                    ?? collect($masterItem->itemUoms)->where('uom_id', $savedUomId)->first();
                            if ($poUomDb) $currentConvRate = (float) $poUomDb->conversion_qty;
                        }

                        $currentPoItemBaseQty = (float) ($item->qty ?? $item->qty_ordered ?? 0) * $currentConvRate;

                        if (empty($po->purchase_request_id)) {
                            $remainingNominal = 999999999;
                            $sisaBaseQty      = 999999999;
                        } else {
                            $sisaBaseQty      = max(0, $prTargetBaseQty - $prOrderedBaseQty + $currentPoItemBaseQty);
                            $remainingNominal = $currentConvRate > 0 ? round($sisaBaseQty / $currentConvRate, 2) : 0;
                        }

                        $existingAliases = optional($masterItem)->aliases ?? collect();
                        $itemWarehouseId = $item->warehouse_id ?? optional($prItem)->warehouse_id ?? null;
                        $itemWarehouseName = ($itemWarehouseId && isset($warehousesMap[$itemWarehouseId])) ? $warehousesMap[$itemWarehouseId] : null;
                        $itemAllocationNotes = $item->allocation_notes ?? optional($prItem)->allocation_notes ?? null;
                        $itemQuoteCount = $prItem ? $vendorQuotesDb->where('pr_item_id', $prItem->id)->count() : 0;
                    @endphp

                    <div class="mb-4 border-0 shadow-sm card item-row" data-pr-item-id="{{ $item->purchase_request_item_id }}" style="border-radius: 12px; overflow: hidden;">
                        <div class="px-4 py-3 bg-light border-bottom card-header d-flex justify-content-between align-items-center">
                            <div>
                                <div class="text-dark fw-bolder fs-6">{{ $item->item_name ?? optional($item->item)->name ?? 'Item Terhapus' }}</div>
                                <div class="d-flex flex-wrap gap-1 mt-1 align-items-center">
                                    <span class="border badge bg-secondary-subtle text-secondary">{{ optional($item->item)->code }}</span>
                                    <span class="text-muted small ms-1">(Master: {{ optional($item->item)->name ?? '-' }})</span>
                                    @if($itemWarehouseName)
                                        <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle">
                                            <i class="bi bi-building me-1"></i>Tujuan: {{ $itemWarehouseName }}
                                        </span>
                                    @endif
                                    @if($prRef && $itemQuoteCount > 0)
                                        <button type="button" class="px-2 py-0 btn btn-sm btn-outline-primary rounded-pill fw-bold" style="font-size: 0.68rem;" onclick="openIntipPrModal({{ $item->purchase_request_item_id }})">
                                            <i class="bi bi-shop me-1"></i>{{ $itemQuoteCount }} Penawaran PR
                                        </button>
                                    @endif
                                </div>
                                <input type="hidden" name="po_items[{{ $item->id }}][pr_item_id]" value="{{ $item->purchase_request_item_id }}">
                                <input type="hidden" name="po_items[{{ $item->id }}][vendor_id]" value="{{ $po->vendor_id }}">
                                <input type="hidden" name="po_items[{{ $item->id }}][warehouse_id]" value="{{ $itemWarehouseId }}">
                                <input type="hidden" name="po_items[{{ $item->id }}][allocation_notes]" value="{{ $itemAllocationNotes }}">
                            </div>
                            <div class="gap-3 text-end d-flex align-items-center justify-content-end">
                                <div>
                                    <div class="mb-1 small text-muted fw-bold text-uppercase">Netto Item</div>
                                    <h5 class="mb-0 text-primary fw-bolder"><span class="currency-label fs-6 text-muted me-1">{{ $po->currency }}</span><span class="subtotal-display">{{ number_format($item->subtotal + $item->tax_amount, 2, '.', '') }}</span></h5>
                                    <input type="hidden" class="subtotal-input" value="{{ $item->subtotal + $item->tax_amount }}">
                                    <input type="hidden" name="po_items[{{ $item->id }}][is_deleted]" class="is-deleted-flag" value="0">
                                </div>

                                @if(empty($po->purchase_request_id))
                                    <button type="button" class="p-2 btn btn-outline-danger btn-sm rounded-circle" onclick="removeExistingItemRow(this)" title="Hapus Item Ini">
                                        <i class="bi bi-trash-fill"></i>
                                    </button>
                                @endif
                            </div>
                        </div>

                        <div class="p-4 card-body">
                            <div class="pb-4 mb-4 row g-3 border-bottom">
                                <div class="col-md-7">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-dark">
                                            Nama Alternatif / Nama Barang di PO (Opsional)
                                            <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle ms-1" style="font-size: 0.68rem;">Auto-Simpan Kamus Varian</span>
                                        </label>
                                        <input type="text"
                                            name="po_items[{{ $item->id }}][item_name_override]"
                                            list="existing_alias_list_{{ $item->id }}"
                                            class="form-control form-input-custom fw-bold text-primary"
                                            value="{{ $item->item_name ?? optional($item->item)->name }}"
                                            placeholder="Pilih dari saran varian atau ketik nama alternatif...">
                                        <datalist id="existing_alias_list_{{ $item->id }}">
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
                                    <textarea name="po_items[{{ $item->id }}][notes]" id="spec_{{ $item->id }}" class="form-control ckeditor-spec">{!! $item->description !!}</textarea>

                                    <div class="mt-3">
                                        <label class="form-label small fw-bold text-dark">Remark (Opsional)</label>
                                        <input type="text" name="po_items[{{ $item->id }}][remark]" class="form-control form-input-custom" value="{{ $item->remark ?? '' }}" placeholder="Ketik remark di sini...">
                                    </div>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small fw-bold text-dark"><i class="bi bi-paperclip text-primary"></i> Dokumen Pendukung Item</label>
                                    <div class="p-3 border rounded shadow-sm bg-light border-secondary-subtle">
                                        <div class="mb-2"><span class="small fw-bold text-muted">File Lampiran PO:</span></div>
                                        @if(isset($item->raw_attachments) && count($item->raw_attachments) > 0)
                                            <div class="gap-1 mb-2 d-flex flex-column">
                                                @foreach($item->raw_attachments as $file)
                                                    <div class="p-1 bg-white border border-opacity-50 rounded shadow-sm border-info d-flex justify-content-between align-items-center">
                                                        <a href="{{ asset('storage/' . $file->file_path) }}" target="_blank" class="text-truncate small text-decoration-none text-primary fw-bold ms-1" style="font-size: 0.7rem; max-width: 80%;" title="{{ $file->file_name }}">
                                                            <i class="bi bi-file-earmark-text-fill text-danger me-1"></i> {{ $file->file_name }}
                                                        </a>
                                                        <a href="{{ route('po.delete_item_attachment', $file->id) }}" class="p-0 px-1 btn btn-sm text-danger" onclick="return confirm('Hapus lampiran ini secara permanen?')">
                                                            <i class="bi bi-trash-fill"></i>
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <hr class="my-2 border-secondary-subtle">
                                        @endif
                                        <div id="fileListContainer_{{ $item->id }}" class="gap-1 mb-2 d-flex flex-column"></div>
                                        <div id="hiddenFileInputs_{{ $item->id }}" style="display: none;"></div>
                                        <button type="button" class="py-2 mb-2 bg-white btn btn-sm btn-outline-primary w-100 fw-bold" style="border-style: dashed; border-width: 2px;" onclick="triggerFilePicker('{{ $item->id }}')">
                                            <i class="bi bi-plus-lg me-1"></i> Tambah File Baru
                                        </button>
                                        @if($prRef)
                                            <button type="button" class="btn btn-sm btn-outline-dark w-100 rounded-pill fw-bold" style="font-size: 0.72rem;" onclick="openIntipPrModal({{ $item->purchase_request_item_id }})">
                                                <i class="bi bi-eye me-1"></i> Lihat Referensi PR
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Qty &amp; Satuan <span class="text-danger">*</span></label>
                                    <div class="mb-1 shadow-sm input-group-modern">
                                        <input type="number" name="po_items[{{ $item->id }}][qty]" id="qty-input-{{ $item->id }}" class="text-center form-control fw-bolder qty-input text-primary" value="{{ (float) ($item->qty ?? $item->qty_ordered) }}" max="{{ $remainingNominal }}" min="0.01" step="0.01" data-base-remaining="{{ $sisaBaseQty }}" oninput="calculateRow(this)" required>
                                    </div>
                                    <select name="po_items[{{ $item->id }}][uom_id]" class="shadow-sm form-select border-primary text-primary fw-bold uom-selector select2-init" data-current-conv="{{ $currentConvRate }}" onchange="updateRowUom(this, {{ $item->id }})">
                                        <option value="{{ $baseUomId }} " data-name="{{ $baseUomName }}" data-conv="1" {{ ($currentConvRate == 1) ? 'selected' : '' }}>
                                            {{ $baseUomName ? $baseUomName . ' (Dasar)' : '- Satuan Dasar -' }}
                                        </option>
                                        @if(optional($masterItem)->itemUoms)
                                            @foreach($masterItem->itemUoms as $altUom)
                                                @php
                                                    $altVal     = $altUom->uom_id ?? $altUom->id;
                                                    $altConv    = (float) $altUom->conversion_qty;
                                                    $safeAltVal = $altVal . str_repeat(' ', $loop->iteration + 1);
                                                    $isSelected = ($currentConvRate == $altConv && $altConv != 1);
                                                @endphp
                                                @if($altConv != 1)
                                                    <option value="{{ $safeAltVal }}" data-name="{{ $altUom->uom_name }} (Isi: {{ $altConv }} {{ $baseUomName }})" data-conv="{{ $altConv }}" {{ $isSelected ? 'selected' : '' }}>
                                                        {{ $altUom->uom_name }} (Isi: {{ $altConv }})
                                                    </option>
                                                @endif
                                            @endforeach
                                        @endif
                                    </select>
                                    <input type="hidden" name="po_items[{{ $item->id }}][uom]" id="uom-name-{{ $item->id }}" value="{{ $item->uom }}">
                                    @if(!empty($po->purchase_request_id))
                                        <div class="mt-1 text-muted" style="font-size: 0.7rem;" id="max-help-{{ $item->id }}">
                                            Sisa Jatah PR: <strong class="text-danger" id="max-val-{{ $item->id }}">{{ $remainingNominal }}</strong>
                                        </div>
                                    @endif
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Harga Satuan <span class="text-danger">*</span></label>
                                    <div class="shadow-sm input-group-modern">
                                        <span class="input-group-text currency-label">{{ $po->currency }}</span>
                                        <input type="number" name="po_items[{{ $item->id }}][unit_price]" class="form-control text-end fw-bold price-input" value="{{ (float) $item->unit_price }}" min="0" step="any" oninput="calculateRow(this)" required>
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Diskon per Item</label>
                                    <div class="shadow-sm input-group-modern">
                                        <select name="po_items[{{ $item->id }}][discount_type]" class="text-center form-select fw-bold text-secondary disc-type" style="flex: 0 0 85px;" onchange="calculateRow(this)">
                                            <option value="PERCENT" {{ $item->discount_type == 'PERCENT' ? 'selected' : '' }}>%</option>
                                            <option value="FIXED" class="dynamic-currency-text" {{ $item->discount_type == 'FIXED' ? 'selected' : '' }}>{{ $po->currency }}</option>
                                        </select>
                                        <input type="number" name="po_items[{{ $item->id }}][discount_value]" class="form-control text-end fw-bold text-danger disc-val" value="{{ (float) $item->discount_value }}" min="0" step="any" oninput="calculateRow(this)">
                                    </div>
                                    <input type="hidden" name="po_items[{{ $item->id }}][discount_amount]" class="disc-amt-hidden" value="{{ (float) $item->discount_amount }}">
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-dark">Pajak</label>
                                    <div class="shadow-sm input-group-modern">
                                        <select name="po_items[{{ $item->id }}][tax_type]" class="text-center form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleTaxUI(this); calculateRow(this)">
                                            <option value="PERCENT" {{ ($item->tax_type ?? 'PERCENT') == 'PERCENT' ? 'selected' : '' }}>%</option>
                                            <option value="FIXED" class="dynamic-currency-text" {{ ($item->tax_type ?? '') == 'FIXED' ? 'selected' : '' }}>{{ $po->currency }}</option>
                                        </select>
                                        @php
                                            $isManualPct = false; $matchedTaxId = "";
                                            if (($item->tax_type ?? 'PERCENT') == 'PERCENT' && (float) ($item->tax_value ?? 0) > 0) {
                                                $taxMatch = collect($taxes)->where('percent', (float) $item->tax_value)->first();
                                                if ($taxMatch) $matchedTaxId = $taxMatch->id; else $isManualPct = true;
                                            }
                                        @endphp
                                        <select name="po_items[{{ $item->id }}][tax_id]" class="form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateRow(this)">
                                            <option value="" data-rate="0">- Tanpa Pajak -</option>
                                            <option value="MANUAL_PERCENT" data-rate="0" {{ $isManualPct ? 'selected' : '' }}>Manual (%)</option>
                                            @foreach($taxes as $tax)
                                                <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}" {{ $matchedTaxId == $tax->id ? 'selected' : '' }}>{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>
                                            @endforeach
                                        </select>
                                        <input type="number" name="po_items[{{ $item->id }}][tax_value]" class="form-control text-end fw-bold text-info tax-val-input" value="{{ (float) ($item->tax_value ?? 0) }}" min="0" step="any" oninput="calculateRow(this)">
                                    </div>
                                    <input type="hidden" name="po_items[{{ $item->id }}][tax_amount]" class="tax-amt-hidden" value="{{ (float) ($item->tax_amount ?? 0) }}">
                                    <input type="hidden" class="tax-type-hidden" value="{{ $item->tax_type ?? 'NONE' }}">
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
                                <tbody id="chargesContainer">
                                    @foreach($charges as $idx => $charge)
                                        <tr class="border-bottom charge-row">
                                            <td width="55%" class="p-1 pb-2">
                                                <input type="text" name="charges[{{ $idx }}][charge_type_id]" class="form-control form-input-custom" list="chargeTypeList" value="{{ $charge->name }}" required>
                                            </td>
                                            <td width="35%" class="p-1 pb-2">
                                                <input type="number" name="charges[{{ $idx }}][amount]" class="form-control form-input-custom text-end fw-bold text-success charge-input" value="{{ (float) $charge->amount }}" min="0" step="any" oninput="calculateGrandTotal()" required>
                                            </td>
                                            <td width="10%" class="p-1 pb-2 text-center">
                                                <button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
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
                                <tbody id="extraDiscContainer">
                                    @foreach($extraDiscounts as $idx => $disc)
                                        <tr class="border-bottom extradisc-row">
                                            <td width="55%" class="p-1 pb-2">
                                                <input type="text" name="extra_discounts[{{ $idx }}][discount_type_id]" class="form-control form-input-custom" list="discountTypeList" value="{{ $disc->name }}" required>
                                            </td>
                                            <td width="35%" class="p-1 pb-2">
                                                <input type="number" name="extra_discounts[{{ $idx }}][amount]" class="form-control form-input-custom text-end fw-bold text-danger extradisc-input" value="{{ (float) $disc->amount }}" min="0" step="any" oninput="calculateGrandTotal()" required>
                                            </td>
                                            <td width="10%" class="p-1 pb-2 text-center">
                                                <button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Dokumen Header & Catatan --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-file-text me-2 text-primary"></i>Catatan Internal / Pesan Utama PO</label>
                            <textarea name="notes" class="form-control form-input-custom bg-light" rows="3">{{ old('notes', $po->notes) }}</textarea>
                        </div>
                        <div class="border-start col-md-6 ps-md-4">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-paperclip me-2 text-primary"></i>File Master PO (Eksisting)</label>
                            @if($po->attachments && $po->attachments->count() > 0)
                                <div class="mb-2">
                                    @foreach($po->attachments as $file)
                                        <div class="p-2 mb-1 border rounded d-flex justify-content-between bg-light">
                                            <a href="{{ asset('storage/' . $file->file_path) }}" target="_blank" class="small text-decoration-none fw-bold"><i class="bi bi-search text-success me-1"></i> {{ $file->file_name }}</a>
                                            <a href="{{ route('po.delete_header_attachment', $file->id) }}" class="small text-danger" onclick="return confirm('Hapus file master ini secara permanen?')"><i class="bi bi-trash"></i></a>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div class="py-2 small text-muted fst-italic">Belum ada file terlampir.</div>
                            @endif

                            <label class="mt-3 form-label fw-bold text-dark"><i class="bi bi-cloud-upload me-1 text-primary"></i>Upload Tambahan Header PO</label>
                            <input type="file" name="header_attachments[]" class="border-secondary-subtle form-control form-control-sm" multiple accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.doc,.docx">
                        </div>
                    </div>
                </div>
            </div>

            {{-- PENGATURAN PERSETUJUAN --}}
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
                                <option value="{{ $cw->id }}" {{ (isset($selectedWorkflowId) && $selectedWorkflowId == $cw->id) ? 'selected' : '' }}>
                                    {{ $cw->name }}
                                </option>
                            @endforeach
                        @endif
                    </select>
                    <div class="mt-2 form-text text-muted" style="font-size: 0.75rem;">
                        <i class="bi bi-info-circle me-1"></i> Biarkan kosong jika ingin menggunakan rute standar departemen. <strong class="text-danger">Perhatian: Mengubah rute di sini saat Edit akan me-reset persetujuan atasan dari awal!</strong>
                    </div>

                    @php
                        $currentApprovals = \App\Models\DocumentApproval::with(['role'])
                            ->where('document_id', $po->id)
                            ->whereIn('document_type', ['App\Models\PurchaseOrder', 'PO', 'PurchaseOrder', get_class($po)])
                            ->orderBy('step_order', 'asc')
                            ->get();
                    @endphp

                    @if($currentApprovals->count() > 0)
                    <div class="p-3 mt-4 bg-white border shadow-sm rounded-3 border-info-subtle">
                        <div class="mb-2 fw-bold text-dark" style="font-size: 0.85rem;">
                            <i class="bi bi-people-fill text-info me-1"></i> Status Persetujuan Saat Ini:
                        </div>
                        <div class="flex-wrap gap-2 mt-2 d-flex align-items-center">
                            @foreach($currentApprovals as $appr)
                                @php
                                    $namaTtd = "";
                                    $uid = $appr->user_id ?? $appr->approver_id ?? $appr->specific_user_id ?? null;
                                    if (!empty($uid)) {
                                        $userTtd = \App\Models\User::find($uid);
                                        $namaTtd = $userTtd ? $userTtd->name : '';
                                    }

                                    if (empty($namaTtd)) {
                                        $roleName = optional($appr->role)->name ?? 'Manager';
                                        $potentialUsers = \App\Models\User::role($roleName);
                                        if (!empty($appr->target_department_id) && $appr->target_department_id !== 'all') {
                                            $potentialUsers->where('department_id', $appr->target_department_id);
                                        } elseif (empty($appr->target_department_id)) {
                                            $potentialUsers->where('department_id', optional($po->user)->department_id);
                                        }
                                        $firstUser = $potentialUsers->first();
                                        $namaTtd = $firstUser ? $firstUser->name : $roleName;
                                    }

                                    $statusColor = $appr->status == 'APPROVED' ? 'success' : ($appr->status == 'REJECTED' ? 'danger' : 'secondary');
                                @endphp

                                <span class="badge border border-{{ $statusColor }} text-{{ $statusColor }} bg-{{ $statusColor }} bg-opacity-10 py-2 px-3 fs-7">
                                    {{ $loop->iteration }}. {{ $namaTtd }} ({{ $appr->status }})
                                </span>

                                @if(!$loop->last)
                                    <i class="bi bi-chevron-right text-muted" style="font-size: 0.8rem;"></i>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            </div>

        </div>

        {{-- ================= AREA KANAN (RINGKASAN & JADWAL) ================= --}}
        <div class="col-xl-4 col-lg-5">
            <div class="overflow-hidden bg-white shadow-lg card summary-card">
                <div class="p-4 text-center text-white bg-primary">
                    <div class="mb-2 small fw-bolder text-white-50 text-uppercase" style="letter-spacing: 1.5px;">Estimasi Total PO</div>
                    <div class="d-flex justify-content-center align-items-center">
                        <span class="opacity-75 currency-label fs-5 me-2 fw-bold">{{ $po->currency }}</span>
                        <h1 class="mb-0 fw-bolder" id="lblGrandTotal" style="font-size: 2.5rem;">0</h1>
                    </div>
                </div>

                <div class="p-4 card-body">

                    <div class="p-3 mb-3 border bg-light rounded-3 border-warning-subtle">
                        <label class="mb-2 form-label small fw-bold text-dark">
                            <i class="bi bi-tags-fill me-1 text-danger"></i> Diskon Global (Header PO)
                        </label>
                        <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                            <select name="global_discount_type" id="globalDiscType" class="px-1 text-center bg-white border-0 form-select fw-bold tax-type-select" style="flex: 0 0 85px;" onchange="calculateGrandTotal()">
                                <option value="PERCENT" {{ $po->global_discount_type == 'PERCENT' ? 'selected' : '' }}>%</option>
                                <option value="FIXED" class="dynamic-currency-text" {{ $po->global_discount_type == 'FIXED' ? 'selected' : '' }}>{{ $po->currency }}</option>
                            </select>
                            <input type="number" name="global_discount_value" id="globalDiscValue" class="px-2 border-0 form-control text-end fw-bold text-danger" value="{{ (float) $po->global_discount_value }}" min="0" step="any" oninput="calculateGrandTotal()">
                        </div>
                        <input type="hidden" name="discount_total" id="globalDiscAmountHidden" value="{{ (float) $po->discount_total }}">
                    </div>

                    <div class="p-3 mb-3 border bg-light rounded-3 border-primary-subtle">
                        <label class="mb-2 form-label small fw-bold text-dark">
                            <i class="bi bi-bank me-1 text-primary"></i> Pajak Global (Header PO)
                        </label>
                        <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                            <select name="global_tax_type" id="globalTaxType" class="px-1 text-center bg-white border-0 form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleTaxUI(this); calculateGrandTotal()">
                                <option value="PERCENT" {{ ($po->global_tax_type ?? 'PERCENT') == 'PERCENT' ? 'selected' : '' }}>%</option>
                                <option value="FIXED" class="dynamic-currency-text" {{ ($po->global_tax_type ?? '') == 'FIXED' ? 'selected' : '' }}>{{ $po->currency }}</option>
                            </select>

                            @php
                                $isGManualPct = false; $matchedGTaxId = "";
                                if (($po->global_tax_type ?? 'PERCENT') == 'PERCENT' && (float) ($po->global_tax_value ?? 0) > 0) {
                                    $gtaxMatch = collect($taxes)->where('percent', (float) $po->global_tax_value)->first();
                                    if ($gtaxMatch) $matchedGTaxId = $gtaxMatch->id; else $isGManualPct = true;
                                }
                            @endphp

                            <select class="bg-white border-0 form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateGrandTotal()">
                                <option value="" data-rate="0">- Tanpa Pajak -</option>
                                <option value="MANUAL_PERCENT" data-rate="0" {{ $isGManualPct ? 'selected' : '' }}>Manual (%)</option>
                                @foreach($taxes as $tax)
                                    <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}" {{ $matchedGTaxId == $tax->id ? 'selected' : '' }}>{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>
                                @endforeach
                            </select>

                            <input type="number" name="global_tax_value" id="globalTaxValue" class="px-2 border-0 form-control text-end fw-bold text-primary tax-val-input global-tax-val" value="{{ (float) $po->global_tax_value }}" min="0" step="any" oninput="calculateGrandTotal()">
                            <input type="hidden" id="globalTaxTypeHidden" class="tax-type-hidden" value="{{ $po->global_tax_type ?? 'NONE' }}">
                        </div>
                        <input type="hidden" name="tax_total" id="globalTaxAmountHidden" value="{{ (float) $po->tax_total }}">
                    </div>

                    {{-- Mode Pembulatan Dinamis dari System Settings --}}
                    <div class="p-3 mb-4 border bg-light rounded-3 border-secondary-subtle">
                        <label for="rounding_mode" class="mb-2 form-label small fw-bold text-dark">
                            <i class="bi bi-calculator me-1 text-primary"></i> Mode Pembulatan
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
                        <input type="date" name="po_date" id="poDateInput" class="form-control form-input-custom fw-bold" value="{{ \Carbon\Carbon::parse($po->po_date)->format('Y-m-d') }}" required onchange="calculateDueDate()">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Termin Pembayaran <span class="text-danger">*</span></label>
                        <select name="payment_term_id" id="paymentTermSelect" class="form-select form-input-custom fw-bold select2-init" required onchange="calculateDueDate()">
                            <option value="" data-days="0">- Pilih Termin -</option>
                            @foreach($paymentTerms as $term)
                                <option value="{{ $term->id }}" data-days="{{ $term->days }}" {{ $po->payment_terms == $term->name ? 'selected' : '' }}>{{ $term->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Estimasi Kirim <span class="text-danger">*</span></label>
                        <input type="date" name="delivery_date" class="form-control form-input-custom fw-bold text-primary" value="{{ \Carbon\Carbon::parse($po->delivery_date)->format('Y-m-d') }}" required>
                    </div>
                    <div>
                        <label class="form-label small fw-bold text-danger">Jatuh Tempo Bayar</label>
                        <input type="date" name="due_date" id="dueDateInput" class="form-control form-input-custom bg-danger-subtle text-danger fw-bolder border-danger-subtle" value="{{ \Carbon\Carbon::parse($po->due_date)->format('Y-m-d') }}" readonly>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

{{-- ================= MODAL POP-UP INTIP PR, APPROVAL & REFERENSI VENDOR ================= --}}
@if($prRef)
<div class="modal fade" id="modalIntipPr" tabindex="-1" aria-labelledby="modalIntipPrLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="border-0 shadow-lg modal-content rounded-4">
            <div class="px-4 py-3 text-white modal-header bg-primary">
                <div>
                    <h5 class="mb-0 modal-title fw-bold" id="modalIntipPrLabel">
                        <i class="bi bi-file-earmark-text me-2"></i>Referensi Purchase Request: {{ $prRef->pr_number }}
                    </h5>
                    <div class="small text-white-50">
                        Peminta: {{ optional($prRef->user)->name ?? '-' }} &bull;
                        PT: {{ optional($prRef->company)->name ?? '-' }} &bull;
                        Tgl Request: {{ \Carbon\Carbon::parse($prRef->request_date)->format('d M Y') }}
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="p-4 modal-body bg-light">
                <div class="py-2 mb-3 border-0 shadow-sm alert alert-info small rounded-3">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Seluruh data vendor &amp; rekomendasi dari approver PR di bawah ini bersifat <strong>referensi (tidak mengikat)</strong>. Keputusan akhir tetap berada di bagian Pengadaan.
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
                @foreach($prRef->items as $mItem)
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
                                            $mqCurr = optional($currenciesById->get($mq->currency_id))->code ?? $po->currency;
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
                                                        onclick="applyPrPriceFromModal('{{ $mItem->id }}', '{{ $mqPrice }}')">
                                                    <i class="bi bi-check2-circle me-1"></i> Pakai Harga Ini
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
                <a href="{{ route('pr.show', $prRef->pr_number) }}" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill fw-bold">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Buka Halaman Penuh PR
                </a>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endif

<datalist id="chargeTypeList">
    @foreach($chargeTypes as $type) <option value="{{ $type->name }}"></option> @endforeach
</datalist>
<datalist id="discountTypeList">
    @foreach($discountTypes as $type) <option value="{{ $type->name }}"></option> @endforeach
</datalist>

<template id="chargeRowTemplate">
    <tr class="border-bottom charge-row">
        <td width="55%" class="p-1 pb-2"><input type="text" name="charges[INDEX][charge_type_id]" class="form-control form-input-custom" list="chargeTypeList" placeholder="Ketik Biaya..." required></td>
        <td width="35%" class="p-1 pb-2"><input type="number" name="charges[INDEX][amount]" class="form-control form-input-custom text-end fw-bold text-success charge-input" placeholder="0" min="0" step="any" oninput="calculateGrandTotal()" required></td>
        <td width="10%" class="p-1 pb-2 text-center"><button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button></td>
    </tr>
</template>

<template id="extraDiscRowTemplate">
    <tr class="border-bottom extradisc-row">
        <td width="55%" class="p-1 pb-2"><input type="text" name="extra_discounts[INDEX][discount_type_id]" class="form-control form-input-custom" list="discountTypeList" placeholder="Ketik Voucher..." required></td>
        <td width="35%" class="p-1 pb-2"><input type="number" name="extra_discounts[INDEX][amount]" class="form-control form-input-custom text-end fw-bold text-danger extradisc-input" placeholder="0" min="0" step="any" oninput="calculateGrandTotal()" required></td>
        <td width="10%" class="p-1 pb-2 text-center"><button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button></td>
    </tr>
</template>

@if(empty($po->purchase_request_id))
<template id="newItemTemplate">
    <div class="mb-4 border-0 shadow-sm card item-row new-item-row" style="border-radius: 12px; overflow: hidden;">
        <div class="px-4 py-3 bg-light border-bottom card-header d-flex justify-content-between align-items-center">
            <div class="w-50">
                <select name="new_items[NEW_INDEX][item_id]" class="form-select new-item-select" required onchange="populateNewItemData(this, 'NEW_INDEX')">
                    <option value="">-- Cari Barang --</option>
                    @if(isset($masterItems))
                        @foreach($masterItems as $mItem)
                            @php
                                $altUoms = [];
                                if (isset($mItem->itemUoms) && count($mItem->itemUoms) > 0) {
                                    foreach ($mItem->itemUoms as $alt) {
                                        $altUoms[] = [
                                            'id'   => $alt->uom_id ?? $alt->id,
                                            'name' => $alt->uom_name,
                                            'conv' => (float) $alt->conversion_qty,
                                        ];
                                    }
                                }
                            @endphp
                            <option value="{{ $mItem->id }}"
                                data-name="{{ $mItem->name }}"
                                data-uom="{{ optional($mItem->uom)->name ?? $mItem->unit ?? '' }}"
                                data-uom-id="{{ $mItem->uom_id }}"
                                data-alt-uoms="{{ json_encode($altUoms) }}">
                                {{ $mItem->name }} ({{ $mItem->code }})
                            </option>
                        @endforeach
                    @endif
                </select>
                <input type="hidden" name="new_items[NEW_INDEX][vendor_id]" value="{{ $po->vendor_id }}">
            </div>
            <div class="gap-3 text-end d-flex align-items-center justify-content-end">
                <div>
                    <div class="mb-1 small text-muted fw-bold text-uppercase">Netto Item</div>
                    <h5 class="mb-0 text-primary fw-bolder"><span class="currency-label fs-6 text-muted me-1">{{ $po->currency }}</span><span class="subtotal-display">0.00</span></h5>
                    <input type="hidden" class="subtotal-input" value="0">
                </div>
                <button type="button" class="p-2 btn btn-outline-danger btn-sm rounded-circle" onclick="removeNewItemRow(this)"><i class="bi bi-trash-fill"></i></button>
            </div>
        </div>

        <div class="p-4 card-body">
            <div class="pb-4 mb-4 row g-3 border-bottom">
                <div class="col-md-7">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">
                            Nama Alternatif / Nama Barang di PO (Opsional)
                            <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle ms-1" style="font-size: 0.68rem;">Auto-Simpan Kamus Varian</span>
                        </label>
                        <input type="text"
                            name="new_items[NEW_INDEX][item_name_override]"
                            id="new_item_name_override_NEW_INDEX"
                            list="new_alias_list_NEW_INDEX"
                            class="form-control form-input-custom fw-bold text-primary"
                            placeholder="Pilih dari saran varian atau ketik nama alternatif baru...">
                        <datalist id="new_alias_list_NEW_INDEX"></datalist>
                        <div class="form-text text-muted" style="font-size: 0.72rem;" id="newAliasHint_NEW_INDEX">
                            Pilih barang master di atas untuk melihat daftar nama alternatif yang pernah dipakai.
                        </div>
                    </div>
                    <label class="form-label small fw-bold text-dark">Spesifikasi Detail</label>
                    <textarea name="new_items[NEW_INDEX][notes]" id="new_spec_NEW_INDEX" class="form-control new-ckeditor-spec"></textarea>

                    <div class="mt-4">
                        <label class="form-label small fw-bold text-dark">Remark (Opsional)</label>
                        <input type="text" name="new_items[NEW_INDEX][remark]" class="form-control form-input-custom" value="" placeholder="Ketik remark di sini...">
                    </div>
                </div>

                <div class="col-md-5">
                    <label class="form-label small fw-bold text-dark"><i class="bi bi-paperclip text-primary"></i> Dokumen Pendukung Item</label>
                    <div class="p-3 border rounded shadow-sm bg-light border-secondary-subtle">
                        <div id="fileListContainer_new_NEW_INDEX" class="gap-1 mb-2 d-flex flex-column"></div>
                        <div id="hiddenFileInputs_new_NEW_INDEX" style="display: none;"></div>
                        <button type="button" class="py-2 mb-3 bg-white btn btn-sm btn-outline-primary w-100 fw-bold" style="border-style: dashed; border-width: 2px;" onclick="triggerFilePicker('new_NEW_INDEX')">
                            <i class="bi bi-plus-lg me-1"></i> Tambah File Baru
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Qty &amp; Satuan <span class="text-danger">*</span></label>
                    <div class="mb-1 shadow-sm input-group-modern">
                        <input type="number" name="new_items[NEW_INDEX][qty]" class="text-center form-control fw-bolder qty-input text-primary" value="1" min="0.01" step="0.01" oninput="calculateRow(this)" required>
                    </div>
                    <select name="new_items[NEW_INDEX][uom_id]" id="new_uom_select_NEW_INDEX" class="shadow-sm form-select border-primary text-primary fw-bold uom-selector" onchange="updateRowUom(this, 'NEW_INDEX')">
                        <option value="">Satuan Dasar</option>
                    </select>
                    <input type="hidden" name="new_items[NEW_INDEX][uom]" id="uom-name-NEW_INDEX" value="">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Harga Satuan <span class="text-danger">*</span></label>
                    <div class="shadow-sm input-group-modern">
                        <span class="input-group-text currency-label">{{ $po->currency }}</span>
                        <input type="number" name="new_items[NEW_INDEX][unit_price]" class="form-control text-end fw-bold price-input" value="0" min="0" step="any" oninput="calculateRow(this)" required>
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Diskon per Item</label>
                    <div class="shadow-sm input-group-modern">
                        <select name="new_items[NEW_INDEX][discount_type]" class="text-center form-select fw-bold text-secondary disc-type" style="flex: 0 0 85px;" onchange="calculateRow(this)">
                            <option value="PERCENT">%</option>
                            <option value="FIXED" class="dynamic-currency-text">{{ $po->currency }}</option>
                        </select>
                        <input type="number" name="new_items[NEW_INDEX][discount_value]" class="form-control text-end fw-bold text-danger disc-val" value="0" min="0" step="any" oninput="calculateRow(this)">
                    </div>
                    <input type="hidden" name="new_items[NEW_INDEX][discount_amount]" class="disc-amt-hidden" value="0">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Pajak</label>
                    <div class="shadow-sm input-group-modern">
                        <select name="new_items[NEW_INDEX][tax_type]" class="text-center form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleTaxUI(this); calculateRow(this)">
                            <option value="PERCENT">%</option>
                            <option value="FIXED" class="dynamic-currency-text">{{ $po->currency }}</option>
                        </select>
                        <select name="new_items[NEW_INDEX][tax_id]" class="form-select text-end fw-bold text-info tax-master-select" onchange="applyMasterTax(this); calculateRow(this)">
                            <option value="" data-rate="0">- Tanpa Pajak -</option>
                            <option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                            @foreach($taxes as $tax)
                                <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}">{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>
                            @endforeach
                        </select>
                        <input type="number" name="new_items[NEW_INDEX][tax_value]" class="form-control text-end fw-bold text-info tax-val-input d-none" value="0" min="0" step="any" oninput="calculateRow(this)">
                        <input type="hidden" class="tax-type-hidden" value="PERCENT">
                    </div>
                    <input type="hidden" name="new_items[NEW_INDEX][tax_amount]" class="tax-amt-hidden" value="0">
                </div>
            </div>
        </div>
    </div>
</template>
@endif

@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>

<script>
    window.ITEM_ALIASES_MAP = @json($itemAliasesMap);

    var chargeIdx = 500;
    var discIdx = 500;
    var newItemIdx = 1000;
    var myEditors = {};

    function initCKEditor(selectorId) {
        var domElement = document.querySelector('#' + selectorId);
        if (domElement && !domElement.ckeditorInstance) {
            ClassicEditor.create(domElement, { toolbar: [ 'heading', '|', 'bold', 'italic', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo' ] })
                .then(function(editor) { myEditors[selectorId] = editor; domElement.ckeditorInstance = editor; })
                .catch(function(err) { console.error(err); });
        }
    }

    function openIntipPrModal(prItemId) {
        var modalEl = document.getElementById('modalIntipPr');
        if (!modalEl) return;
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        if (prItemId) {
            setTimeout(function() {
                var target = document.getElementById('modal-pr-item-' + prItemId);
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    target.classList.add('border', 'border-primary', 'border-2');
                    setTimeout(function() { target.classList.remove('border', 'border-primary', 'border-2'); }, 1800);
                }
            }, 250);
        }
    }

    function applyPrPriceFromModal(prItemId, price) {
        var card = $('.item-row[data-pr-item-id="' + prItemId + '"]').first();
        if (card.length) {
            var priceInput = card.find('.price-input');
            if (priceInput.length) {
                priceInput.val(parseFloat(price) || 0);
                calculateRow(priceInput[0]);
            }
        }

        var modalEl = document.getElementById('modalIntipPr');
        var modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) modalInstance.hide();

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Harga referensi PR berhasil diterapkan!',
            showConfirmButton: false,
            timer: 1800
        });
    }

    function updateShippingAddress(forceReset) {
        var select = document.getElementById('billToSelect');
        var textarea = document.getElementById('shippingAddressInput');
        var address = select.options[select.selectedIndex]?.getAttribute('data-address');
        if (address && (forceReset || textarea.value.trim() === '')) {
            textarea.value = address;
        }
    }

    function calculateDueDate() {
        var poDateVal = document.getElementById('poDateInput').value;
        var termSelect = document.getElementById('paymentTermSelect');
        var daysToAdd = parseInt(termSelect.options[termSelect.selectedIndex]?.getAttribute('data-days')) || 0;
        if (poDateVal && daysToAdd > 0) {
            var poDate = new Date(poDateVal);
            poDate.setDate(poDate.getDate() + daysToAdd);
            document.getElementById('dueDateInput').value = poDate.toISOString().split('T')[0];
        } else if (poDateVal) {
            document.getElementById('dueDateInput').value = poDateVal;
        }
    }

    function addChargeRow() {
        chargeIdx++;
        var templateHtml = document.getElementById('chargeRowTemplate').innerHTML;
        var finalHtml = templateHtml.split('INDEX').join(chargeIdx);
        document.getElementById('chargesContainer').insertAdjacentHTML('beforeend', finalHtml);
    }

    function addExtraDiscRow() {
        discIdx++;
        var templateHtml = document.getElementById('extraDiscRowTemplate').innerHTML;
        var finalHtml = templateHtml.split('INDEX').join(discIdx);
        document.getElementById('extraDiscContainer').insertAdjacentHTML('beforeend', finalHtml);
    }

    function removeRow(btn) { btn.closest('tr').remove(); calculateGrandTotal(); }

    function applyRounding(amount, mode) {
        var cleanAmount = Math.round(amount * 10000) / 10000;
        var selectEl    = document.getElementById('rounding_mode');
        var upStep      = parseFloat(selectEl && selectEl.dataset.upStep) || 1;
        var downStep    = parseFloat(selectEl && selectEl.dataset.downStep) || 1;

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

    function addNewItemRow() {
        newItemIdx++;
        var templateHtml = document.getElementById('newItemTemplate').innerHTML;
        var finalHtml = templateHtml.split('NEW_INDEX').join(newItemIdx);
        document.getElementById('itemsContainer').insertAdjacentHTML('beforeend', finalHtml);

        $('select[name="new_items[' + newItemIdx + '][item_id]"]').select2({ theme: 'bootstrap-5', width: '100%' });
        initCKEditor('new_spec_' + newItemIdx);
        updateCurrencySymbol();
        calculateGrandTotal();
    }

    function removeNewItemRow(btn) {
        btn.closest('.new-item-row').remove();
        calculateGrandTotal();
    }

    function removeExistingItemRow(btn) {
        var row = btn.closest('.item-row');
        row.querySelector('.is-deleted-flag').value = "1";
        row.querySelector('.qty-input').value = 0;
        row.querySelector('.price-input').value = 0;
        row.querySelector('.tax-val-input').value = 0;
        row.querySelector('.disc-val').value = 0;
        row.style.display = 'none';
        calculateRow(row.querySelector('.qty-input'));
    }

    function populateNewItemData(selectEl, index) {
        var selected = selectEl.options[selectEl.selectedIndex];

        if (!selected || !selected.value) {
            document.getElementById('new_uom_select_' + index).innerHTML = '<option value="">Satuan Dasar</option>';
            return;
        }

        var selectedItemId = selected.value;
        var baseUomName = selected.getAttribute('data-uom') || '';
        var baseUomId = selected.getAttribute('data-uom-id') || '';
        var rawItemName = selected.getAttribute('data-name') || '';
        var altUomsRaw = selected.getAttribute('data-alt-uoms') || '[]';

        document.getElementById('uom-name-' + index).value = baseUomName;

        var aliasList = document.getElementById('new_alias_list_' + index);
        var aliasHint = document.getElementById('newAliasHint_' + index);
        if (aliasList) {
            aliasList.innerHTML = '';
            var aliases = (window.ITEM_ALIASES_MAP && window.ITEM_ALIASES_MAP[selectedItemId]) || [];
            aliases.forEach(function(aliasName) {
                var opt = document.createElement('option');
                opt.value = aliasName;
                aliasList.appendChild(opt);
            });
            if (aliasHint) {
                aliasHint.innerHTML = aliases.length > 0
                    ? '<i class="bi bi-lightbulb-fill text-warning me-1"></i>Tersedia <strong>' + aliases.length + ' saran nama alternatif</strong> tersimpan. Klik kolom di atas untuk memilih atau ketik nama baru.'
                    : 'Belum ada nama alternatif tersimpan untuk barang ini. Ketik nama baru untuk menyimpannya otomatis.';
            }
        }

        var uomSelect = document.getElementById('new_uom_select_' + index);
        var baseLabel = baseUomName ? baseUomName + ' (Dasar)' : '- Satuan Dasar -';
        var optionsHtml = '<option value="' + baseUomId + '" data-name="' + baseUomName + '" data-conv="1">' + baseLabel + '</option>';

        try {
            var altUoms = JSON.parse(altUomsRaw);
            altUoms.forEach(function(alt, idx) {
                if (alt.conv !== 1) {
                    var safeAltVal = alt.id + " ".repeat(idx + 1);
                    optionsHtml += '<option value="' + safeAltVal + '" data-name="' + alt.name + ' (Isi: ' + alt.conv + ' ' + baseUomName + ')" data-conv="' + alt.conv + '">' + alt.name + ' (Isi: ' + alt.conv + ')</option>';
                }
            });
        } catch (e) {
            console.error("Gagal membaca kemasan alternatif", e);
        }

        uomSelect.innerHTML = optionsHtml;

        var overrideInput = document.getElementById('new_item_name_override_' + index);
        if (overrideInput) {
            overrideInput.value = rawItemName;
        }

        updateRowUom(uomSelect, index);
    }

    function updateRowUom(selectEl, index) {
        var selectedOption = selectEl.options[selectEl.selectedIndex];
        var newConvRate = parseFloat(selectedOption.getAttribute('data-conv')) || 1;
        var newUomName = selectedOption.getAttribute('data-name') || '';

        var uomNameInput = document.getElementById('uom-name-' + index);
        if (uomNameInput) uomNameInput.value = newUomName;

        var qtyInput = document.getElementById('qty-input-' + index);
        if (qtyInput) {
            var sisaBaseQty = parseFloat(qtyInput.getAttribute('data-base-remaining')) || 0;
            var helpText = document.getElementById('max-val-' + index);
            if (helpText && sisaBaseQty < 999999) {
                var newMaxVal = sisaBaseQty / newConvRate;
                qtyInput.max = newMaxVal;
                qtyInput.value = parseFloat(newMaxVal.toFixed(2));
                helpText.innerText = newMaxVal.toFixed(2);
            }
            selectEl.setAttribute('data-current-conv', newConvRate);
            calculateRow(qtyInput);
        } else {
            selectEl.setAttribute('data-current-conv', newConvRate);
            var rowQty = selectEl.closest('.item-row') && selectEl.closest('.item-row').querySelector('.qty-input');
            if (rowQty) calculateRow(rowQty);
        }
    }

    function triggerFilePicker(index) {
        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.name = 'po_items[' + index + '][attachments][]';
        fileInput.multiple = true;
        fileInput.accept = '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx';

        fileInput.onchange = function() {
            if (this.files.length > 0) {
                var hiddenContainer = document.getElementById('hiddenFileInputs_' + index);
                var listContainer = document.getElementById('fileListContainer_' + index);
                var inputId = 'fileInput_' + Date.now() + Math.random().toString(36).substr(2, 5);

                this.id = inputId;
                hiddenContainer.appendChild(this);

                Array.from(this.files).forEach(function(file, fileIndex) {
                    var pillId = 'pill_' + inputId + '_' + fileIndex;
                    var pillHTML = '<div id="' + pillId + '" class="p-1 mt-1 bg-white border shadow-sm file-pill d-flex align-items-center justify-content-between rounded-3">' +
                        '<div class="overflow-hidden d-flex align-items-center">' +
                            '<div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex justify-content-center align-items-center me-2" style="width: 25px; height: 25px; font-size: 0.7rem;"><i class="bi bi-file-earmark-text-fill"></i></div>' +
                            '<div class="text-truncate"><div class="fw-bold text-dark text-truncate" style="max-width: 100px; font-size: 0.65rem;" title="' + file.name + '">' + file.name + '</div></div>' +
                        '</div>' +
                        '<button type="button" class="p-0 btn btn-link text-danger ms-1" onclick="removeSpecificFile(\'' + inputId + '\', ' + fileIndex + ', \'' + pillId + '\')" title="Hapus File"><i class="bi bi-x-circle-fill"></i></button>' +
                    '</div>';
                    listContainer.insertAdjacentHTML('beforeend', pillHTML);
                });
            }
        };
        fileInput.click();
    }

    function removeSpecificFile(inputId, fileIndexToRemove, pillId) {
        var inputEle = document.getElementById(inputId);
        if (inputEle) {
            var dt = new DataTransfer();
            var files = inputEle.files;
            for (var i = 0; i < files.length; i++) {
                if (i !== fileIndexToRemove) dt.items.add(files[i]);
            }
            inputEle.files = dt.files;
            if (inputEle.files.length === 0) inputEle.remove();
        }
        var pill = document.getElementById(pillId);
        pill.style.opacity = '0';
        setTimeout(function() { pill.remove(); }, 200);
    }

    function calculateRow(el) {
        var row = el.closest('.item-row');
        var qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        var price = parseFloat(row.querySelector('.price-input').value) || 0;
        var gross = qty * price;

        var discType = row.querySelector('.disc-type').value;
        var discVal = parseFloat(row.querySelector('.disc-val').value) || 0;
        var discAmt = (discType === 'PERCENT') ? (gross * discVal / 100) : discVal;
        row.querySelector('.disc-amt-hidden').value = discAmt;

        var dpp = gross - discAmt;

        var taxTypeHidden = row.querySelector('.tax-type-hidden');
        var taxType = taxTypeHidden ? taxTypeHidden.value : (row.querySelector('.tax-type-select') ? row.querySelector('.tax-type-select').value : 'NONE');
        var taxVal = parseFloat(row.querySelector('.tax-val-input').value) || 0;
        var taxAmt = 0;

        if (taxType === 'PERCENT') {
            taxAmt = dpp * taxVal / 100;
        } else if (taxType === 'FIXED') {
            taxAmt = taxVal;
        }
        row.querySelector('.tax-amt-hidden').value = taxAmt;

        var subtotal = dpp + taxAmt;
        row.querySelector('.subtotal-input').value = subtotal;
        row.querySelector('.subtotal-display').innerText = formatCurrency(subtotal);
        calculateGrandTotal();
    }

    function calculateGrandTotal() {
        var totalGross = 0;
        var totalItemDisc = 0;
        var totalTax = 0;
        var roundingMode = document.getElementById('rounding_mode') ? document.getElementById('rounding_mode').value : 'none';

        document.querySelectorAll('.item-row').forEach(function(row) {
            var isDeletedFlag = row.querySelector('.is-deleted-flag');
            if (!isDeletedFlag || isDeletedFlag.value === "0") {
                var gross = (parseFloat(row.querySelector('.qty-input').value) || 0) * (parseFloat(row.querySelector('.price-input').value) || 0);
                var itemDisc = parseFloat(row.querySelector('.disc-amt-hidden').value) || 0;
                var itemTax = parseFloat(row.querySelector('.tax-amt-hidden').value) || 0;

                totalGross += gross;
                totalItemDisc += itemDisc;
                totalTax += itemTax;
            }
        });

        var totalCharges = 0;
        document.querySelectorAll('.charge-input').forEach(function(i) { totalCharges += parseFloat(i.value) || 0; });
        var totalExtraDisc = 0;
        document.querySelectorAll('.extradisc-input').forEach(function(i) { totalExtraDisc += parseFloat(i.value) || 0; });

        var dpp = totalGross - totalItemDisc;

        var globalDiscType = document.getElementById('globalDiscType').value;
        var globalDiscVal = parseFloat(document.getElementById('globalDiscValue').value) || 0;
        var globalDiscAmt = (globalDiscType === 'PERCENT') ? (dpp * globalDiscVal / 100) : globalDiscVal;

        var hiddenDiscTotal = document.getElementById('globalDiscAmountHidden');
        if (hiddenDiscTotal) hiddenDiscTotal.value = globalDiscAmt;

        var dppAfterGlobalDisc = dpp - globalDiscAmt;

        var globalTaxTypeHidden = document.getElementById('globalTaxTypeHidden');
        var globalTaxType = globalTaxTypeHidden ? globalTaxTypeHidden.value : 'NONE';
        var globalTaxVal = parseFloat(document.getElementById('globalTaxValue').value) || 0;
        var globalTaxAmt = 0;

        if (globalTaxType === 'PERCENT') {
            globalTaxAmt = dppAfterGlobalDisc * globalTaxVal / 100;
        } else if (globalTaxType === 'FIXED') {
            globalTaxAmt = globalTaxVal;
        }

        var hiddenTaxTotal = document.getElementById('globalTaxAmountHidden');
        if (hiddenTaxTotal) hiddenTaxTotal.value = globalTaxAmt;

        var rawGrandTotal = Math.round(Math.max(0, dppAfterGlobalDisc + totalTax + globalTaxAmt + totalCharges - totalExtraDisc) * 100) / 100;
        var grandTotal = rawGrandTotal > 0 ? Math.max(0, applyRounding(rawGrandTotal, roundingMode)) : 0;
        var roundingDiff = Math.round((grandTotal - rawGrandTotal) * 100) / 100;

        document.getElementById('lblSubtotal').innerText = formatCurrency(totalGross);
        document.getElementById('lblTotalItemDisc').innerText = "-" + formatCurrency(totalItemDisc);
        document.getElementById('lblDpp').innerText = formatCurrency(dpp);
        document.getElementById('lblGlobalDisc').innerText = "-" + formatCurrency(globalDiscAmt);
        document.getElementById('lblTax').innerText = "+" + formatCurrency(totalTax + globalTaxAmt);
        document.getElementById('lblCharges').innerText = "+" + formatCurrency(totalCharges);
        document.getElementById('lblExtraDisc').innerText = "-" + formatCurrency(totalExtraDisc);
        document.getElementById('lblRawTotal').innerText = formatCurrency(rawGrandTotal);

        var diffPrefix = roundingDiff > 0 ? '+' : '';
        document.getElementById('lblRoundingDiff').innerText = diffPrefix + formatCurrency(roundingDiff);
        document.getElementById('lblGrandTotal').innerText = formatCurrency(grandTotal);
    }

    function formatCurrency(amount) {
        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(amount);
    }

    function updateCurrencySymbol() {
        var currencySelect = document.getElementById('currencySelect');
        if (!currencySelect) return;
        var currency = currencySelect.value;
        document.querySelectorAll('.currency-label').forEach(function(el) { el.innerText = currency; });
        document.querySelectorAll('.dynamic-currency-text').forEach(function(opt) { opt.innerText = currency; });
    }

    function toggleTaxUI(typeSelect, isInit) {
        if (typeof isInit === 'undefined') { isInit = false; }
        var container = typeSelect.closest('.input-group-modern');
        if (!container) return;

        var masterSelect = container.querySelector('.tax-master-select');
        var valInput = container.querySelector('.tax-val-input');
        var typeHidden = container.querySelector('.tax-type-hidden');

        if (!masterSelect || !valInput) return;

        var selectedOpt = typeSelect.options[typeSelect.selectedIndex];
        var type = selectedOpt.value;

        if (typeHidden) typeHidden.value = type;

        if (type === 'PERCENT') {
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
        var container = masterSelect.closest('.input-group-modern');
        var valInput = container.querySelector('.tax-val-input');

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
        $('.select2-init').select2({ theme: 'bootstrap-5', width: '100%' });
        document.querySelectorAll('.ckeditor-spec').forEach(function(ta) { initCKEditor(ta.id); });
        updateCurrencySymbol();
        document.querySelectorAll('.tax-type-select').forEach(function(el) { toggleTaxUI(el, true); });
        document.querySelectorAll('.item-row').forEach(function(row) { calculateRow(row.querySelector('.qty-input')); });
        calculateGrandTotal();
    });

    document.getElementById('poForm').addEventListener('submit', function(e) {
        e.preventDefault();
        var form = this;

        for (var editorId in myEditors) {
            if (myEditors[editorId]) myEditors[editorId].updateSourceElement();
        }

        if (!this.checkValidity()) {
            var invalidElements = this.querySelectorAll(':invalid');
            if (invalidElements.length > 0) {
                var firstInvalid = invalidElements[0];
                invalidElements.forEach(function(el) {
                    el.classList.add('is-invalid');
                    el.addEventListener('input', function() { this.classList.remove('is-invalid'); }, {once: true});
                    el.addEventListener('change', function() { this.classList.remove('is-invalid'); }, {once: true});
                });

                Swal.fire({
                    title: 'Data Belum Lengkap!',
                    text: 'Ada kolom wajib yang belum diisi.',
                    icon: 'error',
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Oke, Saya Perbaiki'
                }).then(function() {
                    firstInvalid.scrollIntoView({behavior: 'smooth', block: 'center'});
                    firstInvalid.focus();
                });
            }
            return;
        }

        var prItemTotals = {};
        var isValidSisa = true;
        var errorMessage = '';

        document.querySelectorAll('.item-row').forEach(function(row) {
            var isDeletedFlag = row.querySelector('.is-deleted-flag');
            if (isDeletedFlag && isDeletedFlag.value === "1") return;

            var prItemIdInput = row.querySelector('input[name$="[pr_item_id]"]');
            if (prItemIdInput && prItemIdInput.value !== "") {
                var prItemId = prItemIdInput.value;
                var itemName = row.querySelector('.fw-bolder.text-dark') ? row.querySelector('.fw-bolder.text-dark').innerText : 'Item Baru';
                var qtyInput = row.querySelector('.qty-input');
                var uomSelect = row.querySelector('.uom-selector');

                var qty = parseFloat(qtyInput.value) || 0;
                var convRate = parseFloat(uomSelect.getAttribute('data-current-conv')) || 1;
                var baseRemaining = parseFloat(qtyInput.getAttribute('data-base-remaining')) || 0;

                var baseQtyOrdered = qty * convRate;

                if (!prItemTotals[prItemId]) {
                    prItemTotals[prItemId] = { total: 0, max: baseRemaining, name: itemName };
                }
                prItemTotals[prItemId].total += baseQtyOrdered;
            }
        });

        for (var prItemId in prItemTotals) {
            var data = prItemTotals[prItemId];
            if (data.max < 999999 && parseFloat(data.total.toFixed(4)) > parseFloat(data.max.toFixed(4))) {
                isValidSisa = false;
                errorMessage += 'Barang <b>' + data.name + '</b> melebihi sisa jatah PR!<br><small>Total Input Anda: ' + data.total + ' (Eceran) <br>Jatah Tersedia: Hanya ' + data.max + ' (Eceran)</small><br><br>';
            }
        }

        if (!isValidSisa) {
            $('input[type="file"]').prop('disabled', false);
            Swal.fire({
                title: 'Kuantitas Melebihi PR!',
                html: errorMessage + '<span class="text-danger fw-bold" style="font-size:0.85rem;">Silakan kurangi angka pada item tersebut.</span>',
                icon: 'error',
                confirmButtonColor: '#dc3545',
                confirmButtonText: 'Oke, Saya Revisi'
            });
            return;
        }

        $('input[type="file"]').each(function() {
            if ($(this).val() === '') $(this).prop('disabled', true);
        });

        Swal.fire({
            title: 'Simpan Perubahan?',
            text: "Perubahan akan disimpan permanen.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, Simpan!'
        }).then(function(result) {
            if (result.isConfirmed) {
                let submitBtn = $(form).find('button[type="submit"], #btnSubmitForm, #btn-submit-main');
                submitBtn.data('original-html', submitBtn.html());
                submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span> Menyimpan...');

                form.submit();
            } else {
                $('input[type="file"]').prop('disabled', false);
            }
        });
    });
</script>
@endpush
