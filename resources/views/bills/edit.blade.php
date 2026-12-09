@extends('layouts.app')

@push('css')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <style>
        body { background-color: #f4f6f9; }

        /* Modern Select2 */
        .select2-container--bootstrap-5 .select2-selection { border-radius: 0.5rem; border: 1px solid #ced4da; min-height: 38px; }
        .select2-container--bootstrap-5.select2-container--focus .select2-selection { border-color: #f6c23e; box-shadow: 0 0 0 0.25rem rgba(246, 194, 62, 0.25); }

        /* Cards & Containers */
        .modern-card { background: #ffffff; border: none; border-radius: 1rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03); margin-bottom: 1.5rem; }
        .modern-card-header { background: #ffffff; border-bottom: 1px solid rgba(0,0,0,0.05); padding: 1.25rem 1.5rem; border-radius: 1rem 1rem 0 0 !important; }
        .section-title { font-weight: 700; color: #2c3e50; font-size: 1.1rem; display: flex; align-items: center; margin-bottom: 0; }
        .section-title i { margin-right: 10px; color: #ffc107; background: rgba(255, 193, 7, 0.1); padding: 8px; border-radius: 8px; font-size: 1.1rem; }

        /* Form Typography */
        .form-label-custom { font-size: 0.75rem; font-weight: 700; color: #6c757d; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 0.5rem; }
        .form-control, .form-select { border-radius: 0.5rem; }
        .text-xs { font-size: 0.75rem; }

        /* Table Layout */
        .table-items th { background: #f8f9fa; color: #495057; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #e9ecef; }
        .table-items td { vertical-align: top; padding: 1.25rem 0.75rem; border-bottom: 1px solid #e9ecef; }
        .item-box { background: #fdfdfe; border: 1px solid #f1f3f5; border-radius: 0.75rem; padding: 1rem; }

        /* Sticky Receipt */
        .receipt-panel { background: #ffffff; border-radius: 1rem; box-shadow: 0 10px 30px rgba(0,0,0,0.08); position: sticky; top: 20px; border-top: 5px solid #ffc107; }
        .receipt-row { display: flex; justify-content: space-between; margin-bottom: 0.75rem; font-size: 0.9rem; }
        .total-box { background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 0.75rem; padding: 1.25rem; text-align: center; margin-top: 1rem; }

        /* Quick Period Buttons */
        .quick-period-btn { font-size: 0.68rem; transition: all 0.15s ease; }
        .quick-period-btn.active-pill { background-color: #ffc107 !important; color: #212529 !important; border-color: #ffc107 !important; font-weight: 700; }
    </style>
@endpush

@section('content')

@php
    $taxes = $taxes ?? \App\Models\Tax::where('is_active', 1)->orderBy('percent')->get();

    // Ambil konfigurasi pembulatan dinamis dari database (system_settings)
    $rSettings = \Illuminate\Support\Facades\DB::table('system_settings')
        ->whereIn('setting_key', ['rounding_default_mode', 'rounding_up_step', 'rounding_down_step'])
        ->pluck('setting_value', 'setting_key');

    $rConfig = $roundingConfig ?? [
        'default_mode' => $rSettings['rounding_default_mode'] ?? 'none',
        'up_step'      => max(0.01, (float) ($rSettings['rounding_up_step'] ?? 1)),
        'down_step'    => max(0.01, (float) ($rSettings['rounding_down_step'] ?? 1)),
    ];

    $activeRoundingMode = old('rounding_mode', $bill->rounding_mode ?? $rConfig['default_mode']);
    $upStepFormatted    = fmod($rConfig['up_step'], 1) == 0 ? number_format($rConfig['up_step'], 0, ',', '.') : number_format($rConfig['up_step'], 2, ',', '.');
    $downStepFormatted  = fmod($rConfig['down_step'], 1) == 0 ? number_format($rConfig['down_step'], 0, ',', '.') : number_format($rConfig['down_step'], 2, ',', '.');

    // Deteksi otomatis Periode Pemakaian dari data tersimpan
    $rawDesc       = (string) ($bill->description ?? '');
    $detectedMode  = 'month';
    $detectedMonth = \Carbon\Carbon::parse($bill->invoice_date)->addMonths($bill->period_offset ?? 0)->format('Y-m');
    $detectedYear  = (int) \Carbon\Carbon::parse($bill->invoice_date)->addMonths($bill->period_offset ?? 0)->format('Y');
    $detectedStart = $detectedMonth;
    $detectedEnd   = \Carbon\Carbon::parse($detectedMonth . '-01')->addMonths(11)->format('Y-m');
    $cleanNoteEdit = trim(preg_replace('/\[Periode:\s*[^\]]+\]/i', '', $rawDesc));

    if (preg_match('/\[Periode:\s*Tahun\s*(\d{4})\]/i', $rawDesc, $mYear)) {
        $detectedMode = 'year';
        $detectedYear = (int) $mYear[1];
    } elseif (preg_match('/\[Periode:\s*([A-Za-z]{3,4}\s+\d{4})\s*s\/d\s*([A-Za-z]{3,4}\s+\d{4})\]/i', $rawDesc, $mRange)) {
        $detectedMode = 'range';
        try {
            $bulanMap = [
                'jan' => '01', 'feb' => '02', 'mar' => '03', 'apr' => '04',
                'mei' => '05', 'may' => '05', 'jun' => '06', 'jul' => '07',
                'ags' => '08', 'agu' => '08', 'aug' => '08', 'sep' => '09',
                'okt' => '10', 'oct' => '10', 'nov' => '11', 'des' => '12', 'dec' => '12'
            ];
            $parseIndoYm = function ($str) use ($bulanMap) {
                $parts = preg_split('/\s+/', strtolower(trim($str)));
                $m = $bulanMap[substr($parts[0] ?? '', 0, 3)] ?? '01';
                $y = $parts[1] ?? date('Y');
                return "{$y}-{$m}";
            };
            $detectedStart = $parseIndoYm($mRange[1]);
            $detectedEnd   = $parseIndoYm($mRange[2]);
        } catch (\Exception $e) {}
    }
@endphp

<div class="py-4 container-fluid">

    {{-- HEADER HALAMAN --}}
    <div class="mb-4 d-flex align-items-center">
        <a href="{{ route('bills.show', $bill->bill_number) }}" class="border shadow-sm btn btn-white rounded-circle me-3 d-flex align-items-center justify-content-center hover-light" style="width: 48px; height: 48px;">
            <i class="bi bi-arrow-left fs-5 text-warning"></i>
        </a>
        <div>
            <h3 class="mb-0 fw-bold text-dark" style="letter-spacing: -0.5px;">Edit Tagihan Opex</h3>
            <div class="text-muted small">No Ref: <span class="fw-bold text-primary">{{ $bill->bill_number }}</span></div>
        </div>
    </div>

    @if ($errors->any())
        <div class="mb-4 border-0 shadow-sm alert alert-danger rounded-4">
            <div class="mb-1 fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>Terdapat Kesalahan:</div>
            <ul class="mb-0 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('bills.update', $bill->bill_number) }}" method="POST" enctype="multipart/form-data" id="billForm">
        @csrf
        @method('PUT')
        <div class="row g-4">
            {{-- KOLOM KIRI: FORM UTAMA --}}
            <div class="col-xl-8 col-lg-7">

                {{-- CARD 1: INFORMASI DASAR --}}
                <div class="modern-card">
                    <div class="modern-card-header">
                        <h5 class="section-title"><i class="bi bi-building"></i> 1. Informasi Dasar</h5>
                    </div>
                    <div class="p-4 card-body">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label-custom">PT Penanggung Jawab <span class="text-danger">*</span></label>
                                <select name="paid_by_company_id" class="form-select select2-single" required>
                                    <option value="">-- Ketik untuk mencari PT --</option>
                                    @foreach($companies as $company)
                                        <option value="{{ $company->id }}" {{ old('paid_by_company_id', $bill->company_id) == $company->id ? 'selected' : '' }}>
                                            {{ $company->code ? '['.$company->code.'] ' : '' }}{{ $company->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Vendor / Supplier <span class="text-danger">*</span></label>
                                <select name="vendor_name" class="form-select select2-vendor" required>
                                    <option value="{{ $bill->vendor_name }}" selected>{{ $bill->vendor_name }}</option>
                                    @foreach($vendors as $vendor)
                                        @if($vendor->name !== $bill->vendor_name)
                                            <option value="{{ $vendor->name }}" {{ old('vendor_name') == $vendor->name ? 'selected' : '' }}>{{ $vendor->name }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <div class="mt-1 text-muted" style="font-size: 0.7rem;"><i class="bi bi-lightbulb me-1"></i>Ketik lalu tekan Enter jika vendor belum ada.</div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label-custom">Tgl Tagihan <span class="text-danger">*</span></label>
                                <input type="date" name="bill_date" class="form-control fw-bold text-dark" value="{{ old('bill_date', \Carbon\Carbon::parse($bill->invoice_date)->format('Y-m-d')) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-custom">Jatuh Tempo <span class="text-danger">*</span></label>
                                <input type="date" name="due_date" class="form-control fw-bold text-dark" value="{{ old('due_date', \Carbon\Carbon::parse($bill->due_date)->format('Y-m-d')) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-custom">
                                    Periode Pemakaian <span class="text-danger">*</span>
                                </label>

                                {{-- Pilihan Mode Periode --}}
                                <div class="shadow-sm input-group">
                                    <select id="period_mode" name="period_mode" class="form-select fw-semibold bg-light" style="max-width: 125px;">
                                        <option value="month" {{ old('period_mode', $detectedMode) === 'month' ? 'selected' : '' }}>Bulanan</option>
                                        <option value="year" {{ old('period_mode', $detectedMode) === 'year' ? 'selected' : '' }}>Tahunan</option>
                                        <option value="range" {{ old('period_mode', $detectedMode) === 'range' ? 'selected' : '' }}>Rentang</option>
                                    </select>

                                    {{-- MODE 1: BULANAN --}}
                                    <input type="month"
                                        id="period_month_input"
                                        name="period_month"
                                        class="form-control fw-semibold {{ old('period_mode', $detectedMode) !== 'month' ? 'd-none' : '' }}"
                                        value="{{ old('period_month', $detectedMonth) }}">

                                    {{-- MODE 2: TAHUNAN --}}
                                    <select id="period_year_input" name="period_year" class="form-select fw-semibold {{ old('period_mode', $detectedMode) !== 'year' ? 'd-none' : '' }}">
                                        @php
                                            $baseYear = (int) date('Y');
                                            $selectedYear = (int) old('period_year', $detectedYear);
                                        @endphp
                                        @for($y = $baseYear - 2; $y <= $baseYear + 5; $y++)
                                            <option value="{{ $y }}" {{ $selectedYear === $y ? 'selected' : '' }}>
                                                Tahun {{ $y }} {{ $y === $baseYear - 1 ? '(Tahun Lalu)' : ($y === $baseYear ? '(Tahun Ini)' : ($y === $baseYear + 1 ? '(Tahun Depan)' : '')) }}
                                            </option>
                                        @endfor
                                    </select>
                                </div>

                                {{-- MODE 3: RENTANG BULAN --}}
                                <div id="period_range_box" class="gap-1 mt-1 {{ old('period_mode', $detectedMode) === 'range' ? 'd-flex' : 'd-none' }} align-items-center">
                                    <input type="month" id="period_start_input" name="period_start" class="form-control form-control-sm"
                                        value="{{ old('period_start', $detectedStart) }}">
                                    <span class="small text-muted fw-bold">s/d</span>
                                    <input type="month" id="period_end_input" name="period_end" class="form-control form-control-sm"
                                        value="{{ old('period_end', $detectedEnd) }}">
                                </div>

                                {{-- Pintasan Cepat 1-Klik --}}
                                <div id="period_quick_buttons" class="flex-wrap gap-1 mt-1 d-flex">
                                    <button type="button" class="px-2 py-0 border btn btn-light btn-sm rounded-pill text-muted quick-period-btn" data-offset="-1" title="Mundur 1 Bulan dari Tgl Tagihan">
                                        -1 Bln (Post-paid)
                                    </button>
                                    <button type="button" class="px-2 py-0 border btn btn-light btn-sm rounded-pill text-muted quick-period-btn" data-offset="0" title="Sesuai Bulan Tgl Tagihan">
                                        Bln Tagihan
                                    </button>
                                    <button type="button" class="px-2 py-0 border btn btn-light btn-sm rounded-pill text-muted quick-period-btn" data-offset="1" title="Maju 1 Bulan dari Tgl Tagihan">
                                        +1 Bln (Pre-paid)
                                    </button>
                                </div>

                                {{-- Hidden period_offset --}}
                                <input type="hidden" name="period_offset" id="period_offset_hidden" value="{{ old('period_offset', $bill->period_offset ?? 0) }}">

                                <div class="mt-1 form-text text-primary fw-semibold" id="period_preview_text" style="font-size: 0.72rem;">
                                    <i class="bi bi-calendar-check me-1"></i> Pemakaian: -
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- CARD 2: DETAIL PEMBAYARAN --}}
                <div class="modern-card">
                    <div class="modern-card-header">
                        <h5 class="section-title"><i class="bi bi-wallet2"></i> 2. Detail Pembayaran &amp; Workflow</h5>
                    </div>
                    <div class="p-4 card-body">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label-custom">No. Invoice Vendor <span class="text-muted text-lowercase">(Opsional)</span></label>
                                <input type="text" name="vendor_invoice_number" class="form-control fw-bold text-primary" value="{{ old('vendor_invoice_number', $bill->vendor_invoice_number) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">No. Rekening Pembayaran</label>
                                <input type="text" name="account_number" class="form-control fw-bold text-success" value="{{ old('account_number', $bill->account_number) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Mata Uang <span class="text-danger">*</span></label>
                                <select name="currency_id" id="currency_select" class="form-select select2-single" required>
                                    @foreach($currencies as $curr)
                                        <option value="{{ $curr->id }}" data-symbol="{{ $curr->symbol }}" {{ old('currency_id') == $curr->id || (!old('currency_id') && $bill->currency == $curr->code) ? 'selected' : '' }}>
                                            {{ $curr->code }} - {{ $curr->name }} ({{ $curr->symbol }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom text-primary"><i class="bi bi-shuffle me-1"></i> Rute Persetujuan Khusus</label>
                                <select name="custom_workflow_id" class="form-select select2-single" style="background-color: #f8f9fc;">
                                    <option value="">-- Ikuti Standar Departemen (Default) --</option>
                                    @if(isset($customWorkflows))
                                        @foreach($customWorkflows as $cw)
                                            <option value="{{ $cw->id }}" {{ old('custom_workflow_id', $selectedWorkflowId ?? '') == $cw->id ? 'selected' : '' }}>
                                                {{ $cw->name }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label-custom">Catatan / Keterangan Tagihan</label>
                                <textarea name="note" class="form-control" rows="2" placeholder="Tuliskan keterangan internal jika ada...">{{ old('note', $cleanNoteEdit) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- CARD 3: SIKLUS BERULANG --}}
                <div class="border-4 modern-card border-start border-info">
                    <div class="p-4 card-body">
                        <div class="row align-items-center">
                            <div class="col-md-4">
                                <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-arrow-repeat me-2 text-info"></i>Tagihan Rutin</h6>
                                <p class="mb-0 text-muted" style="font-size: 0.75rem;">Jadwalkan tagihan otomatis</p>
                            </div>
                            <div class="col-md-3">
                                <select name="is_recurring" id="is_recurring" class="form-select form-select-sm fw-bold">
                                    <option value="0" {{ old('is_recurring', $bill->is_recurring ? '1' : '0') == '0' ? 'selected' : '' }}>Sekali Saja (One-time)</option>
                                    <option value="1" {{ old('is_recurring', $bill->is_recurring ? '1' : '0') == '1' ? 'selected' : '' }}>Berulang (Recurring)</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <div id="recurring_setup" class="{{ old('is_recurring', $bill->is_recurring ? '1' : '0') != '1' ? 'd-none' : '' }}">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light text-muted fw-bold">Ulangi Tiap:</span>
                                        <input type="number" name="recurring_interval" class="text-center form-control fw-bold" value="{{ old('recurring_interval', $bill->recurring_interval ?? 1) }}" min="1">
                                        <select name="recurring_period" class="form-select fw-bold">
                                            <option value="days" {{ old('recurring_period', $bill->recurring_period) == 'days' ? 'selected' : '' }}>Hari</option>
                                            <option value="weeks" {{ old('recurring_period', $bill->recurring_period) == 'weeks' ? 'selected' : '' }}>Minggu</option>
                                            <option value="months" {{ old('recurring_period', $bill->recurring_period ?? 'months') == 'months' ? 'selected' : '' }}>Bulan</option>
                                            <option value="years" {{ old('recurring_period', $bill->recurring_period) == 'years' ? 'selected' : '' }}>Tahun</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- CARD 4: RINCIAN ITEM --}}
                <div class="modern-card">
                    <div class="flex-wrap gap-2 modern-card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0 section-title"><i class="bi bi-list-check"></i> 3. Rincian Barang &amp; Jasa</h5>

                        {{-- Tool Pajak Global --}}
                        <div class="w-auto shadow-sm input-group input-group-sm">
                            <span class="input-group-text bg-light fw-bold text-muted border-end-0">Pajak Massal:</span>
                            <select id="global_tax_type" class="form-select border-start-0" style="max-width: 60px;">
                                <option value="percent" selected>%</option><option value="fixed">Rp</option>
                            </select>
                            <select id="global_tax_master" class="form-select fw-bold text-dark">
                                <option value="" data-rate="0">- Tanpa Pajak -</option>
                                <option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                                @foreach($taxes as $tax)
                                    <option value="{{ $tax->id }}" data-rate="{{ (float)$tax->percent }}">{{ $tax->name }} ({{ (float)$tax->percent }}%)</option>
                                @endforeach
                            </select>
                            <input type="text" id="global_tax_val" class="form-control price-display text-end d-none" value="0" style="max-width: 80px;">
                            <button class="btn btn-primary" type="button" id="btnApplyGlobalTax" title="Terapkan ke semua item"><i class="bi bi-check2-all"></i></button>
                        </div>
                    </div>

                    <div class="p-4 card-body table-responsive">
                        <table class="table align-middle table-items" id="itemTable">
                            <thead>
                                <tr>
                                    <th width="40%">Item &amp; Spesifikasi</th>
                                    <th width="25%">Kuantitas &amp; Harga</th>
                                    <th width="30%">Pajak &amp; Diskon Item</th>
                                    <th width="5%" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="itemContainer">
                                @foreach($bill->items as $index => $item)
                                <tr class="item-row">
                                    {{-- Kolom 1: Data Item --}}
                                    <td>
                                        <div class="item-box">
                                            <label class="text-xs form-label fw-bold text-muted">Master Item <span class="text-danger">*</span></label>
                                            <select name="items[{{ $index }}][item_id]" class="mb-3 form-select select2-item item-select" required onchange="onOpexItemSelect(this, {{ $index }})">
                                                <option value="">-- Pilih Item Opex --</option>
                                                @foreach($opexItems as $opx)
                                                    <option value="{{ $opx->id }}" {{ $item->item_id == $opx->id ? 'selected' : '' }}>{{ $opx->code }} - {{ $opx->name }}</option>
                                                @endforeach
                                            </select>

                                            <label class="text-xs form-label fw-bold text-muted">Nama di Tagihan <span class="text-danger">*</span></label>
                                            <input type="text" name="items[{{ $index }}][name_override]" id="name_override_{{ $index }}" class="mb-3 form-control form-control-sm fw-bold text-primary" value="{{ $item->name }}" required>

                                            <label class="text-xs form-label fw-bold text-muted">Spesifikasi Detail</label>
                                            <textarea name="items[{{ $index }}][description]" class="form-control form-control-sm" rows="2" placeholder="Bisa tekan enter untuk baris baru...">{{ $item->description }}</textarea>
                                        </div>
                                    </td>

                                    {{-- Kolom 2: Harga & Qty --}}
                                    <td>
                                        <div class="item-box">
                                            <label class="text-xs form-label fw-bold text-muted">Jumlah (Qty) <span class="text-danger">*</span></label>
                                            <input type="number" name="items[{{ $index }}][qty]" class="mb-3 text-center form-control form-control-sm qty fw-bold" value="{{ (float) $item->qty }}" min="1" step="any">

                                            <label class="text-xs form-label fw-bold text-muted">Harga Satuan <span class="text-danger">*</span></label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text curr-symbol bg-light text-muted">Rp</span>
                                                <input type="text" class="form-control price-display text-end fw-bold" value="{{ (float) $item->price }}">
                                                <input type="hidden" name="items[{{ $index }}][price]" class="price-real" value="{{ (float) $item->price }}">
                                            </div>
                                        </div>
                                    </td>

                                    {{-- Kolom 3: Pajak & Diskon --}}
                                    <td>
                                        <div class="item-box border-info-subtle">
                                            <label class="text-xs form-label fw-bold text-info"><i class="bi bi-plus-circle me-1"></i>Pajak Item</label>
                                            <div class="mb-3 input-group input-group-sm">
                                                <select name="items[{{ $index }}][tax_type]" class="form-select tax-type" style="max-width: 55px; padding-right:5px; padding-left:5px;">
                                                    <option value="percent" {{ $item->tax_type == 'percent' ? 'selected' : '' }}>%</option>
                                                    <option value="fixed" {{ $item->tax_type == 'fixed' ? 'selected' : '' }}>Rp</option>
                                                </select>

                                                @php
                                                    $isManualPct = ($item->tax_type == 'percent' && (empty($item->tax_id) || $item->tax_id === 'MANUAL_PERCENT') && $item->tax_value > 0);
                                                    $selectedMaster = $isManualPct ? 'MANUAL_PERCENT' : $item->tax_id;
                                                @endphp

                                                <select name="items[{{ $index }}][tax_id]" class="form-select tax-master-select fw-bold text-info {{ $item->tax_type == 'fixed' ? 'd-none' : '' }}">
                                                    <option value="" data-rate="0">- Tanpa Pajak -</option>
                                                    <option value="MANUAL_PERCENT" data-rate="0" {{ $selectedMaster === 'MANUAL_PERCENT' ? 'selected' : '' }}>Manual (%)</option>
                                                    @foreach($taxes as $tax)
                                                        <option value="{{ $tax->id }}" data-rate="{{ (float)$tax->percent }}" {{ $selectedMaster == $tax->id ? 'selected' : '' }}>{{ $tax->name }}</option>
                                                    @endforeach
                                                </select>

                                                <input type="text" class="form-control text-end tax-val-display {{ ($item->tax_type == 'percent' && $selectedMaster !== 'MANUAL_PERCENT') ? 'd-none' : '' }}" value="{{ (float)$item->tax_value }}">
                                                <input type="hidden" name="items[{{ $index }}][tax_value]" class="tax-val-real" value="{{ (float)$item->tax_value }}">
                                            </div>

                                            <label class="text-xs form-label fw-bold text-danger"><i class="bi bi-dash-circle me-1"></i>Diskon Item</label>
                                            <div class="input-group input-group-sm">
                                                <select name="items[{{ $index }}][discount_type]" class="form-select disc-type" style="max-width: 55px; padding-right:5px; padding-left:5px;">
                                                    <option value="fixed" {{ $item->discount_type == 'fixed' ? 'selected' : '' }}>Rp</option>
                                                    <option value="percent" {{ $item->discount_type == 'percent' ? 'selected' : '' }}>%</option>
                                                </select>
                                                <input type="text" class="form-control text-end disc-val-display text-danger fw-bold" value="{{ (float)$item->discount_value }}">
                                                <input type="hidden" name="items[{{ $index }}][discount_value]" class="disc-val-real" value="{{ (float)$item->discount_value }}">
                                            </div>
                                        </div>
                                    </td>

                                    {{-- Kolom 4: Aksi --}}
                                    <td class="text-center align-middle">
                                        <button type="button" class="border shadow-sm btn btn-white text-danger remove-item rounded-circle" title="Hapus Baris">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <button type="button" class="px-4 py-2 mt-2 border-0 btn btn-primary bg-opacity-10 text-primary rounded-pill fw-bold" id="addItem" style="background-color: rgba(13, 110, 253, 0.1);">
                            <i class="bi bi-plus-lg me-1"></i> Tambah Baris Item
                        </button>
                    </div>
                </div>

                {{-- CARD 5 & 6: BIAYA EKSTRA & LAMPIRAN --}}
                <div class="row g-4">
                    <div class="col-md-7">
                        <div class="mb-0 modern-card h-100">
                            <div class="p-4 card-body">
                                <h6 class="mb-4 fw-bold text-dark"><i class="bi bi-calculator me-2 text-warning"></i>Biaya Ekstra &amp; Potongan Global</h6>

                                <div class="p-3 mb-3 border rounded-3 bg-light border-warning-subtle">
                                    <div id="chargeContainer">
                                        @foreach($bill->charges as $cIndex => $charge)
                                        <div class="pb-3 mb-3 charge-row border-bottom">
                                            <select name="charges[{{ $cIndex }}][charge_type_id]" class="mb-2 form-select select2-charge" required>
                                                <option value="">-- Pilih Master Biaya --</option>
                                                @foreach($chargeTypes as $ct)
                                                    <option value="{{ $ct->id }}" {{ $charge->charge_type_id == $ct->id ? 'selected' : '' }}>{{ $ct->name }}</option>
                                                @endforeach
                                            </select>
                                            <div class="mb-2 input-group input-group-sm">
                                                <span class="bg-white input-group-text curr-symbol border-end-0">Rp</span>
                                                <input type="text" class="form-control charge-display text-end fw-bold border-start-0 text-warning-emphasis" value="{{ (float)$charge->amount }}">
                                                <input type="hidden" name="charges[{{ $cIndex }}][amount]" class="charge-real" value="{{ (float)$charge->amount }}">
                                            </div>
                                            <div class="d-flex">
                                                <input type="text" name="charges[{{ $cIndex }}][note]" class="bg-white form-control form-control-sm me-2" value="{{ $charge->note }}" placeholder="Keterangan opsional...">
                                                <button type="button" class="border btn btn-light btn-sm remove-extra text-danger"><i class="bi bi-trash"></i></button>
                                            </div>
                                        </div>
                                        @endforeach
                                    </div>
                                    <button type="button" class="btn btn-outline-warning btn-sm rounded-pill fw-bold text-dark w-100" id="addCharge">
                                        <i class="bi bi-plus-lg me-1"></i> Tambah Biaya (Ongkir/Materai)
                                    </button>
                                </div>

                                <div class="p-3 border rounded-3 bg-light border-danger-subtle">
                                    <div id="discountContainer">
                                        @foreach($bill->discounts as $dIndex => $discount)
                                        <div class="pb-3 mb-3 discount-row border-bottom">
                                            <select name="discounts[{{ $dIndex }}][discount_type_id]" class="mb-2 form-select select2-discount" required>
                                                <option value="">-- Pilih Master Potongan --</option>
                                                @foreach($discountTypes as $disc)
                                                    <option value="{{ $disc->id }}" {{ $discount->discount_type_id == $disc->id ? 'selected' : '' }}>{{ $disc->name }}</option>
                                                @endforeach
                                            </select>
                                            <div class="mb-2 input-group input-group-sm">
                                                <span class="bg-white border-opacity-50 text-danger input-group-text curr-symbol border-end-0 border-danger">Rp</span>
                                                <input type="text" class="border-opacity-50 form-control ext-disc-display text-end text-danger fw-bold border-start-0 border-danger" value="{{ (float)$discount->amount }}">
                                                <input type="hidden" name="discounts[{{ $dIndex }}][amount]" class="ext-disc-real" value="{{ (float)$discount->amount }}">
                                            </div>
                                            <div class="d-flex">
                                                <input type="text" name="discounts[{{ $dIndex }}][note]" class="bg-white form-control form-control-sm me-2" value="{{ $discount->note }}" placeholder="Keterangan potongan...">
                                                <button type="button" class="border btn btn-light btn-sm remove-extra text-danger"><i class="bi bi-trash"></i></button>
                                            </div>
                                        </div>
                                        @endforeach
                                    </div>
                                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill fw-bold w-100" id="addDiscount">
                                        <i class="bi bi-plus-lg me-1"></i> Tambah Potongan Tagihan
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-5">
                        <div class="mb-0 modern-card h-100">
                            <div class="p-4 card-body">
                                <h6 class="mb-3 fw-bold text-dark"><i class="bi bi-paperclip me-2 text-primary"></i>Lampiran File</h6>

                                {{-- File Tersimpan --}}
                                @if(isset($attachments) && $attachments->count() > 0)
                                    <div class="mb-3">
                                        <label class="form-label-custom text-muted">File Tersimpan (Ceklis untuk menghapus)</label>
                                        <ul class="border rounded list-group list-group-flush">
                                            @foreach($attachments as $file)
                                                <li class="py-2 list-group-item d-flex justify-content-between align-items-center">
                                                    <a href="{{ asset('storage/' . $file->file_path) }}" target="_blank" class="text-decoration-none small text-truncate" style="max-width: 70%;">
                                                        <i class="bi bi-file-earmark-text me-2 text-primary"></i>{{ $file->file_name }}
                                                    </a>
                                                    <div class="m-0 form-check form-switch">
                                                        <input class="form-check-input border-danger" type="checkbox" name="delete_media[]" value="{{ $file->id }}" id="del_media_{{ $file->id }}">
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                <div id="attachmentContainer">
                                    <div class="mb-2 input-group">
                                        <input type="file" name="attachments[]" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                                        <button class="border btn btn-light remove-file text-danger" type="button"><i class="bi bi-x-lg"></i></button>
                                    </div>
                                </div>
                                <button type="button" class="mt-2 border btn btn-light text-primary btn-sm rounded-pill fw-bold w-100" id="addFile">
                                    <i class="bi bi-plus-lg me-1"></i> Tambah File Baru
                                </button>
                                <p class="mt-3 text-muted" style="font-size: 0.7rem;"><i class="bi bi-info-circle me-1"></i>Mendukung file PDF, JPG, PNG (Max 5MB/file).</p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            {{-- KOLOM KANAN: PANEL STRUK (STICKY) --}}
            <div class="col-xl-4 col-lg-5">
                <div class="receipt-panel">
                    <div class="p-4 card-body">
                        <h5 class="pb-3 mb-4 text-center fw-bold text-dark border-bottom"><i class="bi bi-receipt me-2 text-primary"></i>Ringkasan Tagihan</h5>

                        <div class="receipt-row">
                            <span class="text-muted">Subtotal Item</span>
                            <span class="fw-bold text-dark"><span class="curr-symbol-display">Rp</span> <span id="display_subtotal">0</span></span>
                        </div>
                        <div class="receipt-row">
                            <span class="text-muted">Diskon Per-Item</span>
                            <span class="fw-bold text-danger">- <span class="curr-symbol-display">Rp</span> <span id="display_item_discount">0</span></span>
                        </div>
                        <div class="pb-3 mb-3 receipt-row border-bottom">
                            <span class="text-muted">Total Pajak Item</span>
                            <span class="fw-bold text-info">+ <span class="curr-symbol-display">Rp</span> <span id="display_tax">0</span></span>
                        </div>

                        <div class="mt-3 receipt-row">
                            <span class="text-muted fw-bold">Biaya Tambahan</span>
                            <span class="fw-bold text-warning-emphasis">+ <span class="curr-symbol-display">Rp</span> <span id="display_charges">0</span></span>
                        </div>
                        <div class="mb-2 receipt-row">
                            <span class="text-muted fw-bold">Potongan Global</span>
                            <span class="fw-bold text-danger">- <span class="curr-symbol-display">Rp</span> <span id="display_extra_discounts">0</span></span>
                        </div>

                        {{-- PENGATURAN PEMBULATAN DINAMIS DARI DATABASE --}}
                        <div class="pt-2 mb-3 border-top">
                            <label for="rounding_mode" class="mb-1 form-label small fw-bold text-muted">
                                <i class="bi bi-calculator me-1 text-primary"></i> Mode Pembulatan Tagihan
                            </label>
                            <select name="rounding_mode"
                                    id="rounding_mode"
                                    class="form-select form-select-sm fw-semibold"
                                    data-up-step="{{ $rConfig['up_step'] }}"
                                    data-down-step="{{ $rConfig['down_step'] }}">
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

                            <div class="mt-1 d-flex justify-content-between align-items-center text-muted" style="font-size: 0.72rem;">
                                <span>Total Sebelum Pembulatan:</span>
                                <span class="fw-semibold"><span class="curr-symbol-display">Rp</span> <span id="display_raw_total">0</span></span>
                            </div>
                        </div>

                        <div class="total-box">
                            <div class="mb-2 text-muted fw-bold text-uppercase" style="font-size: 0.75rem; letter-spacing: 1px;">TOTAL DIBAYARKAN</div>
                            <h2 class="mb-0 fw-bolder text-dark"><span class="curr-symbol-display fs-5">Rp</span> <span id="display_grand_total">0</span></h2>
                        </div>

                        <div class="mt-1 d-flex justify-content-between align-items-center text-muted" style="font-size: 0.72rem;">
                            <span>Selisih Pembulatan (Item #1):</span>
                            <span class="fw-semibold text-primary"><span class="curr-symbol-display">Rp</span> <span id="display_rounding_diff">0</span></span>
                        </div>

                        <button type="button" id="btnSubmitForm" class="py-3 mt-4 shadow-sm btn btn-warning w-100 rounded-pill fw-bold d-flex align-items-center justify-content-center text-dark" style="font-size: 1.05rem;">
                            <i class="bi bi-save2 fs-5 me-2"></i> Simpan Revisi
                        </button>
                        <a href="{{ route('bills.show', $bill->bill_number) }}" class="py-2 mt-2 border-0 btn btn-light w-100 rounded-pill fw-bold text-muted">Batal &amp; Kembali</a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

{{-- TEMPLATE CLONING HIDDEN --}}
<div id="hiddenSelectTemplate" style="display: none;">
    <select class="mb-3 form-select select2-item-template item-select" required onchange="onOpexItemSelect(this, 'INDEX_PLACEHOLDER')">
        <option value="">-- Pilih Item Opex --</option>
        @foreach($opexItems as $opx)
            <option value="{{ $opx->id }}">{{ $opx->code }} - {{ $opx->name }}</option>
        @endforeach
    </select>
</div>
<div id="hiddenChargeTemplate" style="display: none;">
    <select class="mb-2 form-select select2-charge-template" required>
        <option value="">-- Pilih Master Biaya --</option>
        @foreach($chargeTypes as $charge)
            <option value="{{ $charge->id }}">{{ $charge->name }}</option>
        @endforeach
    </select>
</div>
<div id="hiddenDiscountTemplate" style="display: none;">
    <select class="mb-2 form-select select2-discount-template" required>
        <option value="">-- Pilih Master Potongan --</option>
        @foreach($discountTypes as $disc)
            <option value="{{ $disc->id }}">{{ $disc->name }}</option>
        @endforeach
    </select>
</div>

@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modeEl      = document.getElementById('period_mode');
    const monthEl     = document.getElementById('period_month_input');
    const yearEl      = document.getElementById('period_year_input');
    const rangeBox    = document.getElementById('period_range_box');
    const startEl     = document.getElementById('period_start_input');
    const endEl       = document.getElementById('period_end_input');
    const offsetEl    = document.getElementById('period_offset_hidden');
    const previewEl   = document.getElementById('period_preview_text');
    const billDateEl  = document.querySelector('input[name="bill_date"]');
    const quickBtns   = document.querySelectorAll('.quick-period-btn');

    if (!modeEl) return;

    const bulanIndo = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];

    function formatYmIndo(ym) {
        if (!ym || !ym.includes('-')) return '-';
        const [y, m] = ym.split('-').map(Number);
        return `${bulanIndo[m - 1]} ${y}`;
    }

    function calcMonthDiff(baseDateStr, targetYm) {
        if (!baseDateStr || !targetYm) return 0;
        const [by, bm] = baseDateStr.split('-').map(Number);
        const [ty, tm] = targetYm.split('-').map(Number);
        return (ty - by) * 12 + (tm - bm);
    }

    function syncQuickButtonsState() {
        const currentMode   = modeEl.value;
        const currentOffset = parseInt(offsetEl.value, 10);

        quickBtns.forEach(btn => {
            const btnOffset = parseInt(btn.getAttribute('data-offset'), 10);
            if (currentMode === 'month' && currentOffset === btnOffset) {
                btn.classList.add('active-pill');
            } else {
                btn.classList.remove('active-pill');
            }
        });
    }

    function updatePeriodUI() {
        const mode     = modeEl.value;
        const billDate = billDateEl && billDateEl.value ? billDateEl.value : '{{ date("Y-m-d") }}';

        monthEl.classList.add('d-none');
        yearEl.classList.add('d-none');
        rangeBox.classList.add('d-none');
        rangeBox.classList.remove('d-flex');

        if (mode === 'month') {
            monthEl.classList.remove('d-none');
            offsetEl.value = calcMonthDiff(billDate, monthEl.value);
            previewEl.innerHTML = `<i class="bi bi-calendar-check me-1"></i> Pemakaian: <strong>${formatYmIndo(monthEl.value)}</strong>`;
        } else if (mode === 'year') {
            yearEl.classList.remove('d-none');
            const targetYm = `${yearEl.value}-01`;
            offsetEl.value = calcMonthDiff(billDate, targetYm);
            previewEl.innerHTML = `<i class="bi bi-calendar-check me-1"></i> Pemakaian: <strong>Tahun ${yearEl.value}</strong>`;
        } else if (mode === 'range') {
            rangeBox.classList.remove('d-none');
            rangeBox.classList.add('d-flex');
            offsetEl.value = calcMonthDiff(billDate, startEl.value);
            previewEl.innerHTML = `<i class="bi bi-calendar-range me-1"></i> Pemakaian: <strong>${formatYmIndo(startEl.value)} s/d ${formatYmIndo(endEl.value)}</strong>`;
        }

        syncQuickButtonsState();
    }

    // Event tombol pintas cepat (-1 Bln / Bln Tagihan / +1 Bln)
    quickBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const offset   = parseInt(this.getAttribute('data-offset'), 10) || 0;
            const billDate = billDateEl && billDateEl.value ? billDateEl.value : '{{ date("Y-m-d") }}';
            const [y, m]   = billDate.split('-').map(Number);

            const targetDate = new Date(y, (m - 1) + offset, 1);
            const targetYm   = `${targetDate.getFullYear()}-${String(targetDate.getMonth() + 1).padStart(2, '0')}`;

            modeEl.value  = 'month';
            monthEl.value = targetYm;
            updatePeriodUI();
        });
    });

    modeEl.addEventListener('change', updatePeriodUI);
    monthEl.addEventListener('change', updatePeriodUI);
    yearEl.addEventListener('change', updatePeriodUI);
    startEl.addEventListener('change', updatePeriodUI);
    endEl.addEventListener('change', updatePeriodUI);

    if (billDateEl) {
        billDateEl.addEventListener('change', function () {
            if (modeEl.value === 'month' && this.value) {
                const currentOffset = parseInt(offsetEl.value, 10) || 0;
                const [y, m] = this.value.split('-').map(Number);
                const targetDate = new Date(y, (m - 1) + currentOffset, 1);
                monthEl.value = `${targetDate.getFullYear()}-${String(targetDate.getMonth() + 1).padStart(2, '0')}`;
            }
            updatePeriodUI();
        });
    }

    updatePeriodUI();
});

// Buka kembali tombol jika user menekan tombol Back di browser
window.addEventListener('pageshow', function(event) {
    if (event.persisted) {
        $('#btnSubmitForm').prop('disabled', false).html('<i class="bi bi-save2 fs-5 me-2"></i> Simpan Revisi');
    }
});

$(document).ready(function() {

    function initSelect2() {
        $('.select2-single').select2({ theme: 'bootstrap-5', width: '100%' });
        $('.select2-item').select2({ theme: 'bootstrap-5', width: '100%' });
        $('.select2-charge').select2({ theme: 'bootstrap-5', width: '100%' });
        $('.select2-discount').select2({ theme: 'bootstrap-5', width: '100%' });
        $('.select2-vendor').select2({ theme: 'bootstrap-5', width: '100%', tags: true, placeholder: "Cari atau ketik Vendor..." });
    }
    initSelect2();

    // Format angka mendukung bilangan bulat maupun desimal (misal: 665.470,53 atau 665.471)
    function formatNumber(num) {
        if (isNaN(num) || num === null) return '0';
        const rounded = Math.round(num * 100) / 100;
        const parts = rounded.toString().split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        if (parts[1]) {
            parts[1] = parts[1].replace(/0+$/, '');
            return parts[1].length > 0 ? parts.join(',') : parts[0];
        }
        return parts[0];
    }

    function unformatNumber(str) {
        if (typeof str === 'number') return str;
        const cleaned = str.toString().replace(/\./g, '').replace(',', '.').replace(/[^0-9.]/g, '');
        return parseFloat(cleaned) || 0;
    }

    // Fungsi Pembulatan Dinamis dari atribut data-up-step & data-down-step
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

    // INISIALISASI NILAI HARGA DARI DATABASE SAAT LOAD
    $('.price-display, .disc-val-display, .tax-val-display, .charge-display, .ext-disc-display').each(function() {
        let isPercent = false;
        if ($(this).hasClass('disc-val-display')) isPercent = $(this).closest('.input-group').find('.disc-type').val() === 'percent';
        if ($(this).hasClass('tax-val-display')) isPercent = $(this).closest('.input-group').find('.tax-type').val() === 'percent';

        let val = parseFloat($(this).val()) || 0;
        $(this).val(isPercent ? val : formatNumber(val));
    });

    $(document).on('keyup', '.price-display, .disc-val-display, .tax-val-display, .charge-display, .ext-disc-display, #global_tax_val', function() {
        let isPercent = false;

        if ($(this).hasClass('disc-val-display')) {
            isPercent = $(this).closest('.input-group').find('.disc-type').val() === 'percent';
        } else if ($(this).hasClass('tax-val-display')) {
            isPercent = $(this).closest('.input-group').find('.tax-type').val() === 'percent';
        } else if ($(this).attr('id') === 'global_tax_val') {
            isPercent = $('#global_tax_type').val() === 'percent';
        }

        let val = unformatNumber($(this).val());
        if (isPercent && val > 100) val = 100;

        $(this).val(isPercent ? val : formatNumber(val));

        if ($(this).attr('id') !== 'global_tax_val') {
            $(this).siblings('input[type="hidden"]').val(val);
        }
        calculate();
    });

    $(document).on('change', '.disc-type', function() {
        let displayInput = $(this).closest('.input-group').find('input[type="text"]');
        let hiddenInput = $(this).closest('.input-group').find('input[type="hidden"]');
        displayInput.val(0);
        hiddenInput.val(0);
        calculate();
    });

    // ==========================================
    // LOGIKA PAJAK HYBRID (PER ITEM)
    // ==========================================
    $(document).on('change', '.tax-type', function() {
        let container = $(this).closest('.input-group');
        let masterSelect = container.find('.tax-master-select');
        let valDisplay = container.find('.tax-val-display');
        let valReal = container.find('.tax-val-real');

        if ($(this).val() === 'percent') {
            masterSelect.removeClass('d-none');
            if (masterSelect.val() === 'MANUAL_PERCENT') {
                valDisplay.removeClass('d-none');
            } else {
                valDisplay.addClass('d-none');
                let rate = masterSelect.find(':selected').data('rate') || 0;
                valDisplay.val(rate);
                valReal.val(rate);
            }
        } else {
            masterSelect.addClass('d-none');
            valDisplay.removeClass('d-none');
            valDisplay.val(0);
            valReal.val(0);
        }
        calculate();
    });

    $(document).on('change', '.tax-master-select', function() {
        let container = $(this).closest('.input-group');
        let valDisplay = container.find('.tax-val-display');
        let valReal = container.find('.tax-val-real');

        if ($(this).val() === 'MANUAL_PERCENT') {
            valDisplay.removeClass('d-none').val(0);
            valReal.val(0);
            valDisplay.focus();
        } else {
            valDisplay.addClass('d-none');
            let rate = $(this).find(':selected').data('rate') || 0;
            valDisplay.val(rate);
            valReal.val(rate);
        }
        calculate();
    });

    // ==========================================
    // LOGIKA PAJAK HYBRID (GLOBAL)
    // ==========================================
    $('#global_tax_type').change(function() {
        let masterSelect = $('#global_tax_master');
        let valDisplay = $('#global_tax_val');

        if ($(this).val() === 'percent') {
            masterSelect.removeClass('d-none');
            if (masterSelect.val() === 'MANUAL_PERCENT') {
                valDisplay.removeClass('d-none');
            } else {
                valDisplay.addClass('d-none');
            }
        } else {
            masterSelect.addClass('d-none');
            valDisplay.removeClass('d-none').val(0);
        }
    });

    $('#global_tax_master').change(function() {
        let valDisplay = $('#global_tax_val');
        if ($(this).val() === 'MANUAL_PERCENT') {
            valDisplay.removeClass('d-none').val(0).focus();
        } else {
            valDisplay.addClass('d-none');
            let rate = $(this).find(':selected').data('rate') || 0;
            valDisplay.val(rate);
        }
    });

    $('#btnApplyGlobalTax').click(function() {
        let type = $('#global_tax_type').val();
        let masterId = $('#global_tax_master').val();
        let rate = $('#global_tax_master').find(':selected').data('rate') || 0;
        let manualValDisplay = $('#global_tax_val').val();
        let manualValReal = unformatNumber(manualValDisplay);

        if ($('.item-row').length === 0) return;

        $('.item-row').each(function() {
            let rowType = $(this).find('.tax-type');
            let rowMaster = $(this).find('.tax-master-select');
            let rowDisplay = $(this).find('.tax-val-display');
            let rowReal = $(this).find('.tax-val-real');

            rowType.val(type);

            if (type === 'percent') {
                rowMaster.val(masterId).removeClass('d-none');
                if (masterId === 'MANUAL_PERCENT') {
                    rowDisplay.val(manualValDisplay).removeClass('d-none');
                    rowReal.val(manualValReal);
                } else {
                    rowDisplay.val(rate).addClass('d-none');
                    rowReal.val(rate);
                }
            } else {
                rowMaster.addClass('d-none');
                rowDisplay.val(manualValDisplay).removeClass('d-none');
                rowReal.val(manualValReal);
            }
        });

        calculate();

        Swal.fire({
            toast: true, position: 'top-end', icon: 'success',
            title: 'Pajak massal berhasil diterapkan!',
            showConfirmButton: false, timer: 2000
        });
    });

    // ==========================================
    // TAMBAH ITEM DAN BIAYA EKSTRA
    // ==========================================
    $('#addItem').click(function() {
        const container = document.getElementById('itemContainer');
        const index = new Date().getTime();
        const templateSelect = $('#hiddenSelectTemplate').html().replace('INDEX_PLACEHOLDER', index);

        const tr = document.createElement('tr');
        tr.className = 'item-row';
        tr.innerHTML = `
            <td>
                <div class="item-box">
                    <label class="text-xs form-label fw-bold text-muted">Master Item <span class="text-danger">*</span></label>
                    ${templateSelect}

                    <label class="text-xs form-label fw-bold text-muted">Nama di Tagihan <span class="text-danger">*</span></label>
                    <input type="text" name="items[${index}][name_override]" id="name_override_${index}" class="mb-3 form-control form-control-sm fw-bold text-primary" placeholder="Bisa diedit..." required>

                    <label class="text-xs form-label fw-bold text-muted">Spesifikasi Detail</label>
                    <textarea name="items[${index}][description]" class="form-control form-control-sm" rows="2" placeholder="Bisa tekan enter..."></textarea>
                </div>
            </td>
            <td>
                <div class="item-box">
                    <label class="text-xs form-label fw-bold text-muted">Jumlah (Qty) <span class="text-danger">*</span></label>
                    <input type="number" name="items[${index}][qty]" class="mb-3 text-center form-control form-control-sm qty fw-bold" value="1" min="1" step="any">

                    <label class="text-xs form-label fw-bold text-muted">Harga Satuan <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text curr-symbol bg-light text-muted border-end-0">Rp</span>
                        <input type="text" class="form-control price-display text-end fw-bold border-start-0" value="0">
                        <input type="hidden" name="items[${index}][price]" class="price-real" value="0">
                    </div>
                </div>
            </td>
            <td>
                <div class="item-box border-info-subtle">
                    <label class="text-xs form-label fw-bold text-info"><i class="bi bi-plus-circle me-1"></i>Pajak Item</label>
                    <div class="mb-3 input-group input-group-sm">
                        <select name="items[${index}][tax_type]" class="form-select tax-type" style="max-width: 55px; padding-right:5px; padding-left:5px;">
                            <option value="percent" selected>%</option><option value="fixed">Rp</option>
                        </select>
                        <select name="items[${index}][tax_id]" class="form-select tax-master-select fw-bold text-info">
                            <option value="" data-rate="0">- Tanpa Pajak -</option><option value="MANUAL_PERCENT" data-rate="0">Manual (%)</option>
                            @foreach($taxes as $tax)
                                <option value="{{ $tax->id }}" data-rate="{{ (float)$tax->percent }}">{{ $tax->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" class="form-control text-end tax-val-display d-none" value="0">
                        <input type="hidden" name="items[${index}][tax_value]" class="tax-val-real" value="0">
                    </div>

                    <label class="text-xs form-label fw-bold text-danger"><i class="bi bi-dash-circle me-1"></i>Diskon Item</label>
                    <div class="input-group input-group-sm">
                        <select name="items[${index}][discount_type]" class="form-select disc-type" style="max-width: 55px; padding-right:5px; padding-left:5px;">
                            <option value="fixed">Rp</option><option value="percent" selected>%</option>
                        </select>
                        <input type="text" class="form-control text-end disc-val-display text-danger fw-bold" value="0">
                        <input type="hidden" name="items[${index}][discount_value]" class="disc-val-real" value="0">
                    </div>
                </div>
            </td>
            <td class="text-center align-middle">
                <button type="button" class="border shadow-sm btn btn-white text-danger remove-item rounded-circle" title="Hapus Baris"><i class="bi bi-trash"></i></button>
            </td>
        `;
        container.appendChild(tr);
        $(tr).find('.select2-item-template').removeClass('select2-item-template').addClass('select2-item').attr('name', `items[${index}][item_id]`);
        $(tr).find('.select2-item').select2({ theme: 'bootstrap-5', width: '100%' });
        updateSymbols();
    });

    $('#addCharge').click(function() {
        const container = document.getElementById('chargeContainer');
        const index = new Date().getTime();
        const templateSelect = $('#hiddenChargeTemplate').html();

        const div = document.createElement('div');
        div.className = 'charge-row mb-3 pb-3 border-bottom';
        div.innerHTML = `
            ${templateSelect}
            <div class="mb-2 input-group input-group-sm">
                <span class="bg-white input-group-text curr-symbol border-end-0">Rp</span>
                <input type="text" class="form-control charge-display text-end fw-bold border-start-0 text-warning-emphasis" value="0">
                <input type="hidden" name="charges[${index}][amount]" class="charge-real" value="0">
            </div>
            <div class="d-flex">
                <input type="text" name="charges[${index}][note]" class="bg-white form-control form-control-sm me-2" placeholder="Keterangan opsional...">
                <button type="button" class="border btn btn-light btn-sm remove-extra text-danger"><i class="bi bi-trash"></i></button>
            </div>
        `;
        container.appendChild(div);
        $(div).find('.select2-charge-template').removeClass('select2-charge-template').addClass('select2-charge').attr('name', `charges[${index}][charge_type_id]`);
        $(div).find('.select2-charge').select2({ theme: 'bootstrap-5', width: '100%' });
        updateSymbols();
    });

    $('#addDiscount').click(function() {
        const container = document.getElementById('discountContainer');
        const index = new Date().getTime();
        const templateSelect = $('#hiddenDiscountTemplate').html();

        const div = document.createElement('div');
        div.className = 'discount-row mb-3 pb-3 border-bottom';
        div.innerHTML = `
            ${templateSelect}
            <div class="mb-2 input-group input-group-sm">
                <span class="bg-white border-opacity-50 text-danger input-group-text curr-symbol border-end-0 border-danger">Rp</span>
                <input type="text" class="border-opacity-50 form-control ext-disc-display text-end text-danger fw-bold border-start-0 border-danger" value="0">
                <input type="hidden" name="discounts[${index}][amount]" class="ext-disc-real" value="0">
            </div>
            <div class="d-flex">
                <input type="text" name="discounts[${index}][note]" class="bg-white form-control form-control-sm me-2" placeholder="Keterangan potongan...">
                <button type="button" class="border btn btn-light btn-sm remove-extra text-danger"><i class="bi bi-trash"></i></button>
            </div>
        `;
        container.appendChild(div);
        $(div).find('.select2-discount-template').removeClass('select2-discount-template').addClass('select2-discount').attr('name', `discounts[${index}][discount_type_id]`);
        $(div).find('.select2-discount').select2({ theme: 'bootstrap-5', width: '100%' });
        updateSymbols();
    });

    $(document).on('click', '.remove-item', function() {
        if ($('.item-row').length > 1) {
            $(this).closest('.item-row').remove();
            calculate();
        } else {
            Swal.fire('Oops!', 'Minimal harus ada 1 barang/jasa.', 'warning');
        }
    });
    $(document).on('click', '.remove-extra', function() {
        $(this).closest('.charge-row, .discount-row').remove();
        calculate();
    });

    $('#addFile').click(function() {
        $('#attachmentContainer').append(`<div class="mb-2 input-group"><input type="file" name="attachments[]" class="form-control" accept=".pdf,.jpg,.jpeg,.png"><button class="border btn btn-light remove-file text-danger" type="button"><i class="bi bi-x-lg"></i></button></div>`);
    });
    $(document).on('click', '.remove-file', function() { $(this).closest('.input-group').remove(); });

    $('#currency_select').change(updateSymbols);
    function updateSymbols() {
        const symbol = $('#currency_select option:selected').data('symbol') || 'Rp';
        $('.curr-symbol').text(symbol);
        $('.curr-symbol-display').text(symbol);
        $('.disc-type option[value="fixed"], .tax-type option[value="fixed"], #global_tax_type option[value="fixed"]').text(symbol);
    }

    $('#is_recurring').change(function() {
        if ($(this).val() == '1') $('#recurring_setup').removeClass('d-none');
        else $('#recurring_setup').addClass('d-none');
    });

    function calculate() {
        let totalGross = 0, totalItemDisc = 0, totalTax = 0, totalCharge = 0, totalExtDiscount = 0;
        let rawItemsNet = 0, finalItemsNet = 0, firstItemRoundingDiff = 0;
        const roundingMode = $('#rounding_mode').val() || 'none';

        $('.item-row').each(function(index) {
            const qty   = parseFloat($(this).find('.qty').val()) || 0;
            const price = parseFloat($(this).find('.price-real').val()) || 0;
            const gross = qty * price;

            const discVal  = parseFloat($(this).find('.disc-val-real').val()) || 0;
            const discType = $(this).find('.disc-type').val();
            const itemDisc = (discType === 'fixed') ? discVal : (gross * discVal / 100);
            const dpp      = gross - itemDisc;

            const taxVal  = parseFloat($(this).find('.tax-val-real').val()) || 0;
            const taxType = $(this).find('.tax-type').val();
            const itemTax = (taxType === 'fixed') ? taxVal : (dpp * taxVal / 100);

            const rawLineNet   = Math.round((dpp + itemTax) * 100) / 100;
            // Pembulatan HANYA berlaku pada baris item pertama (index === 0)
            const finalLineNet = (index === 0) ? applyRounding(rawLineNet, roundingMode) : rawLineNet;

            if (index === 0) {
                firstItemRoundingDiff = Math.round((finalLineNet - rawLineNet) * 100) / 100;
            }

            totalGross    += gross;
            totalItemDisc += itemDisc;
            totalTax      += itemTax;
            rawItemsNet   += rawLineNet;
            finalItemsNet += finalLineNet;
        });

        $('.charge-row').each(function() { totalCharge += parseFloat($(this).find('.charge-real').val()) || 0; });
        $('.discount-row').each(function() { totalExtDiscount += parseFloat($(this).find('.ext-disc-real').val()) || 0; });

        const rawGrandTotal = Math.max(0, rawItemsNet + totalCharge - totalExtDiscount);
        const grandTotal    = Math.max(0, finalItemsNet + totalCharge - totalExtDiscount);

        $('#display_subtotal').text(formatNumber(totalGross));
        $('#display_item_discount').text(formatNumber(totalItemDisc));
        $('#display_tax').text(formatNumber(totalTax));
        $('#display_charges').text(formatNumber(totalCharge));
        $('#display_extra_discounts').text(formatNumber(totalExtDiscount));
        $('#display_raw_total').text(formatNumber(rawGrandTotal));
        $('#display_grand_total').text(formatNumber(grandTotal));

        // Tampilkan selisih pembulatan item ke-1 secara transparan jika elemen tersedia
        if ($('#display_rounding_diff').length) {
            const prefix = firstItemRoundingDiff > 0 ? '+' : '';
            $('#display_rounding_diff').text(prefix + formatNumber(firstItemRoundingDiff));
        }
    }

    $(document).on('input', '.qty', calculate);
    $(document).on('change', '#rounding_mode', calculate);

    $('#btnSubmitForm').click(function() {
        const form = document.getElementById('billForm');
        if (!form.checkValidity()) { form.reportValidity(); return; }

        Swal.fire({
            title: 'Simpan Revisi Tagihan?',
            text: "Pastikan semua perubahan nominal dan spesifikasi sudah benar.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ffc107',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<span class="text-dark">Ya, Update!</span>',
            reverseButtons: true,
            borderRadius: '1rem'
        }).then((result) => {
            if (result.isConfirmed) {
                $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2 text-dark"></span> <span class="text-dark">Menyimpan...</span>');
                form.submit();
            }
        });
    });

    // ==========================================
    // AUTO FILL NAMA CUSTOM DARI MASTER
    // ==========================================
    window.onOpexItemSelect = function(selectObj, index) {
        if (!selectObj.options || selectObj.selectedIndex < 0) return;
        let selectedOption = selectObj.options[selectObj.selectedIndex];
        let itemNameRaw = selectedOption.text;

        let itemNameSplit = itemNameRaw.split(' - ');
        let cleanName = itemNameSplit.length > 1 ? itemNameSplit.slice(1).join(' - ') : itemNameRaw;

        const targetInput = document.getElementById('name_override_' + index);
        if (!targetInput) return;

        if (selectObj.value !== "") {
            targetInput.value = cleanName;
        } else {
            targetInput.value = "";
        }
    };

    updateSymbols();
    calculate();
});
</script>
@endpush
