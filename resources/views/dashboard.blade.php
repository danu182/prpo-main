@extends('layouts.app')

@push('css')
<style>
    .widget-card {
        transition: transform 0.25s ease, box-shadow 0.25s ease;
        border-radius: 1rem;
        border: none;
    }
    .widget-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 0.75rem 1.5rem rgba(15, 23, 42, 0.08) !important;
    }
    .icon-box {
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 14px;
        flex-shrink: 0;
    }
    .chart-container {
        position: relative;
        height: 340px;
        width: 100%;
    }
    .curr-pill {
        cursor: pointer;
        transition: all 0.2s ease;
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #475569;
    }
    .curr-pill:hover {
        border-color: #0d6efd;
        color: #0d6efd;
    }
    .curr-pill.active {
        background: #0d6efd;
        border-color: #0d6efd;
        color: #fff;
        box-shadow: 0 4px 10px rgba(13, 110, 253, 0.25);
    }
</style>
@endpush

@section('content')
<div class="px-0 container-fluid">

    {{-- ============================================================== --}}
    {{-- ZONA VVIP: HANYA BISA DILIHAT OLEH BOS & FINANCE               --}}
    {{-- ============================================================== --}}
    @hasanyrole('Super Admin|direktur|manager|Finance')

        {{-- WELCOME HEADER & MULTI-CURRENCY SWITCHER --}}
        <div class="flex-wrap gap-3 mb-4 d-flex justify-content-between align-items-md-center">
            <div>
                <h3 class="mb-1 fw-bold text-dark">Markas Komando (Dashboard)</h3>
                <p class="mb-0 text-muted small">Ringkasan performa finansial terpisah per mata uang: Purchase Order, Tagihan Vendor (A/P), dan Opex.</p>
            </div>

            {{-- Switcher Mata Uang --}}
            <div class="flex-wrap gap-2 p-2 bg-white border shadow-sm d-flex align-items-center rounded-pill">
                <span class="px-2 text-muted small fw-bold">
                    <i class="bi bi-currency-exchange text-primary me-1"></i> Valuasi:
                </span>
                @foreach($availableCurrencies as $currCode)
                    <button type="button"
                        class="px-3 py-1 btn btn-sm rounded-pill fw-bold curr-pill {{ $currCode === $selectedCurrency ? 'active' : '' }}"
                        data-currency="{{ $currCode }}">
                        {{ $currCode }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- 1. WIDGET CARDS (MULTI-CURRENCY TERPISAH) --}}
        <div class="mb-4 row g-3">
            {{-- KARTU 1: TOTAL PO BULAN INI --}}
            <div class="col-md-6 col-xl-3">
                <div class="bg-white shadow-sm card widget-card h-100 border-bottom border-success border-3">
                    <div class="p-4 card-body d-flex flex-column justify-content-between">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="mb-1 text-muted fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                                    Total PO ({{ now()->translatedFormat('M Y') }})
                                </p>
                                <h4 class="mb-0 fw-bolder text-success" id="kpiPoMain" style="font-size: 1.35rem;">
                                    {{ $activeSymbol }} {{ number_format($poBulanIniByCurr[$selectedCurrency] ?? 0, $selectedCurrency === 'IDR' ? 0 : 2, ',', '.') }}
                                </h4>
                            </div>
                            <div class="shadow-sm icon-box bg-success bg-opacity-10 text-success fs-4">
                                <i class="bi bi-cart-check-fill"></i>
                            </div>
                        </div>

                        <div class="pt-2 mt-3 border-top small" id="kpiPoSub">
                            @php $otherPo = collect($poBulanIniByCurr)->except($selectedCurrency)->filter(fn($v) => $v > 0); @endphp
                            @if($otherPo->isNotEmpty())
                                <span class="text-muted">Valas lain: </span>
                                @foreach($otherPo as $c => $val)
                                    <span class="px-2 py-0.5 border badge bg-light text-dark fw-semibold me-1">
                                        {{ $currencySymbols[$c] ?? $c }} {{ number_format($val, $c === 'IDR' ? 0 : 2, ',', '.') }}
                                    </span>
                                @endforeach
                            @else
                                <span class="text-muted" style="font-size: 0.75rem;">Tidak ada PO mata uang lain bulan ini</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- KARTU 2: OPEX BULAN INI --}}
            <div class="col-md-6 col-xl-3">
                <div class="bg-white shadow-sm card widget-card h-100 border-bottom border-primary border-3">
                    <div class="p-4 card-body d-flex flex-column justify-content-between">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="mb-1 text-muted fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                                    OPEX ({{ now()->translatedFormat('M Y') }})
                                </p>
                                <h4 class="mb-0 fw-bolder text-primary" id="kpiOpexMain" style="font-size: 1.35rem;">
                                    {{ $activeSymbol }} {{ number_format($opexBulanIniByCurr[$selectedCurrency] ?? 0, $selectedCurrency === 'IDR' ? 0 : 2, ',', '.') }}
                                </h4>
                            </div>
                            <div class="shadow-sm icon-box bg-primary bg-opacity-10 text-primary fs-4">
                                <i class="bi bi-tools"></i>
                            </div>
                        </div>

                        <div class="pt-2 mt-3 border-top small" id="kpiOpexSub">
                            @php $otherOpex = collect($opexBulanIniByCurr)->except($selectedCurrency)->filter(fn($v) => $v > 0); @endphp
                            @if($otherOpex->isNotEmpty())
                                <span class="text-muted">Valas lain: </span>
                                @foreach($otherOpex as $c => $val)
                                    <span class="px-2 py-0.5 border badge bg-light text-dark fw-semibold me-1">
                                        {{ $currencySymbols[$c] ?? $c }} {{ number_format($val, $c === 'IDR' ? 0 : 2, ',', '.') }}
                                    </span>
                                @endforeach
                            @else
                                <span class="text-muted" style="font-size: 0.75rem;">Tidak ada OPEX mata uang lain bulan ini</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- KARTU 3: HUTANG A/P (VENDOR) --}}
            <div class="col-md-6 col-xl-3">
                <div class="bg-white shadow-sm card widget-card h-100 border-bottom border-warning border-3">
                    <div class="p-4 card-body d-flex flex-column justify-content-between">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="mb-1 text-muted fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                                    Sisa Hutang A/P (Vendor)
                                </p>
                                <h4 class="mb-0 fw-bolder text-warning-emphasis" id="kpiApMain" style="font-size: 1.35rem;">
                                    {{ $activeSymbol }} {{ number_format($apUnpaidByCurr[$selectedCurrency] ?? 0, $selectedCurrency === 'IDR' ? 0 : 2, ',', '.') }}
                                </h4>
                            </div>
                            <div class="shadow-sm icon-box bg-warning bg-opacity-10 text-warning fs-4">
                                <i class="bi bi-shop"></i>
                            </div>
                        </div>

                        <div class="pt-2 mt-3 border-top small" id="kpiApSub">
                            @php $otherAp = collect($apUnpaidByCurr)->except($selectedCurrency)->filter(fn($v) => $v > 0); @endphp
                            @if($otherAp->isNotEmpty())
                                <span class="text-muted">Valas lain: </span>
                                @foreach($otherAp as $c => $val)
                                    <span class="px-2 py-0.5 border badge bg-warning-subtle text-warning-emphasis fw-semibold me-1">
                                        {{ $currencySymbols[$c] ?? $c }} {{ number_format($val, $c === 'IDR' ? 0 : 2, ',', '.') }}
                                    </span>
                                @endforeach
                            @else
                                <span class="text-muted" style="font-size: 0.75rem;">Tidak ada hutang A/P mata uang lain</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- KARTU 4: HUTANG OPEX --}}
            <div class="col-md-6 col-xl-3">
                <div class="bg-white shadow-sm card widget-card h-100 border-bottom border-danger border-3">
                    <div class="p-4 card-body d-flex flex-column justify-content-between">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="mb-1 text-muted fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                                    Sisa Hutang OPEX
                                </p>
                                <h4 class="mb-0 fw-bolder text-danger" id="kpiOpexUnpaidMain" style="font-size: 1.35rem;">
                                    {{ $activeSymbol }} {{ number_format($opexUnpaidByCurr[$selectedCurrency] ?? 0, $selectedCurrency === 'IDR' ? 0 : 2, ',', '.') }}
                                </h4>
                            </div>
                            <div class="shadow-sm icon-box bg-danger bg-opacity-10 text-danger fs-4">
                                <i class="bi bi-wallet2"></i>
                            </div>
                        </div>

                        <div class="pt-2 mt-3 border-top small" id="kpiOpexUnpaidSub">
                            @php $otherOpexUnpaid = collect($opexUnpaidByCurr)->except($selectedCurrency)->filter(fn($v) => $v > 0); @endphp
                            @if($otherOpexUnpaid->isNotEmpty())
                                <span class="text-muted">Valas lain: </span>
                                @foreach($otherOpexUnpaid as $c => $val)
                                    <span class="px-2 py-0.5 border badge bg-danger-subtle text-danger fw-semibold me-1">
                                        {{ $currencySymbols[$c] ?? $c }} {{ number_format($val, $c === 'IDR' ? 0 : 2, ',', '.') }}
                                    </span>
                                @endforeach
                            @else
                                <span class="text-muted" style="font-size: 0.75rem;">Tidak ada hutang OPEX mata uang lain</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. CHART AREA UTAMA --}}
        <div class="mb-4 row">
            <div class="col-12">
                <div class="border-0 shadow-sm card rounded-4 h-100">
                    <div class="flex-wrap gap-2 pt-4 pb-0 bg-white border-0 card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-bar-chart-line-fill text-primary me-2"></i>
                            Tren Komparatif: PO vs A/P vs OPEX (Tahun {{ $currentYear ?? date('Y') }})
                        </h6>
                        <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold" id="chartCurrencyBadge">
                            Mata Uang: {{ $selectedCurrency }} ({{ $activeSymbol }})
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="mainChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- 3. AREA MONITORING 3 KOLOM SEJAJAR --}}
        <div class="row g-4">

            {{-- KOLOM 1: OPEX MENUNGGU APPROVAL --}}
            <div class="col-lg-4">
                <div class="border-0 shadow-sm card rounded-4 h-100 border-top border-warning border-3">
                    <div class="pt-4 pb-3 bg-white border-0 card-header d-flex justify-content-between align-items-start border-bottom">
                        <div>
                            <span class="mb-2 border badge bg-primary bg-opacity-10 text-primary border-primary-subtle"><i class="bi bi-tools me-1"></i> Modul OPEX</span>
                            <h6 class="mb-0 fw-bold text-warning-emphasis"><i class="bi bi-hourglass-split me-1"></i> Menunggu Approval</h6>
                            <div class="mt-1 small text-muted" style="font-size: 0.75rem;">Tagihan operasional yang butuh persetujuan.</div>
                        </div>
                        <a href="{{ route('bills.index', ['status' => 'pending']) }}" class="shadow-sm btn btn-sm btn-warning text-dark rounded-pill fw-bold text-nowrap">Semua</a>
                    </div>
                    <div class="p-0 card-body table-responsive">
                        <table class="table mb-0 align-middle table-hover">
                            <thead class="bg-light text-muted small fw-bold">
                                <tr>
                                    <th class="py-3 ps-3">Dokumen</th>
                                    <th class="text-end pe-3">Nominal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pendingBills ?? [] as $bill)
                                    @php
                                        $bCurr = strtoupper($bill->currency ?: 'IDR');
                                        $bSym  = $currencySymbols[$bCurr] ?? $bCurr;
                                        $isAuto = str_contains($bill->description ?? '', 'Tagihan Otomatis (Recurring)');

                                        $currentApproval = \App\Models\DocumentApproval::with('role')
                                            ->where('document_id', $bill->id)
                                            ->where('document_type', get_class($bill))
                                            ->where('status', 'PENDING')
                                            ->orderBy('step_order', 'asc')
                                            ->first();

                                        $waitingFor = $currentApproval ? ($currentApproval->role->name ?? 'Atasan') : 'Review Internal';
                                    @endphp
                                    <tr>
                                        <td class="py-3 ps-3">
                                            <a href="{{ route('bills.show', $bill->bill_number) }}" class="fw-bold text-decoration-none d-block">{{ $bill->bill_number }}</a>
                                            <div class="text-truncate small text-dark fw-medium" style="max-width: 175px;" title="{{ $bill->vendor_name }}">{{ $bill->vendor_name }}</div>
                                            <div class="flex-wrap gap-1 mt-1 d-flex align-items-center">
                                                @if($isAuto)
                                                    <span class="border badge bg-info-subtle text-info-emphasis border-info-subtle" style="font-size: 0.65rem;"><i class="bi bi-robot"></i> Auto</span>
                                                @endif
                                                <span class="fw-bold text-warning-emphasis" style="font-size: 0.68rem;">
                                                    <i class="bi bi-person-fill-exclamation"></i> {{ strtoupper($waitingFor) }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-end fw-bold text-dark pe-3 text-nowrap">
                                            <span class="px-1.5 py-0.5 border badge bg-light text-secondary me-1" style="font-size: 0.65rem;">{{ $bCurr }}</span>
                                            <div>{{ $bSym }} {{ number_format($bill->amount, $bCurr === 'IDR' ? 0 : 2, ',', '.') }}</div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="py-5 text-center text-muted small">
                                            <i class="mb-2 opacity-50 bi bi-cup-hot fs-3 d-block text-secondary"></i>
                                            Tidak ada dokumen OPEX menunggu approval.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- KOLOM 2: OPEX MENDESAK (BELUM LUNAS) --}}
            <div class="col-lg-4">
                <div class="border-0 shadow-sm card rounded-4 h-100 border-top border-danger border-3">
                    <div class="pt-4 pb-3 bg-white border-0 card-header d-flex justify-content-between align-items-start border-bottom">
                        <div>
                            <span class="mb-2 border badge bg-primary bg-opacity-10 text-primary border-primary-subtle"><i class="bi bi-tools me-1"></i> Modul OPEX</span>
                            <h6 class="mb-0 fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i> Mendesak (OPEX)</h6>
                            <div class="mt-1 small text-muted" style="font-size: 0.75rem;">Tagihan operasional mendekati jatuh tempo.</div>
                        </div>
                        <a href="{{ route('bills.index') }}" class="shadow-sm btn btn-sm btn-danger rounded-pill fw-bold text-nowrap">Semua</a>
                    </div>
                    <div class="p-0 card-body table-responsive">
                        <table class="table mb-0 align-middle table-hover">
                            <thead class="bg-light text-muted small fw-bold">
                                <tr>
                                    <th class="py-3 ps-3">Tagihan &amp; Jatuh Tempo</th>
                                    <th class="text-end pe-3">Sisa Hutang</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($urgentBills ?? [] as $bill)
                                    @php
                                        $bCurr = strtoupper($bill->currency ?: 'IDR');
                                        $bSym  = $currencySymbols[$bCurr] ?? $bCurr;
                                        $sisa  = max(0, $bill->amount - $bill->payments->sum('amount_paid'));
                                        $isOverdue = $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->isPast() : false;
                                    @endphp
                                    <tr>
                                        <td class="py-3 ps-3">
                                            <a href="{{ route('bills.show', $bill->bill_number) }}" class="fw-bold text-decoration-none d-block">{{ $bill->bill_number }}</a>
                                            <div class="text-truncate small text-muted" style="max-width: 170px;" title="{{ $bill->vendor_name }}">{{ $bill->vendor_name }}</div>
                                            <div class="mt-1">
                                                <span class="{{ $isOverdue ? 'badge bg-danger text-white' : 'text-secondary fw-semibold small' }}" style="font-size: 0.7rem;">
                                                    <i class="bi bi-calendar-event me-1"></i>{{ $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->format('d M Y') : '-' }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-end fw-bold text-danger pe-3 text-nowrap">
                                            <span class="px-1.5 py-0.5 border badge bg-light text-secondary me-1" style="font-size: 0.65rem;">{{ $bCurr }}</span>
                                            <div>{{ $bSym }} {{ number_format($sisa, $bCurr === 'IDR' ? 0 : 2, ',', '.') }}</div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="py-5 text-center text-muted small">
                                            <i class="mb-2 opacity-50 bi bi-check-circle fs-3 d-block text-success"></i>
                                            Tidak ada hutang OPEX mendesak.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- KOLOM 3: INVOICE VENDOR (A/P) SIAP BAYAR --}}
            <div class="col-lg-4">
                <div class="border-0 shadow-sm card rounded-4 h-100 border-top border-info border-3">
                    <div class="pt-4 pb-3 bg-white border-0 card-header d-flex justify-content-between align-items-start border-bottom">
                        <div>
                            <span class="mb-2 border badge bg-info bg-opacity-10 text-info-emphasis border-info-subtle"><i class="bi bi-shop me-1"></i> Modul Vendor (A/P)</span>
                            <h6 class="mb-0 fw-bold text-info-emphasis"><i class="bi bi-cash-stack me-1"></i> Siap Bayar (A/P)</h6>
                            <div class="mt-1 small text-muted" style="font-size: 0.75rem;">Invoice vendor disetujui &amp; menunggu pembayaran.</div>
                        </div>
                        <a href="{{ route('vendor-invoices.index', ['status' => 'pending']) }}" class="text-white shadow-sm btn btn-sm btn-info rounded-pill fw-bold text-nowrap">Semua</a>
                    </div>
                    <div class="p-0 card-body table-responsive">
                        <table class="table mb-0 align-middle table-hover">
                            <thead class="bg-light text-muted small fw-bold">
                                <tr>
                                    <th class="py-3 ps-3">Invoice &amp; Jatuh Tempo</th>
                                    <th class="text-end pe-3">Sisa Hutang</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($urgentApBills as $inv)
                                    @php
                                        $iCurr      = strtoupper($inv->currency ?? 'IDR');
                                        $iSym       = $currencySymbols[$iCurr] ?? $iCurr;
                                        $totalPaid  = $inv->payments->sum('amount');
                                        $sisaHutang = max(0, $inv->grand_total - $totalPaid);
                                        $isApOverdue = $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->isPast() : false;
                                    @endphp
                                    <tr>
                                        <td class="py-3 ps-3">
                                            <a href="{{ route('vendor-invoices.show', $inv->invoice_number) }}" class="fw-bold text-decoration-none d-block">{{ $inv->invoice_number }}</a>
                                            <div class="text-truncate small text-muted" style="max-width: 170px;" title="{{ optional($inv->vendor)->name }}">{{ optional($inv->vendor)->name }}</div>
                                            <div class="mt-1">
                                                <span class="{{ $isApOverdue ? 'badge bg-danger text-white' : 'text-secondary fw-semibold small' }}" style="font-size: 0.7rem;">
                                                    <i class="bi bi-calendar-event me-1"></i>{{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d M Y') : '-' }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="px-1.5 py-0.5 border badge bg-light text-secondary me-1" style="font-size: 0.65rem;">{{ $iCurr }}</span>
                                            <div class="fw-bolder text-danger">{{ $iSym }} {{ number_format($sisaHutang, $iCurr === 'IDR' ? 0 : 2, ',', '.') }}</div>
                                            @if($totalPaid > 0)
                                                <div class="text-muted" style="font-size: 0.65rem;">
                                                    Total: {{ $iSym }} {{ number_format($inv->grand_total, $iCurr === 'IDR' ? 0 : 2, ',', '.') }}
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="py-5 text-center text-muted small">
                                            <i class="mb-2 opacity-50 bi bi-check-circle fs-3 d-block text-success"></i>
                                            Tidak ada tagihan vendor siap bayar.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

    {{-- ============================================================== --}}
    {{-- ZONA STAFF: TAMPILAN KHUSUS KARYAWAN BIASA / PURCHASING / GUDANG --}}
    {{-- ============================================================== --}}
    @else

        <div class="mt-5 row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="p-5 text-center bg-white border-0 shadow-sm card rounded-4">
                    <div class="mb-4">
                        <div class="d-inline-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-circle" style="width: 100px; height: 100px;">
                            <i class="bi bi-person-bounding-box" style="font-size: 3rem;"></i>
                        </div>
                    </div>
                    <h3 class="fw-bold text-dark">Selamat Datang, {{ auth()->user()->name }}!</h3>
                    <p class="mt-2 mb-4 text-muted fs-6 px-md-4">
                        Ini adalah portal internal ProcureApp. Melalui portal ini, Anda dapat mengajukan permintaan barang operasional (Purchase Request) dan memantau status persetujuannya.
                    </p>

                    <div class="flex-wrap gap-3 d-flex justify-content-center">
                        @can('view_pr')
                        <a href="{{ route('pr.index') }}" class="px-4 py-2 shadow-sm btn btn-primary rounded-pill fw-bold">
                            <i class="bi bi-cart-plus me-2"></i> Ajukan Permintaan (PR)
                        </a>
                        @endcan

                        <a href="{{ route('profile.edit') }}" class="px-4 py-2 border shadow-sm btn btn-light rounded-pill fw-bold text-dark">
                            <i class="bi bi-gear me-2"></i> Pengaturan Profil
                        </a>
                    </div>
                </div>
            </div>
        </div>

    @endhasanyrole

</div>
@endsection

@push('scripts')
@hasanyrole('Super Admin|direktur|manager|Finance')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const canvas = document.getElementById('mainChart');
    if (!canvas) return;

    const labels       = @json($chartBulan ?? []);
    const chartsByCurr = @json($chartsByCurr ?? []);
    const symbols      = @json($currencySymbols ?? []);
    const poByCurr     = @json($poBulanIniByCurr ?? []);
    const opexByCurr   = @json($opexBulanIniByCurr ?? []);
    const apByCurr     = @json($apUnpaidByCurr ?? []);
    const opexUnpCurr  = @json($opexUnpaidByCurr ?? []);
    const allCurrs     = @json($availableCurrencies ?? ['IDR']);

    let activeCurrency = @json($selectedCurrency ?? 'IDR');

    function formatMoney(amount, curr) {
        const sym = symbols[curr] || curr;
        const decimals = (curr === 'IDR' || curr === 'JPY') ? 0 : 2;
        return sym + ' ' + Number(amount || 0).toLocaleString('id-ID', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    }

    function renderOtherCurrencies(mapObj, activeCurr, badgeClass, emptyText) {
        const others = allCurrs.filter(c => c !== activeCurr && Number(mapObj[c] || 0) > 0);
        if (others.length === 0) {
            return `<span class="text-muted" style="font-size: 0.75rem;">${emptyText}</span>`;
        }
        let html = `<span class="text-muted">Valas lain: </span>`;
        others.forEach(c => {
            html += `<span class="px-2 py-0.5 border badge ${badgeClass} fw-semibold me-1">${formatMoney(mapObj[c], c)}</span>`;
        });
        return html;
    }

    function updateKpiCards(curr) {
        document.getElementById('kpiPoMain').textContent         = formatMoney(poByCurr[curr] || 0, curr);
        document.getElementById('kpiOpexMain').textContent       = formatMoney(opexByCurr[curr] || 0, curr);
        document.getElementById('kpiApMain').textContent         = formatMoney(apByCurr[curr] || 0, curr);
        document.getElementById('kpiOpexUnpaidMain').textContent = formatMoney(opexUnpCurr[curr] || 0, curr);

        document.getElementById('kpiPoSub').innerHTML         = renderOtherCurrencies(poByCurr, curr, 'bg-light text-dark', 'Tidak ada PO mata uang lain bulan ini');
        document.getElementById('kpiOpexSub').innerHTML       = renderOtherCurrencies(opexByCurr, curr, 'bg-light text-dark', 'Tidak ada OPEX mata uang lain bulan ini');
        document.getElementById('kpiApSub').innerHTML         = renderOtherCurrencies(apByCurr, curr, 'bg-warning-subtle text-warning-emphasis', 'Tidak ada hutang A/P mata uang lain');
        document.getElementById('kpiOpexUnpaidSub').innerHTML = renderOtherCurrencies(opexUnpCurr, curr, 'bg-danger-subtle text-danger', 'Tidak ada hutang OPEX mata uang lain');

        const sym = symbols[curr] || curr;
        document.getElementById('chartCurrencyBadge').textContent = `Mata Uang: ${curr} (${sym})`;
    }

    const initialData = chartsByCurr[activeCurrency] || { symbol: 'Rp', po: [], ap: [], opex: [] };

    const mainChart = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Purchase Orders (PO)',
                    data: initialData.po,
                    backgroundColor: 'rgba(25, 135, 84, 0.85)',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.78
                },
                {
                    label: 'Tagihan Vendor (A/P)',
                    data: initialData.ap,
                    backgroundColor: 'rgba(255, 193, 7, 0.85)',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.78
                },
                {
                    label: 'Biaya Operasional (OPEX)',
                    data: initialData.opex,
                    backgroundColor: 'rgba(13, 110, 253, 0.85)',
                    borderRadius: 6,
                    barPercentage: 0.72,
                    categoryPercentage: 0.78
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'top',
                    labels: { usePointStyle: true, padding: 20, font: { weight: 'bold' } }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) label += ': ';
                            if (context.parsed.y !== null) {
                                label += formatMoney(context.parsed.y, activeCurrency);
                            }
                            return label;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { borderDash: [5, 5], color: '#e2e8f0' },
                    ticks: {
                        callback: function(value) {
                            const sym = symbols[activeCurrency] || activeCurrency;
                            if (activeCurrency === 'IDR') {
                                if (value >= 1000000000) return sym + ' ' + (value / 1000000000).toFixed(1).replace(/\.0$/, '') + ' M';
                                if (value >= 1000000) return sym + ' ' + (value / 1000000).toFixed(1).replace(/\.0$/, '') + ' Jt';
                                if (value >= 1000) return sym + ' ' + (value / 1000).toFixed(0) + ' Rb';
                            } else {
                                if (value >= 1000000) return sym + ' ' + (value / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
                                if (value >= 1000) return sym + ' ' + (value / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
                            }
                            return sym + ' ' + value;
                        }
                    }
                },
                x: { grid: { display: false } }
            }
        }
    });

    // Event klik tombol pill mata uang
    document.querySelectorAll('.curr-pill').forEach(btn => {
        btn.addEventListener('click', function() {
            const curr = this.getAttribute('data-currency');
            if (curr === activeCurrency) return;

            activeCurrency = curr;

            document.querySelectorAll('.curr-pill').forEach(p => p.classList.remove('active'));
            this.classList.add('active');

            updateKpiCards(curr);

            const ds = chartsByCurr[curr] || { po: [], ap: [], opex: [] };
            mainChart.data.datasets[0].data = ds.po;
            mainChart.data.datasets[1].data = ds.ap;
            mainChart.data.datasets[2].data = ds.opex;
            mainChart.update();
        });
    });
});
</script>
@endhasanyrole
@endpush
