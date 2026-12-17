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
    .ck-editor__editable_inline { min-height: 100px; font-size: 0.85rem; }
    input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
</style>
@endpush


@section('content')
@php
    // 1. Peta Nama Alternatif / Varian Barang
    $itemAliasesMap = [];
    if (isset($masterItems)) {
        foreach ($masterItems as $mItem) {
            $itemAliasesMap[$mItem->id] = $mItem->aliases ? $mItem->aliases->pluck('alias_name')->toArray() : [];
        }
    }

    // 2. Mata Uang Default Dinamis dari Master Table `currencies` (Tanpa Hardcode IDR)
    $defaultCurrencyObj  = $currencies->firstWhere('is_default', true) ?? $currencies->first();
    $defaultCurrencyCode = strtoupper((string) old('currency', optional($defaultCurrencyObj)->code ?? ''));

    // 3. Konfigurasi Pembulatan dari Controller `$roundingConfig` (Fallback ke RoundingService)
    $serviceCfg = $roundingConfig ?? \App\Services\RoundingService::getConfig();

    $rawDefault  = $serviceCfg['default_mode'] ?? 'none';
    $defaultMode = strtolower(trim((string) $rawDefault));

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

    $rConfig = [
        'default_mode' => $normalizedMode,
        'up_step'      => max(0.01, (float) ($serviceCfg['up_step'] ?? 1)),
        'down_step'    => max(0.01, (float) ($serviceCfg['down_step'] ?? 1)),
    ];

    $activeRoundingMode = strtolower(trim((string) old('rounding_mode', $rConfig['default_mode'])));
    $upStepFormatted    = fmod($rConfig['up_step'], 1) == 0 ? number_format($rConfig['up_step'], 0, ',', '.') : number_format($rConfig['up_step'], 2, ',', '.');
    $downStepFormatted  = fmod($rConfig['down_step'], 1) == 0 ? number_format($rConfig['down_step'], 0, ',', '.') : number_format($rConfig['down_step'], 2, ',', '.');
@endphp

<form action="{{ route('po.store_direct') }}" method="POST" id="poForm" enctype="multipart/form-data" novalidate>
    @csrf

    <div class="pb-3 mb-4 d-flex justify-content-between align-items-center border-bottom">
        <div>
            <h4 class="mb-1 fw-bolder text-dark"><i class="bi bi-cart-plus me-2 text-primary"></i> Buat PO Langsung (Direct PO)</h4>
            <div class="text-muted small">Penerbitan dokumen Purchase Order tanpa referensi Purchase Request.</div>
        </div>
        <div class="gap-2 d-flex">
            <a href="{{ route('po.index') }}" class="px-4 border btn btn-light fw-bold rounded-pill"><i class="bi bi-x-lg me-1"></i> Batal</a>
            <button type="submit" id="btnSubmitPo" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill"><i class="bi bi-send-check me-1"></i> Terbitkan PO</button>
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
        {{-- AREA KIRI (FORM UTAMA) --}}
        <div class="col-xl-8 col-lg-7">

            {{-- 1. INFORMASI VENDOR & PENAGIHAN --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white card-header border-bottom d-flex align-items-center">
                    <div class="p-2 bg-primary bg-opacity-10 text-primary rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;">
                        <i class="bi bi-shop"></i>
                    </div>
                    <h6 class="mb-0 fw-bold">Informasi Vendor &amp; Penagihan</h6>
                </div>
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Pilih Vendor <span class="text-danger">*</span></label>
                            <select name="vendor_id" class="form-select select2-init" required>
                                <option value="">-- Pilih Vendor --</option>
                                @foreach($vendors as $v)
                                    <option value="{{ $v->id }}" {{ old('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Nama Toko Spesifik (Opsional)</label>
                            <input type="text" name="vendor_sub_name" class="form-control form-input-custom" value="{{ old('vendor_sub_name') }}" placeholder="Contoh: Vortexindo.Computer (Jika beli di Tokopedia)">
                            <small class="text-muted" style="font-size: 0.72rem;">Gunakan ini jika Anda memilih vendor berupa Marketplace.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Tagihan Ke (Bill To) <span class="text-danger">*</span></label>
                            <select name="billing_company_id" id="billToSelect" class="form-select select2-init" required onchange="updateShippingAddress()">
                                <option value="">-- Pilih PT --</option>
                                @foreach($companies as $c)
                                    <option value="{{ $c->id }}" data-address="{{ $c->address ?? '' }}" {{ old('billing_company_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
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
                            <label class="mb-1 form-label small fw-bold text-dark">Lokasi Pengiriman (Ship To) <span class="text-danger">*</span></label>
                            <textarea name="shipping_address" id="shippingAddressInput" rows="2" class="form-control form-input-custom bg-light" required>{{ old('shipping_address', $defaultShippingAddress) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. DETAIL PESANAN BARANG --}}
            <div class="mt-4 mb-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bolder text-dark"><i class="bi bi-box-seam me-2 text-primary"></i>Daftar Barang Pesanan</h5>
                <button type="button" class="px-3 shadow-sm btn btn-sm btn-primary fw-bold rounded-pill" onclick="addItemRow()"><i class="bi bi-plus-lg me-1"></i>Tambah Barang</button>
            </div>

            <div id="itemsContainer"></div>

            <div class="text-center" id="emptyStateBox">
                <div class="py-5 border border-dashed rounded-4 bg-light border-secondary-subtle">
                    <i class="opacity-50 bi bi-basket text-secondary" style="font-size: 3rem;"></i>
                    <p class="mt-2 mb-0 text-muted fw-bold">Belum ada barang yang ditambahkan.</p>
                    <p class="mb-3 small text-muted">Klik tombol di bawah untuk mulai menambahkan barang pesanan.</p>
                    <button type="button" class="px-4 btn btn-outline-primary btn-sm fw-bold rounded-pill" onclick="addItemRow()">
                        <i class="bi bi-plus-circle me-1"></i> Tambah Barang Pertama
                    </button>
                </div>
            </div>

            {{-- 3. BIAYA LAIN & POTONGAN LAIN --}}
            <div class="mt-4 mb-4 row g-4">
                <div class="col-md-6">
                    <div class="border-0 shadow-sm card rounded-4 h-100">
                        <div class="py-3 bg-white card-header d-flex justify-content-between align-items-center border-bottom">
                            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-truck text-success me-2"></i>Biaya Tambahan (+)</h6>
                            <button type="button" class="border btn btn-sm btn-light text-primary rounded-pill fw-bold" onclick="addChargeRow()"><i class="bi bi-plus-lg"></i> Baris</button>
                        </div>
                        <div class="p-3 card-body bg-light rounded-bottom-4">
                            <table class="table mb-0 table-borderless table-sm"><tbody id="chargesContainer"></tbody></table>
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
                            <table class="table mb-0 table-borderless table-sm"><tbody id="extraDiscContainer"></tbody></table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 4. CATATAN & LAMPIRAN HEADER --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="p-4 card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-file-text me-2 text-primary"></i>Catatan Internal / Pesan Utama PO</label>
                            <textarea name="notes" class="form-control form-input-custom bg-light" rows="3" placeholder="Tulis instruksi pengiriman umum, referensi, dll di sini...">{{ old('notes') }}</textarea>
                        </div>
                        <div class="col-md-6 border-start ps-md-4">
                            <label class="form-label fw-bold text-dark"><i class="bi bi-cloud-upload me-1 text-primary"></i>Upload Dokumen Header PO</label>
                            <div class="mt-1 mb-2 form-text text-muted" style="font-size: 0.75rem;">Opsional: Lampirkan dokumen global seperti Kontrak Kerja atau Penawaran Vendor.</div>
                            <input type="file" name="header_attachments[]" class="form-control form-control-sm border-secondary-subtle" multiple accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.doc,.docx">
                        </div>
                    </div>
                </div>
            </div>

            {{-- 5. WORKFLOW KHUSUS --}}
            <div class="mb-4 border-0 border-4 shadow-sm card rounded-4 border-start border-warning">
                <div class="py-3 bg-white card-header border-bottom d-flex align-items-center">
                    <div class="p-2 bg-warning bg-opacity-10 text-warning rounded-circle me-3 d-flex align-items-center justify-content-center" style="width: 35px; height: 35px;"><i class="bi bi-diagram-3-fill"></i></div>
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

        {{-- AREA KANAN (RINGKASAN) --}}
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
                    {{-- Diskon Global --}}
                    <div class="p-3 mb-3 border bg-light rounded-3 border-warning-subtle">
                        <label class="mb-2 form-label small fw-bold text-dark"><i class="bi bi-tags-fill me-1 text-danger"></i> Diskon Global</label>
                        <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                            <select name="global_discount_type" id="globalDiscType" class="px-1 text-center bg-white border-0 form-select fw-bold tax-type-select" style="flex: 0 0 85px;" onchange="calculateGrandTotal()">
                                <option value="PERCENT">%</option>
                                <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                            </select>
                            <input type="number" name="global_discount_value" id="globalDiscValue" class="px-2 border-0 form-control text-end fw-bold text-danger" value="{{ old('global_discount_value', 0) }}" min="0" step="any" oninput="calculateGrandTotal()">
                        </div>
                    </div>

                    {{-- Pajak Global (Dinamis dari Master Tabel taxes) --}}
                    <div class="p-3 mb-4 border bg-light rounded-3 border-primary-subtle">
                        <label class="mb-2 form-label small fw-bold text-dark"><i class="bi bi-bank me-1 text-primary"></i> Pajak Global</label>
                        <div class="mb-1 overflow-hidden border shadow-sm input-group input-group-sm rounded-2 input-group-modern">
                            <select name="global_tax_type" id="globalTaxType" class="px-1 text-center bg-white border-0 form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleGlobalTaxUI(this); calculateGrandTotal()">
                                <option value="PERCENT">%</option>
                                <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                            </select>
                            <select class="bg-white border-0 form-select text-end fw-bold text-info" id="globalTaxMasterSelect" onchange="applyGlobalMasterTax(this); calculateGrandTotal()">
                                <option value="" data-rate="0">- Tanpa Pajak -</option>
                                <option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                                @foreach($taxes as $tax)
                                    <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}">{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>
                                @endforeach
                            </select>
                            <input type="number" name="global_tax_value" id="globalTaxValue" class="px-2 border-0 form-control text-end fw-bold text-primary d-none" value="{{ old('global_tax_value', 0) }}" min="0" step="any" oninput="calculateGrandTotal()">
                        </div>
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

                    {{-- Rincian Kalkulasi --}}
                    <h6 class="pb-2 mb-3 fw-bold text-dark border-bottom">Rincian Kalkulasi</h6>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Bruto</span><span class="fw-bold text-dark" id="lblSubtotal">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger"><span>Total Diskon Item (-)</span><span class="fw-bold" id="lblTotalItemDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-primary fw-bolder"><span>DPP (Dasar Pajak)</span><span id="lblDpp">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger fw-bolder"><span>Diskon Global (-)</span><span id="lblGlobalDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Pajak (+)</span><span class="fw-bold text-dark" id="lblTax">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-success"><span>Biaya Tambahan (+)</span><span class="fw-bold" id="lblCharges">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-danger"><span>Potongan Voucher (-)</span><span class="fw-bold" id="lblExtraDisc">0</span></div>
                    <div class="mb-2 d-flex justify-content-between small text-muted"><span>Total Sebelum Pembulatan</span><span class="fw-semibold" id="lblRawTotal">0</span></div>
                    <div class="pb-3 mb-4 d-flex justify-content-between small text-primary border-bottom"><span>Selisih Pembulatan</span><span class="fw-bold" id="lblRoundingDiff">0</span></div>

                    {{-- TANGGAL & TERMIN --}}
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

{{-- DATALIST --}}
<datalist id="chargeTypeList">@foreach($chargeTypes as $type) <option value="{{ $type->name }}"></option> @endforeach</datalist>
<datalist id="discountTypeList">@foreach($discountTypes as $type) <option value="{{ $type->name }}"></option> @endforeach</datalist>

{{-- MASTER ITEM LIST (UNTUK DROPDOWN CLONE) --}}
<div id="masterItemSelectTemplate" class="d-none">
    <select class="form-select select2-item item-select" required onchange="onItemSelect(this, 'INDEX')">
        <option value="">-- Pilih Barang Master --</option>
        @foreach($masterItems as $m)
            @php
                $baseUomName = '';
                if ($m->uom_id && $m->uom) {
                    $baseUomName = $m->uom->name ?? $m->uom->uom_name ?? '';
                } elseif (!empty($m->unit)) {
                    $baseUomName = $m->unit;
                }
            @endphp
            <option value="{{ $m->id }}" data-base-uom="{{ $baseUomName }}" data-uoms="{{ json_encode($m->itemUoms ?? []) }}">
                {{ $m->code }} - {{ $m->name }}
            </option>
        @endforeach
    </select>
</div>

<template id="chargeRowTemplate">
    <tr class="charge-row border-bottom">
        <td width="60%" class="p-1 pb-2"><input type="text" name="charges[INDEX][charge_type_id]" class="form-control form-input-custom" list="chargeTypeList" placeholder="Ketik Biaya..." required></td>
        <td width="30%" class="p-1 pb-2"><input type="number" name="charges[INDEX][amount]" class="form-control form-input-custom text-end fw-bold text-success charge-input" placeholder="0" min="0" step="any" oninput="calculateGrandTotal()" required></td>
        <td width="10%" class="p-1 pb-2 text-center"><button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button></td>
    </tr>
</template>

<template id="extraDiscRowTemplate">
    <tr class="extradisc-row border-bottom">
        <td width="60%" class="p-1 pb-2"><input type="text" name="extra_discounts[INDEX][discount_type_id]" class="form-control form-input-custom" list="discountTypeList" placeholder="Ketik Voucher..." required></td>
        <td width="30%" class="p-1 pb-2"><input type="number" name="extra_discounts[INDEX][amount]" class="form-control form-input-custom text-end fw-bold text-danger extradisc-input" placeholder="0" min="0" step="any" oninput="calculateGrandTotal()" required></td>
        <td width="10%" class="p-1 pb-2 text-center"><button type="button" class="p-0 mt-1 btn text-danger" onclick="removeRow(this)"><i class="bi bi-trash-fill fs-5"></i></button></td>
    </tr>
</template>

{{-- TEMPLATE ITEM ROW --}}
<template id="itemRowTemplate">
    <div class="mb-4 border-0 shadow-sm card item-row" style="border-radius: 12px; overflow: hidden;" id="itemCard_INDEX">
        <div class="px-4 py-3 card-header bg-light border-bottom d-flex justify-content-between align-items-center">
            <div class="w-50" id="selectContainer_INDEX">
                <!-- Select2 akan disuntikkan ke sini -->
            </div>
            <div class="text-end d-flex align-items-center">
                <div class="me-4">
                    <div class="mb-1 small text-muted fw-bold text-uppercase">Netto Item</div>
                    <h5 class="mb-0 fw-bolder text-primary"><span class="currency-label fs-6 text-muted me-1">{{ $defaultCurrencyCode }}</span><span class="subtotal-display">0</span></h5>
                    <input type="hidden" class="subtotal-input" value="0">
                </div>
                <button type="button" class="p-0 border-0 btn btn-link text-danger" onclick="removeRow(this)" title="Hapus Barang"><i class="bi bi-trash-fill fs-4"></i></button>
            </div>
        </div>
        <div class="p-4 card-body">
            <div class="pb-4 mb-4 row g-3 border-bottom">
                <div class="col-md-7">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">
                            Nama Alternatif / Nama Barang di PO (Custom)
                            <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle ms-1" style="font-size: 0.68rem;">Auto-Simpan Kamus Varian</span>
                        </label>
                        <input type="text"
                               name="po_items[INDEX][item_name_override]"
                               id="name_override_INDEX"
                               list="alias_list_INDEX"
                               class="form-control form-input-custom fw-bold text-primary"
                               placeholder="Pilih dari saran varian atau ketik nama alternatif baru...">
                        <datalist id="alias_list_INDEX"></datalist>
                        <div class="form-text text-muted" style="font-size: 0.72rem;" id="aliasHint_INDEX">
                            Pilih barang master di atas untuk melihat daftar nama alternatif yang pernah dipakai.
                        </div>
                    </div>
                    <label class="form-label small fw-bold text-dark">Spesifikasi Detail (Catatan)</label>
                    <textarea name="po_items[INDEX][notes]" class="form-control form-input-custom" rows="3" placeholder="Ketik catatan spek..."></textarea>

                    <div class="mt-3">
                        <label class="form-label small fw-bold text-dark">Remark (Opsional)</label>
                        <input type="text" name="po_items[INDEX][remark]" class="form-control form-input-custom" placeholder="Ketik remark di sini...">
                    </div>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-dark"><i class="bi bi-paperclip text-primary"></i> Dokumen Pendukung Item</label>
                    <div class="p-3 border rounded shadow-sm bg-light border-secondary-subtle">
                        <div id="fileListContainer_INDEX" class="gap-1 mb-2 d-flex flex-column"></div>
                        <div id="hiddenFileInputs_INDEX" style="display: none;"></div>
                        <button type="button" class="py-2 bg-white btn btn-sm btn-outline-primary w-100 fw-bold" style="border-style: dashed; border-width: 2px;" onclick="triggerFilePicker('INDEX')">
                            <i class="bi bi-plus-lg me-1"></i> Upload File
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Qty &amp; Satuan <span class="text-danger">*</span></label>
                    <div class="mb-1 shadow-sm input-group-modern">
                        <input type="number" name="po_items[INDEX][qty]" class="text-center form-control fw-bolder qty-input text-primary" value="1" min="0.01" step="0.01" oninput="calculateRow(this)" required>
                    </div>
                    <select name="po_items[INDEX][uom_id]" id="uomSelect_INDEX" class="shadow-sm form-select border-primary text-primary fw-bold uom-selector" onchange="updateUomName(this, 'INDEX')">
                        <option value="">- Pilih Barang Dulu -</option>
                    </select>
                    <input type="hidden" name="po_items[INDEX][uom]" id="uomName_INDEX" value="">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Harga Satuan <span class="text-danger">*</span></label>
                    <div class="shadow-sm input-group-modern">
                        <span class="input-group-text currency-label">{{ $defaultCurrencyCode }}</span>
                        <input type="number" name="po_items[INDEX][unit_price]" class="form-control text-end fw-bold price-input" value="0" min="0" step="any" oninput="calculateRow(this)" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Diskon per Item</label>
                    <div class="shadow-sm input-group-modern">
                        <select name="po_items[INDEX][discount_type]" class="text-center form-select fw-bold text-secondary disc-type" style="flex: 0 0 85px;" onchange="calculateRow(this)">
                            <option value="PERCENT">%</option>
                            <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                        </select>
                        <input type="number" name="po_items[INDEX][discount_value]" class="form-control text-end fw-bold text-danger disc-val" value="0" min="0" step="any" oninput="calculateRow(this)">
                    </div>
                    <input type="hidden" name="po_items[INDEX][discount_amount]" class="disc-amt-hidden" value="0">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-dark">Pajak</label>
                    <div class="shadow-sm input-group-modern">
                        <select name="po_items[INDEX][tax_type]" class="text-center form-select fw-bold text-secondary tax-type-select" style="flex: 0 0 85px;" onchange="toggleItemTaxUI(this); calculateRow(this)">
                            <option value="PERCENT">%</option>
                            <option value="FIXED" class="dynamic-currency-text">{{ $defaultCurrencyCode }}</option>
                        </select>
                        <select name="po_items[INDEX][tax_id]" class="form-select text-end fw-bold text-info tax-master-select" onchange="applyItemMasterTax(this); calculateRow(this)">
                            <option value="" data-rate="0">- Tanpa -</option>
                            <option value="MANUAL_PERCENT" data-rate="0">Mnl(%)</option>
                            @foreach($taxes as $tax)
                                <option value="{{ $tax->id }}" data-rate="{{ (float) $tax->percent }}">{{ $tax->name }} ({{ (float) $tax->percent }}%)</option>
                            @endforeach
                        </select>
                        <input type="number" name="po_items[INDEX][tax_value]" class="form-control text-end fw-bold text-info tax-val-input d-none" value="0" min="0" step="any" oninput="calculateRow(this)">
                    </div>
                    <input type="hidden" name="po_items[INDEX][tax_amount]" class="tax-amt-hidden" value="0">
                </div>
            </div>
        </div>
    </div>
</template>

@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    window.ITEM_ALIASES_MAP = @json($itemAliasesMap);

    let itemIdx = 0;
    let chargeIdx = 100;
    let discIdx = 100;

    $(document).ready(function() {
        $('.select2-init').select2({ theme: 'bootstrap-5', width: '100%' });
        updateCurrencySymbol();
        calculateDueDate();
        calculateGrandTotal();
    });

    // Hapus penanda merah otomatis saat user memperbaiki input
    $(document).on('input change', 'input, select, textarea', function () {
        this.classList.remove('is-invalid');
    });

    function updateCurrencySymbol() {
        let currency = document.getElementById('currencySelect').value;
        document.querySelectorAll('.currency-label').forEach(el => el.innerText = currency);
        document.querySelectorAll('.dynamic-currency-text').forEach(opt => opt.innerText = currency);
    }

    function updateShippingAddress() {
        var select = document.getElementById('billToSelect');
        var address = select.options[select.selectedIndex]?.getAttribute('data-address');
        if (address) document.getElementById('shippingAddressInput').value = address;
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

    function removeRow(btn) {
        btn.closest('tr, .item-row').remove();
        calculateGrandTotal();
        if (document.querySelectorAll('.item-row').length === 0) {
            document.getElementById('emptyStateBox').style.display = 'block';
        }
    }

    // ==========================================
    // FUNGSI PEMBULATAN DINAMIS (SINKRON DENGAN RoundingService)
    // ==========================================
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

    // ==========================================
    // LOGIKA ITEM DINAMIS (DIRECT PO)
    // ==========================================
    function addItemRow() {
        document.getElementById('emptyStateBox').style.display = 'none';
        itemIdx++;

        let template = document.getElementById('itemRowTemplate').innerHTML.replace(/INDEX/g, itemIdx);
        document.getElementById('itemsContainer').insertAdjacentHTML('beforeend', template);

        let selectHtml = document.getElementById('masterItemSelectTemplate').innerHTML.replace(/INDEX/g, itemIdx);
        selectHtml = selectHtml.replace('class="form-select', `name="po_items[${itemIdx}][item_id]" class="form-select`);

        document.getElementById('selectContainer_' + itemIdx).innerHTML = selectHtml;
        $('#selectContainer_' + itemIdx + ' .select2-item').select2({ theme: 'bootstrap-5', width: '100%' });

        updateCurrencySymbol();
    }

    function onItemSelect(selectObj, index) {
        let selectedOption = selectObj.options[selectObj.selectedIndex];
        let selectedItemId = selectObj.value;
        let baseUom = selectedOption.getAttribute('data-base-uom') || '';
        let uomsJson = selectedOption.getAttribute('data-uoms');

        let itemNameRaw = selectedOption.text;
        let itemNameSplit = itemNameRaw.split(' - ');
        let cleanName = itemNameSplit.length > 1 ? itemNameSplit.slice(1).join(' - ') : itemNameRaw;

        document.getElementById('name_override_' + index).value = selectedItemId ? cleanName : '';

        // Isi Datalist Saran Nama Alternatif dari Kamus ItemAlias
        let aliasList = document.getElementById('alias_list_' + index);
        let aliasHint = document.getElementById('aliasHint_' + index);
        if (aliasList) {
            aliasList.innerHTML = '';
            let aliases = (window.ITEM_ALIASES_MAP && window.ITEM_ALIASES_MAP[selectedItemId]) || [];
            aliases.forEach(function (aliasName) {
                let opt = document.createElement('option');
                opt.value = aliasName;
                aliasList.appendChild(opt);
            });
            if (aliasHint) {
                aliasHint.innerHTML = aliases.length > 0
                    ? `<i class="bi bi-lightbulb-fill text-warning me-1"></i>Tersedia <strong>${aliases.length} saran nama alternatif</strong> tersimpan. Klik kolom di atas untuk memilih atau ketik nama baru.`
                    : `Belum ada nama alternatif tersimpan untuk barang ini. Ketik nama baru untuk menyimpannya otomatis.`;
            }
        }

        let uomSelect = document.getElementById('uomSelect_' + index);
        let baseLabel = baseUom ? `${baseUom} (Dasar)` : '- Satuan Dasar -';
        uomSelect.innerHTML = `<option value="" data-name="${baseUom}">${baseLabel}</option>`;

        if (uomsJson) {
            try {
                let uoms = JSON.parse(uomsJson);
                uoms.forEach(u => {
                    uomSelect.innerHTML += `<option value="${u.id}" data-name="${u.uom_name}">${u.uom_name} (Isi: ${parseFloat(u.conversion_qty)})</option>`;
                });
            } catch (e) {}
        }

        updateUomName(uomSelect, index);
    }

    function updateUomName(selectObj, index) {
        let name = selectObj.options[selectObj.selectedIndex]?.getAttribute('data-name') || '';
        document.getElementById('uomName_' + index).value = name;
    }

    // ==========================================
    // LOGIKA PERHITUNGAN
    // ==========================================
    function calculateRow(el) {
        let row = el.closest('.item-row');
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
        const roundingMode = document.getElementById('rounding_mode')?.value || 'none';

        document.querySelectorAll('.item-row').forEach((row) => {
            let qty = parseFloat(row.querySelector('.qty-input').value) || 0;
            let price = parseFloat(row.querySelector('.price-input').value) || 0;
            let gross = qty * price;
            let itemDisc = parseFloat(row.querySelector('.disc-amt-hidden').value) || 0;
            let itemTax = parseFloat(row.querySelector('.tax-amt-hidden').value) || 0;

            totalGross += gross;
            totalItemDisc += itemDisc;
            totalTaxItem += itemTax;
        });

        let totalCharges = 0;
        document.querySelectorAll('.charge-input').forEach(i => totalCharges += parseFloat(i.value) || 0);
        let totalExtraDisc = 0;
        document.querySelectorAll('.extradisc-input').forEach(i => totalExtraDisc += parseFloat(i.value) || 0);

        let dpp = totalGross - totalItemDisc;

        let globalDiscType = document.getElementById('globalDiscType').value;
        let globalDiscVal = parseFloat(document.getElementById('globalDiscValue').value) || 0;
        let globalDiscAmt = (globalDiscType === 'PERCENT') ? (dpp * globalDiscVal / 100) : globalDiscVal;
        let dppAfterGlobal = dpp - globalDiscAmt;

        let globalTaxType = document.getElementById('globalTaxType').value;
        let globalTaxVal = parseFloat(document.getElementById('globalTaxValue').value) || 0;
        let globalTaxAmt = (globalTaxType === 'PERCENT') ? (dppAfterGlobal * globalTaxVal / 100) : globalTaxVal;

        let rawGrandTotal = Math.round(Math.max(0, dppAfterGlobal + totalTaxItem + globalTaxAmt + totalCharges - totalExtraDisc) * 100) / 100;
        let grandTotal = rawGrandTotal > 0 ? Math.max(0, applyRounding(rawGrandTotal, roundingMode)) : 0;
        let roundingDiff = Math.round((grandTotal - rawGrandTotal) * 100) / 100;

        document.getElementById('lblSubtotal').innerText = formatCurrency(totalGross);
        document.getElementById('lblTotalItemDisc').innerText = "-" + formatCurrency(totalItemDisc);
        document.getElementById('lblDpp').innerText = formatCurrency(dpp);
        document.getElementById('lblGlobalDisc').innerText = "-" + formatCurrency(globalDiscAmt);
        document.getElementById('lblTax').innerText = "+" + formatCurrency(totalTaxItem + globalTaxAmt);
        document.getElementById('lblCharges').innerText = "+" + formatCurrency(totalCharges);
        document.getElementById('lblExtraDisc').innerText = "-" + formatCurrency(totalExtraDisc);
        document.getElementById('lblRawTotal').innerText = formatCurrency(rawGrandTotal);

        const diffPrefix = roundingDiff > 0 ? '+' : '';
        document.getElementById('lblRoundingDiff').innerText = diffPrefix + formatCurrency(roundingDiff);
        document.getElementById('lblGrandTotal').innerText = formatCurrency(grandTotal);
    }

    function formatCurrency(amount) {
        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(amount);
    }

    // ==========================================
    // PAJAK HYBRID UI
    // ==========================================
    function toggleItemTaxUI(typeSelect) {
        let container = typeSelect.closest('.input-group-modern');
        let masterSelect = container.querySelector('.tax-master-select');
        let valInput = container.querySelector('.tax-val-input');
        if (typeSelect.value === 'PERCENT') {
            masterSelect.classList.remove('d-none');
            if (masterSelect.value === 'MANUAL_PERCENT') {
                masterSelect.style.flex = '0 0 110px';
                valInput.classList.remove('d-none');
            } else {
                masterSelect.style.flex = '1 1 auto';
                valInput.classList.add('d-none');
                valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate');
            }
        } else {
            masterSelect.classList.add('d-none');
            valInput.classList.remove('d-none');
            valInput.value = 0;
        }
    }

    function applyItemMasterTax(masterSelect) {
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
            valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate');
        }
    }

    function toggleGlobalTaxUI(typeSelect) {
        let masterSelect = document.getElementById('globalTaxMasterSelect');
        let valInput = document.getElementById('globalTaxValue');
        if (typeSelect.value === 'PERCENT') {
            masterSelect.classList.remove('d-none');
            if (masterSelect.value === 'MANUAL_PERCENT') {
                valInput.classList.remove('d-none');
            } else {
                valInput.classList.add('d-none');
                valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate');
            }
        } else {
            masterSelect.classList.add('d-none');
            valInput.classList.remove('d-none');
            valInput.value = 0;
        }
    }

    function applyGlobalMasterTax(masterSelect) {
        let valInput = document.getElementById('globalTaxValue');
        if (masterSelect.value === 'MANUAL_PERCENT') {
            valInput.classList.remove('d-none');
            valInput.value = 0;
            valInput.focus();
        } else {
            valInput.classList.add('d-none');
            valInput.value = masterSelect.options[masterSelect.selectedIndex].getAttribute('data-rate');
        }
    }

    // ==========================================
    // FILE UPLOAD & SUBMIT
    // ==========================================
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
                            <button type="button" class="p-0 btn btn-link text-danger ms-1" onclick="removeSpecificFile('${inputId}', ${fileIndex}, '${pillId}')"><i class="bi bi-x-circle-fill"></i></button>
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
        document.getElementById(pillId).remove();
    }

    document.getElementById('poForm').addEventListener('submit', function(e) {
        e.preventDefault();

        if (document.querySelectorAll('.item-row').length === 0) {
            Swal.fire('Ups!', 'Anda belum menambahkan satupun barang pesanan.', 'warning');
            return;
        }

        if (!this.checkValidity()) {
            let invalidElements = this.querySelectorAll(':invalid');
            if (invalidElements.length > 0) {
                invalidElements.forEach(el => el.classList.add('is-invalid'));
                Swal.fire('Data Belum Lengkap!', 'Periksa kotak bergaris merah.', 'error');
            }
            return;
        }

        Swal.fire({
            title: 'Terbitkan Direct PO?',
            text: "Pastikan nominal dan vendor sudah benar.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#0d6efd',
            confirmButtonText: 'Ya, Terbitkan!'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'Memproses...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                this.submit();
            }
        });
    });
</script>
@endpush
