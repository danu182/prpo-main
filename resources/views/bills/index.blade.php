@extends('layouts.app')

@push('css')
<style>
    /* ========================================================
       DESKTOP & UMUM
       ======================================================== */
    .kpi-card {
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 0.5rem 1rem rgba(15, 23, 42, 0.08) !important;
    }

    .nav-pills-modern .nav-link {
        color: #64748b;
        font-weight: 600;
        font-size: 0.85rem;
        border-radius: 50rem;
        padding: 0.45rem 1.25rem;
        transition: all 0.25s ease;
    }
    .nav-pills-modern .nav-link:hover:not(.active) {
        background-color: #f1f5f9;
        color: #0f172a;
    }
    .nav-pills-modern .nav-link.active {
        background-color: #0d6efd;
        color: #ffffff;
        box-shadow: 0 4px 10px rgba(13, 110, 253, 0.28);
    }

    .row-number-pill {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        background-color: #f1f5f9;
        color: #475569;
        font-weight: 700;
        font-size: 0.76rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #e2e8f0;
    }

    .table-bills {
        margin-bottom: 0;
    }
    .table-bills thead th {
        background-color: #f8fafc;
        color: #64748b;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        padding: 0.95rem 1rem;
        border-bottom: 1px solid #e2e8f0;
        font-weight: 700;
        border-top: none;
    }
    .table-bills tbody td {
        padding: 0.95rem 1rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
    }
    .table-bills tbody tr.bill-row {
        transition: background-color 0.18s ease;
    }
    .table-bills tbody tr.bill-row:hover {
        background-color: #f8fafc;
    }
    .overdue-row {
        border-left: 4px solid #dc3545;
        background-color: rgba(220, 53, 69, 0.04);
    }
    .normal-row {
        border-left: 4px solid transparent;
    }

    .badge-type-soft {
        font-size: 0.66rem;
        font-weight: 600;
        padding: 0.25em 0.55em;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
    }

    /* ========================================================
       TAMPILAN KARTU RESPONSIF DI LAYAR HP (< 768px)
       ======================================================== */
    @media (max-width: 767.98px) {
        .bills-table-card {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
        }
        .bills-table-responsive {
            padding-bottom: 1rem !important;
            overflow: visible !important;
        }
        .table-bills,
        .table-bills tbody,
        .table-bills tr,
        .table-bills td {
            display: block;
            width: 100%;
        }
        .table-bills thead {
            display: none;
        }
        .table-bills tbody tr.bill-row {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left-width: 4px;
            border-left-color: var(--bill-accent, #0d6efd);
            border-radius: 16px;
            margin-bottom: 0.85rem;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }
        .table-bills tbody tr.bill-row.overdue-row {
            background: #fffafb;
            border-left-color: #dc3545;
        }
        /* Kolom khusus desktop disembunyikan karena digabung ke blok kartu HP */
        .table-bills tbody td.col-desktop-only {
            display: none !important;
        }
        .table-bills tbody td {
            padding: 0.8rem 0.95rem;
            border-bottom: none;
            text-align: left !important;
        }
        .table-bills tbody td.col-vendor-mobile {
            padding-top: 0;
            padding-bottom: 0.75rem;
        }
        .table-bills tbody td.col-action-mobile {
            border-top: 1px solid #f1f5f9;
            background-color: #f8fafc;
            padding: 0.65rem 0.95rem;
        }
        .mobile-bill-header {
            background: linear-gradient(90deg, #f8fafc 0%, #ffffff 100%);
            margin: -0.8rem -0.95rem 0.75rem -0.95rem;
            padding: 0.6rem 0.95rem;
            border-bottom: 1px solid #f1f5f9;
        }
        .mobile-no-badge {
            background-color: #0f172a;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
            border-radius: 6px;
        }
        .mobile-metric-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            margin-top: 0.75rem;
        }
        .mobile-metric-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.5rem 0.65rem;
        }
        .mobile-metric-label {
            font-size: 0.62rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            font-weight: 700;
            display: block;
            margin-bottom: 0.15rem;
        }
        .mobile-vendor-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.55rem 0.75rem;
        }
    }
</style>
@endpush

@section('content')
@php
    $formatMoney = function ($amount, $currCode) use ($currencySymbols) {
        $code = strtoupper($currCode ?: 'IDR');
        $sym  = $currencySymbols[$code] ?? $code;
        $dec  = in_array($code, ['IDR', 'JPY']) ? 0 : 2;
        return $sym . ' ' . number_format((float) $amount, $dec, ',', '.');
    };

    $filterKeys = ['company_id', 'currency', 'vendor', 'status', 'search', 'month', 'year', 'start_date', 'end_date', 'overdue', 'bill_type'];
    $activeFilterCount = collect($filterKeys)->filter(fn($k) => request()->filled($k))->count();
@endphp

<div class="px-2 py-3 px-md-3 py-md-4 container-fluid">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-wallet2 me-2 text-primary"></i>Daftar Tagihan Opex</h4>
            <p class="mb-0 text-muted small">Pantau seluruh tagihan operasional, vendor, dan status pembayaran.</p>
        </div>
        <a href="{{ route('bills.create') }}" class="px-4 shadow-sm btn btn-primary rounded-pill fw-bold text-nowrap">
            <i class="bi bi-plus-lg me-1"></i> Buat Tagihan Baru
        </a>
    </div>

    {{-- KPI SUMMARY CARDS (MULTI-CURRENCY TERPISAH) --}}
    <div class="mb-4 row g-3">
        {{-- CARD 1: TOTAL TAGIHAN --}}
        <div class="col-12 col-md-4">
            <div class="border-0 border-4 shadow-sm card rounded-4 border-start border-primary kpi-card h-100">
                <div class="p-3 card-body d-flex align-items-center justify-content-between">
                    <div class="min-w-0">
                        <div class="mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.68rem;">Total Tagihan (Sesuai Filter)</div>
                        @forelse($summary['total_by_curr'] ?? [] as $currCode => $nominal)
                            <div class="flex-wrap gap-1 d-flex align-items-baseline {{ !$loop->first ? 'mt-1' : '' }}">
                                <h4 class="mb-0 fw-bolder text-dark {{ !$loop->first ? 'fs-5' : '' }}">
                                    {{ $formatMoney($nominal, $currCode) }}
                                </h4>
                                <span class="border badge bg-primary-subtle text-primary border-primary-subtle" style="font-size: 0.65rem;">{{ $currCode }}</span>
                            </div>
                        @empty
                            <h4 class="mb-0 fw-bolder text-dark">Rp 0</h4>
                        @endforelse
                        <div class="mt-1 small text-muted">{{ $summary['total_count'] ?? 0 }} Dokumen ditemukan</div>
                    </div>
                    <div class="flex-shrink-0 p-3 rounded-circle bg-primary-subtle text-primary">
                        <i class="bi bi-receipt fs-4"></i>
                    </div>
                </div>
            </div>
        </div>

        {{-- CARD 2: MENUNGGU PEMBAYARAN (UNPAID) --}}
        <div class="col-12 col-md-4">
            <div class="border-0 border-4 shadow-sm card rounded-4 border-start border-warning kpi-card h-100">
                <div class="p-3 card-body d-flex align-items-center justify-content-between">
                    <div class="min-w-0">
                        <div class="mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.68rem;">Menunggu Pembayaran (Unpaid)</div>
                        @forelse($summary['unpaid_by_curr'] ?? [] as $currCode => $nominal)
                            <div class="flex-wrap gap-1 d-flex align-items-baseline {{ !$loop->first ? 'mt-1' : '' }}">
                                <h4 class="mb-0 fw-bolder text-warning-emphasis {{ !$loop->first ? 'fs-5' : '' }}">
                                    {{ $formatMoney($nominal, $currCode) }}
                                </h4>
                                <span class="border badge bg-warning-subtle text-warning-emphasis border-warning-subtle" style="font-size: 0.65rem;">{{ $currCode }}</span>
                            </div>
                        @empty
                            <h4 class="mb-0 fw-bolder text-warning-emphasis">Rp 0</h4>
                        @endforelse
                        <div class="mt-1 small text-muted">{{ $summary['count_unpaid'] ?? 0 }} Tagihan belum lunas</div>
                    </div>
                    <div class="flex-shrink-0 p-3 rounded-circle bg-warning-subtle text-warning-emphasis">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                </div>
            </div>
        </div>

        {{-- CARD 3: LEWAT JATUH TEMPO (OVERDUE) --}}
        <div class="col-12 col-md-4">
            <a href="{{ route('bills.index', array_merge(request()->query(), ['overdue' => request('overdue') == '1' ? null : '1'])) }}" class="text-decoration-none">
                <div class="border-0 border-4 shadow-sm card rounded-4 border-start border-danger kpi-card h-100 {{ request('overdue') == '1' ? 'bg-danger-subtle' : '' }}">
                    <div class="p-3 card-body d-flex align-items-center justify-content-between">
                        <div class="min-w-0">
                            <div class="mb-1 text-danger small fw-bold text-uppercase" style="font-size: 0.68rem;">
                                Lewat Jatuh Tempo (Overdue)
                                <span class="badge bg-danger ms-1">{{ request('overdue') == '1' ? 'Filter Aktif' : 'Klik Filter' }}</span>
                            </div>
                            @forelse($summary['overdue_by_curr'] ?? [] as $currCode => $nominal)
                                <div class="flex-wrap gap-1 d-flex align-items-baseline {{ !$loop->first ? 'mt-1' : '' }}">
                                    <h4 class="mb-0 fw-bolder text-danger {{ !$loop->first ? 'fs-5' : '' }}">
                                        {{ $formatMoney($nominal, $currCode) }}
                                    </h4>
                                    <span class="border badge bg-danger-subtle text-danger border-danger-subtle" style="font-size: 0.65rem;">{{ $currCode }}</span>
                                </div>
                            @empty
                                <h4 class="mb-0 fw-bolder text-danger">Rp 0</h4>
                            @endforelse
                            <div class="mt-1 small text-danger-emphasis">{{ $summary['count_overdue'] ?? 0 }} Tagihan terlambat bayar</div>
                        </div>
                        <div class="flex-shrink-0 p-3 text-white rounded-circle bg-danger">
                            <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    {{-- NAV TABS & TOMBOL TOGGLE FILTER MOBILE --}}
    <div class="gap-2 mb-3 d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center">
        <ul class="p-1.5 bg-white border shadow-sm nav nav-pills nav-pills-modern rounded-pill d-flex justify-content-between justify-content-md-start">
            <li class="text-center nav-item flex-fill flex-md-grow-0">
                <a class="nav-link {{ request('tab') != 'recurring' ? 'active' : '' }}" href="{{ route('bills.index', request()->except('tab', 'page')) }}">
                    <i class="bi bi-receipt-cutoff me-1"></i> Semua Tagihan
                </a>
            </li>
            <li class="text-center nav-item flex-fill flex-md-grow-0">
                <a class="nav-link {{ request('tab') == 'recurring' ? 'active' : '' }}" href="{{ route('bills.index', array_merge(request()->except('page'), ['tab' => 'recurring'])) }}">
                    <i class="bi bi-arrow-repeat me-1"></i> Langganan Aktif
                </a>
            </li>
        </ul>

        <div class="gap-2 d-flex justify-content-between justify-content-md-end">
            {{-- Tombol buka/tutup filter khusus HP --}}
            <button class="bg-white border shadow-sm btn btn-sm btn-light rounded-pill fw-bold d-md-none flex-grow-1" type="button" data-bs-toggle="collapse" data-bs-target="#mobileFilterCollapse" aria-expanded="{{ $activeFilterCount > 0 ? 'true' : 'false' }}">
                <i class="bi bi-sliders me-1 text-primary"></i> Filter Pencarian
                @if($activeFilterCount > 0)
                    <span class="badge bg-primary rounded-pill ms-1">{{ $activeFilterCount }}</span>
                @endif
            </button>

            @if($activeFilterCount > 0)
                <a href="{{ route('bills.index', ['tab' => request('tab')]) }}" class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold text-nowrap">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                </a>
            @endif
        </div>
    </div>

    {{-- CARD FILTER (SELALU TERBUKA DI DESKTOP, BISA DILIPAT DI HP) --}}
    <div class="collapse d-md-block {{ $activeFilterCount > 0 ? 'show' : '' }}" id="mobileFilterCollapse">
        <div class="mb-4 border shadow-sm card rounded-4 bg-light border-secondary-subtle">
            <div class="p-3 card-body">
                <form action="{{ route('bills.index') }}" method="GET">
                    @if(request()->has('tab')) <input type="hidden" name="tab" value="{{ request('tab') }}"> @endif
                    @if(request()->has('overdue')) <input type="hidden" name="overdue" value="{{ request('overdue') }}"> @endif

                    {{-- BARIS 1: FILTER ATRIBUT --}}
                    <div class="mb-2 row g-2 align-items-end">
                        <div class="col-12 col-md-3">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">PT / PERUSAHAAN</label>
                            <select name="company_id" class="border-0 shadow-sm form-select form-select-sm">
                                <option value="">-- Semua Perusahaan --</option>
                                @foreach($companies as $company)
                                    <option value="{{ $company->id }}" {{ request('company_id') == $company->id ? 'selected' : '' }}>
                                        {{ $company->code ? '['.$company->code.'] ' : '' }}{{ $company->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">JENIS TAGIHAN</label>
                            <select name="bill_type" class="border-0 shadow-sm form-select form-select-sm">
                                <option value="">-- Semua Jenis --</option>
                                <option value="parent" {{ request('bill_type') == 'parent' ? 'selected' : '' }}>Induk Berulang</option>
                                <option value="auto" {{ request('bill_type') == 'auto' ? 'selected' : '' }}>Auto-Recurring</option>
                                <option value="manual" {{ request('bill_type') == 'manual' ? 'selected' : '' }}>Manual (Sekali)</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">STATUS</label>
                            <select name="status" class="border-0 shadow-sm form-select form-select-sm">
                                <option value="">-- Semua Status --</option>
                                <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>DRAFT</option>
                                <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>PENDING</option>
                                <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>APPROVED</option>
                                <option value="partial" {{ request('status') == 'partial' ? 'selected' : '' }}>PARTIAL</option>
                                <option value="paid" {{ request('status') == 'paid' ? 'selected' : '' }}>PAID</option>
                                <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>REJECTED</option>
                            </select>
                        </div>

                        <div class="col-4 col-md-1">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">VALAS</label>
                            <select name="currency" class="border-0 shadow-sm form-select form-select-sm fw-semibold">
                                <option value="">Semua</option>
                                @foreach($availableCurrencies ?? [] as $curr)
                                    <option value="{{ $curr }}" {{ strtoupper(request('currency')) === $curr ? 'selected' : '' }}>{{ $curr }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-8 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">VENDOR / SUPPLIER</label>
                            <input type="text" name="vendor" class="border-0 shadow-sm form-control form-control-sm"
                                   placeholder="Nama vendor..." value="{{ request('vendor') }}">
                        </div>

                        <div class="col-12 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">PENCARIAN CEPAT</label>
                            <div class="rounded shadow-sm input-group input-group-sm">
                                <span class="bg-white border-0 input-group-text text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" name="search" class="border-0 form-control ps-0"
                                       placeholder="No / Judul..." value="{{ request('search') }}">
                            </div>
                        </div>
                    </div>

                    {{-- BARIS 2: FILTER WAKTU --}}
                    <div class="pt-2 mt-2 border-top row g-2 align-items-end">
                        <div class="col-12 col-md-2">
                            <label class="mb-1 small fw-bold text-primary" style="font-size: 0.7rem;"><i class="bi bi-calendar-event me-1"></i>ACUAN TANGGAL</label>
                            <select name="date_type" class="border-0 shadow-sm form-select form-select-sm fw-semibold text-dark">
                                <option value="invoice_date" {{ request('date_type', 'invoice_date') == 'invoice_date' ? 'selected' : '' }}>Tgl Tagihan (Invoice)</option>
                                <option value="due_date" {{ request('date_type') == 'due_date' ? 'selected' : '' }}>Tgl Jatuh Tempo</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">BULAN</label>
                            <select name="month" id="filter_month" class="border-0 shadow-sm form-select form-select-sm">
                                <option value="">-- Semua Bulan --</option>
                                @php
                                    $months = [
                                        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                                    ];
                                @endphp
                                @foreach($months as $num => $name)
                                    <option value="{{ $num }}" {{ request('month') == $num ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">TAHUN</label>
                            <select name="year" id="filter_year" class="border-0 shadow-sm form-select form-select-sm">
                                <option value="">-- Semua Tahun --</option>
                                @foreach($availableYears as $yr)
                                    <option value="{{ $yr }}" {{ request('year') == $yr ? 'selected' : '' }}>{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">DARI TANGGAL</label>
                            <input type="date" name="start_date" id="filter_start_date" class="border-0 shadow-sm form-control form-control-sm" value="{{ request('start_date') }}">
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="mb-1 small fw-bold text-muted" style="font-size: 0.7rem;">SAMPAI TANGGAL</label>
                            <input type="date" name="end_date" id="filter_end_date" class="border-0 shadow-sm form-control form-control-sm" value="{{ request('end_date') }}">
                        </div>

                        <div class="col-12 col-md-2">
                            <button type="submit" class="shadow-sm btn btn-dark btn-sm w-100 fw-bold">
                                <i class="bi bi-funnel-fill me-1"></i> Terapkan Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- CARD TABEL DATA --}}
    <div class="border-0 shadow-sm card rounded-4 bills-table-card">
        <div class="table-responsive bills-table-responsive" style="padding-bottom: 110px;">
            <table class="table align-middle table-bills">
                <thead>
                    <tr>
                        <th class="text-center ps-3" width="5%">No</th>
                        <th width="17%">No. Dokumen</th>
                        <th width="22%">Judul Tagihan</th>
                        <th width="18%">Vendor &amp; PT</th>
                        <th class="text-end" width="13%">Nominal</th>
                        <th class="text-center" width="12%">Jatuh Tempo</th>
                        <th class="text-center" width="8%">Status</th>
                        <th class="pe-3 text-end" width="5%">Aksi</th>
                    </tr>
                </thead>
                <tbody class="border-top-0">
                    @forelse($bills as $bill)
                    @php
                        $rowNumber = (method_exists($bills, 'firstItem') && $bills->firstItem() !== null)
                            ? ($bills->firstItem() + $loop->index)
                            : $loop->iteration;

                        $statusSlug  = optional($bill->status)->slug ?? 'unknown';
                        $statusName  = optional($bill->status)->name ?? 'UNKNOWN';
                        $statusColor = optional($bill->status)->color ?? 'secondary';

                        $dueDate   = $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->startOfDay() : null;
                        $today     = now()->startOfDay();
                        $isUnpaid  = !in_array($statusSlug, ['paid', 'rejected', 'cancelled']);
                        $isOverdue = $dueDate && $dueDate->lt($today) && $isUnpaid;
                        $daysDiff  = $dueDate ? $today->diffInDays($dueDate, false) : null;

                        $billSig = strtolower(trim(($bill->title ?? '') . '|' . ($bill->vendor_name ?? '') . '|' . ($bill->company_id ?? '')));
                        $isAutoChild = !$bill->is_recurring && (
                            !empty($bill->parent_id)
                            || !empty($bill->parent_bill_id)
                            || str_contains(strtolower($bill->notes ?? ''), 'otomatis')
                            || str_contains(strtolower($bill->notes ?? ''), 'recurring')
                            || str_contains(strtolower($bill->description ?? ''), 'otomatis')
                            || (isset($recurringSignatures) && in_array($billSig, $recurringSignatures))
                        );

                        $bCurr    = strtoupper($bill->currency ?: 'IDR');
                        $bDec     = in_array($bCurr, ['IDR', 'JPY']) ? 0 : 2;
                        $cleanTitle = str_ireplace('Tagihan Opex - ', '', $bill->title ?? '-');

                        $accentMap = [
                            'success'   => '#198754',
                            'primary'   => '#0d6efd',
                            'info'      => '#0dcaf0',
                            'warning'   => '#ffc107',
                            'danger'    => '#dc3545',
                            'secondary' => '#6c757d',
                        ];
                        $accentHex = $isOverdue ? '#dc3545' : ($accentMap[$statusColor] ?? '#0d6efd');
                    @endphp
                    <tr class="bill-row {{ $isOverdue ? 'overdue-row' : 'normal-row' }}" style="--bill-accent: {{ $accentHex }};">

                        {{-- KOLOM 0: NOMOR URUT (DESKTOP) --}}
                        <td class="text-center ps-3 col-desktop-only">
                            <span class="row-number-pill">{{ $rowNumber }}</span>
                        </td>

                        {{-- KOLOM 1: NO DOKUMEN & TANGGAL (SEKALIGUS HEADER + JUDUL + KPI DI HP) --}}
                        <td>
                            {{-- HEADER KARTU KHUSUS MOBILE --}}
                            <div class="d-flex d-md-none justify-content-between align-items-center mobile-bill-header">
                                <div class="gap-2 d-flex align-items-center">
                                    <span class="mobile-no-badge">#{{ $rowNumber }}</span>
                                    <a href="{{ route('bills.show', $bill->bill_number) }}" class="fw-bold text-primary text-decoration-none" style="font-size: 0.8rem;">
                                        {{ $bill->bill_number }}
                                    </a>
                                </div>
                                <span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }} border border-{{ $statusColor }} rounded-pill px-2 py-1 text-uppercase" style="font-size: 0.65rem;">
                                    {{ $statusName }}
                                </span>
                            </div>

                            {{-- LINK NO DOKUMEN DESKTOP --}}
                            <a href="{{ route('bills.show', $bill->bill_number) }}" class="mb-1 d-none d-md-block fw-bold text-decoration-none text-primary">
                                {{ $bill->bill_number }}
                            </a>

                            {{-- JUDUL & DESKRIPSI KHUSUS MOBILE --}}
                            <div class="mb-2 d-md-none">
                                <a href="{{ route('bills.show', $bill->bill_number) }}" class="fw-bold text-dark text-decoration-none d-block fs-6 text-break">
                                    {{ $cleanTitle }}
                                </a>
                                @if(!empty($bill->description))
                                    <div class="small text-muted text-break mt-0.5" style="font-size: 0.78rem;">
                                        {{ \Illuminate\Support\Str::limit($bill->description, 90) }}
                                    </div>
                                @endif
                            </div>

                            {{-- TANGGAL INVOICE & BADGE JENIS TAGIHAN --}}
                            <div class="flex-wrap gap-2 d-flex align-items-center">
                                <span class="small text-muted" style="font-size: 0.76rem;">
                                    <i class="bi bi-calendar-check me-1"></i>{{ \Carbon\Carbon::parse($bill->invoice_date)->format('d M Y') }}
                                </span>

                                @if($bill->is_recurring)
                                    <span class="border badge-type-soft bg-info-subtle text-info-emphasis border-info-subtle" title="Tagihan Induk Langganan Aktif (Setiap {{ $bill->recurring_interval }} {{ $bill->recurring_period }})">
                                        <i class="bi bi-arrow-repeat me-1"></i>Induk Berulang
                                    </span>
                                @elseif($isAutoChild)
                                    <span class="border badge-type-soft" style="background-color: #f3e8ff; color: #6b21a8; border-color: #d8b4fe !important;" title="Dibuat otomatis oleh sistem dari siklus berulang">
                                        <i class="bi bi-robot me-1"></i>Auto-Recurring
                                    </span>
                                @else
                                    <span class="border badge-type-soft bg-light text-secondary border-secondary-subtle" title="Dibuat secara manual tanpa perulangan">
                                        <i class="bi bi-pencil-square me-1"></i>Manual
                                    </span>
                                @endif
                            </div>

                            {{-- KOTAK NOMINAL & JATUH TEMPO KHUSUS MOBILE --}}
                            <div class="d-grid d-md-none mobile-metric-grid">
                                <div class="mobile-metric-box">
                                    <span class="mobile-metric-label"><i class="bi bi-cash-stack me-1 text-primary"></i>Nominal Tagihan</span>
                                    <span class="fw-bolder text-dark d-block" style="font-size: 0.85rem;">
                                        {{ $bCurr }} {{ number_format($bill->amount, $bDec, ',', '.') }}
                                    </span>
                                </div>
                                <div class="mobile-metric-box">
                                    <span class="mobile-metric-label"><i class="bi bi-alarm me-1 {{ $isOverdue ? 'text-danger' : 'text-secondary' }}"></i>Jatuh Tempo</span>
                                    <span class="fw-bold d-block {{ $isOverdue ? 'text-danger' : 'text-dark' }}" style="font-size: 0.8rem;">
                                        {{ $dueDate ? $dueDate->format('d M Y') : '-' }}
                                    </span>
                                    @if($dueDate && $isUnpaid)
                                        @if($daysDiff < 0)
                                            <span class="mt-1 badge bg-danger" style="font-size: 0.6rem;">Telat {{ abs($daysDiff) }} Hari</span>
                                        @elseif($daysDiff == 0)
                                            <span class="mt-1 badge bg-warning text-dark" style="font-size: 0.6rem;">Jatuh Tempo Hari Ini</span>
                                        @elseif($daysDiff <= 7)
                                            <span class="mt-1 border badge bg-warning-subtle text-warning-emphasis border-warning" style="font-size: 0.6rem;">H-{{ $daysDiff }}</span>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </td>

                        {{-- KOLOM 2: JUDUL TAGIHAN (DESKTOP) --}}
                        <td class="col-desktop-only">
                            <div class="mb-1 fw-bold text-dark text-wrap" style="max-width: 260px;" title="{{ $bill->title }}">
                                {{ $cleanTitle }}
                            </div>
                            <div class="small text-muted text-truncate" style="max-width: 260px;" title="{{ $bill->description }}">
                                {{ $bill->description ?: 'Tidak ada keterangan khusus.' }}
                            </div>
                        </td>

                        {{-- KOLOM 3: VENDOR & PT --}}
                        <td class="col-vendor-mobile">
                            <div class="mobile-vendor-box d-md-contents">
                                <div class="mb-1 fw-bold text-dark text-truncate" style="max-width: 220px;" title="{{ $bill->vendor_name }}">
                                    <i class="bi bi-shop text-warning me-1"></i> {{ $bill->vendor_name }}
                                </div>
                                <div class="small text-muted text-truncate" style="max-width: 220px;" title="{{ $bill->company->name ?? '-' }}">
                                    <i class="bi bi-building text-primary me-1"></i> {{ $bill->company->name ?? '-' }}
                                </div>
                            </div>
                        </td>

                        {{-- KOLOM 4: NOMINAL (DESKTOP) --}}
                        <td class="text-end text-nowrap col-desktop-only">
                            <div class="fw-bold text-dark fs-6">
                                {{ $bCurr }} {{ number_format($bill->amount, $bDec, ',', '.') }}
                            </div>
                        </td>

                        {{-- KOLOM 5: JATUH TEMPO (DESKTOP) --}}
                        <td class="text-center col-desktop-only">
                            <div class="small fw-semibold {{ $isOverdue ? 'text-danger' : 'text-dark' }}">
                                {{ $dueDate ? $dueDate->format('d M Y') : '-' }}
                            </div>
                            @if($dueDate && $isUnpaid)
                                @if($daysDiff < 0)
                                    <div class="px-2 mt-1 badge bg-danger" style="font-size: 0.65rem;">Telat {{ abs($daysDiff) }} Hari</div>
                                @elseif($daysDiff == 0)
                                    <div class="px-2 mt-1 badge bg-warning text-dark" style="font-size: 0.65rem;">Jatuh Tempo Hari Ini</div>
                                @elseif($daysDiff <= 7)
                                    <div class="px-2 mt-1 border badge bg-warning-subtle text-warning-emphasis border-warning" style="font-size: 0.65rem;">H-{{ $daysDiff }}</div>
                                @endif
                            @endif
                        </td>

                        {{-- KOLOM 6: STATUS (DESKTOP) --}}
                        <td class="text-center col-desktop-only">
                            <span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }} border border-{{ $statusColor }} rounded-pill px-3 py-2 text-uppercase" style="font-size: 0.7rem;">
                                {{ $statusName }}
                            </span>
                        </td>

                        {{-- KOLOM 7: AKSI --}}
                        <td class="pe-3 text-end col-action-mobile">
                            <div class="gap-2 d-flex justify-content-between justify-content-md-end align-items-center">
                                {{-- Tombol cepat khusus mobile --}}
                                <div class="gap-1 d-flex d-md-none">
                                    <a href="{{ route('bills.show', $bill->bill_number) }}" class="px-3 bg-white border shadow-sm btn btn-sm btn-light rounded-pill fw-semibold text-primary">
                                        <i class="bi bi-eye me-1"></i> Detail
                                    </a>
                                    @if(in_array($statusSlug, ['approved', 'partial']))
                                        <a href="{{ route('payments.process', $bill->bill_number) }}" class="px-3 shadow-sm btn btn-sm btn-success rounded-pill fw-semibold">
                                            <i class="bi bi-cash-coin me-1"></i> Bayar
                                        </a>
                                    @endif
                                </div>

                                <div class="dropdown">
                                    <button class="bg-white border shadow-sm btn btn-light btn-sm rounded-circle" type="button" data-bs-toggle="dropdown" data-bs-boundary="window">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="py-2 border-0 shadow dropdown-menu dropdown-menu-end rounded-3">
                                        <li>
                                            <a class="py-2 dropdown-item" href="{{ route('bills.show', $bill->bill_number) }}">
                                                <i class="bi bi-eye me-2 text-primary"></i> Lihat Detail
                                            </a>
                                        </li>
                                        <li>
                                            <a class="py-2 dropdown-item" href="{{ route('bills.print', $bill->bill_number) }}" target="_blank">
                                                <i class="bi bi-printer me-2 text-dark"></i> Cetak Dokumen
                                            </a>
                                        </li>

                                        @if(in_array($statusSlug, ['pending', 'draft', 'rejected']))
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <a class="py-2 dropdown-item" href="{{ route('bills.edit', $bill->bill_number) }}">
                                                    <i class="bi bi-pencil me-2 text-warning"></i> Edit Tagihan
                                                </a>
                                            </li>
                                            <li>
                                                <form action="{{ route('bills.destroy', $bill->bill_number) }}" method="POST" class="form-delete">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="button" class="py-2 dropdown-item text-danger btn-delete">
                                                        <i class="bi bi-trash me-2"></i> Hapus
                                                    </button>
                                                </form>
                                            </li>
                                        @endif

                                        @if(in_array($statusSlug, ['approved', 'partial']))
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <a class="py-2 dropdown-item fw-bold text-success" href="{{ route('payments.process', $bill->bill_number) }}">
                                                    <i class="bi bi-cash-coin me-2"></i> Input Pembayaran
                                                </a>
                                            </li>
                                        @endif
                                    </ul>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-5 text-center text-muted bg-light rounded-4">
                            <i class="mb-3 opacity-50 bi bi-inbox fs-1 d-block"></i>
                            <h6 class="fw-bold">Belum Ada Tagihan</h6>
                            <p class="mb-0 small">Tidak ada data tagihan yang ditemukan atau sesuai dengan filter Anda.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($bills->hasPages())
            <div class="py-3 overflow-auto bg-white card-footer border-top rounded-bottom-4">
                {{ $bills->links() }}
            </div>
        @endif
    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const monthEl = document.getElementById('filter_month');
        const yearEl = document.getElementById('filter_year');
        const startEl = document.getElementById('filter_start_date');
        const endEl = document.getElementById('filter_end_date');

        function clearMonthYear() {
            if (startEl.value || endEl.value) {
                monthEl.value = '';
                yearEl.value = '';
            }
        }

        function clearDateRange() {
            if (monthEl.value || yearEl.value) {
                startEl.value = '';
                endEl.value = '';
            }
        }

        startEl.addEventListener('change', clearMonthYear);
        endEl.addEventListener('change', clearMonthYear);
        monthEl.addEventListener('change', clearDateRange);
        yearEl.addEventListener('change', clearDateRange);
    });

    document.addEventListener('click', function (e) {
        if (e.target.closest('.btn-delete')) {
            const button = e.target.closest('.btn-delete');
            const form = button.closest('.form-delete');

            Swal.fire({
                title: 'Hapus Tagihan?',
                text: "Data tagihan, rincian item, dan lampiran dokumen akan dihapus permanen dan tidak dapat dikembalikan!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="bi bi-trash3-fill me-1"></i> Ya, Hapus Permanen!',
                cancelButtonText: 'Batal',
                reverseButtons: true,
                borderRadius: '1rem'
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Menghapus Data...',
                        allowOutsideClick: false,
                        didOpen: () => { Swal.showLoading() }
                    });
                    form.submit();
                }
            });
        }
    });

    @if(session('success'))
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer)
                toast.addEventListener('mouseleave', Swal.resumeTimer)
            }
        });
        Toast.fire({ icon: 'success', title: "{{ session('success') }}" });
    @endif

    @if(session('error'))
        Swal.fire({
            icon: 'error',
            title: 'Aksi Ditolak!',
            text: "{{ session('error') }}",
            borderRadius: '1rem'
        });
    @endif
</script>
@endpush
