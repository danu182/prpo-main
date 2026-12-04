@extends('layouts.app')

@push('css')
<style>
    /* Transisi halus saat pindah tab */
    .transition-all { transition: all 0.3s ease; }

    /* Efek tombol naik sedikit saat di-hover */
    .btn-hover-lift { transition: transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.2s; }
    .btn-hover-lift:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(0,0,0,.12)!important;
    }

    /* Statistik Card Highlight */
    .stat-card {
        border-radius: 16px;
        border: none;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        background: linear-gradient(145deg, #ffffff 0%, #f8f9fa 100%);
    }
    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0,0,0,0.08) !important;
    }

    /* Modifikasi tabel agar terlihat modern seperti SaaS */
    .po-custom-table {
        border-collapse: separate;
        border-spacing: 0 8px;
        margin-top: -8px;
    }
    .po-custom-table thead th {
        border-bottom: none;
        background-color: transparent !important;
        text-transform: uppercase;
        font-size: 0.75rem;
        letter-spacing: 1px;
        color: #adb5bd;
        padding-bottom: 15px;
    }
    .po-custom-table tbody tr {
        background-color: #ffffff;
        box-shadow: 0 2px 6px rgba(0,0,0,0.02);
        border-radius: 12px;
        transition: all 0.2s ease;
    }
    .po-custom-table tbody tr:hover {
        box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        transform: scale(1.002);
        z-index: 10;
        position: relative;
    }
    .po-custom-table td {
        vertical-align: middle;
        border-top: 1px solid #f1f3f5;
        border-bottom: 1px solid #f1f3f5;
    }
    .po-custom-table td:first-child {
        border-left: 1px solid #f1f3f5;
        border-top-left-radius: 12px;
        border-bottom-left-radius: 12px;
    }
    .po-custom-table td:last-child {
        border-right: 1px solid #f1f3f5;
        border-top-right-radius: 12px;
        border-bottom-right-radius: 12px;
    }

    /* ISOLASI TOTAL: CUSTOM TAB BUTTONS */
    .po-tab-container {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 1.5rem;
    }
    .po-tab-btn {
        border-radius: 50px;
        padding: 0.6rem 1.5rem;
        font-weight: 700;
        color: #6c757d;
        background-color: #f8f9fa;
        border: 1px solid #e9ecef;
        transition: all 0.3s ease;
        cursor: pointer;
        font-size: 1rem;
    }
    .po-tab-btn:hover {
        background-color: #e9ecef;
    }
    .po-tab-btn.active {
        background-color: #0d6efd;
        color: white;
        border-color: #0d6efd;
        box-shadow: 0 4px 10px rgba(13, 110, 253, 0.3);
    }
</style>
@endpush

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- LOGIKA SMART UX: Tentukan tab mana yang harus aktif --}}
    @php
        $hasActiveFilter = request()->hasAny(['search', 'company_id', 'vendor_id', 'status', 'date_from', 'date_to']);
        $activeTab = request('tab', 'pr');
        if (!request()->has('tab')) {
            if (request()->has('po_page') || ($hasActiveFilter && $readyPrs->isEmpty() && $purchaseOrders->isNotEmpty())) {
                $activeTab = 'po';
            } elseif (request('status') && !str_starts_with(request('status'), 'pr_')) {
                $activeTab = 'po';
            }
        }
    @endphp

    {{-- HEADER HALAMAN & TOMBOL DIRECT PO --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-xl-row justify-content-between align-items-xl-center">
        <div>
            <h3 class="mb-1 fw-bolder text-dark" style="letter-spacing: -0.5px;">
                <span class="text-primary me-2"><i class="bi bi-cart-check-fill"></i></span>Kelola Purchase Order
            </h3>
            <div class="text-muted small fw-medium">Pusat kendali konversi PR menjadi dokumen pesanan (PO) resmi ke vendor.</div>
        </div>

        <div>
            <a href="{{ route('po.create_direct') }}" class="px-4 py-2 shadow-sm btn btn-success rounded-pill fw-bold btn-hover-lift d-inline-flex align-items-center justify-content-center" style="white-space: nowrap; height: 46px;">
                <i class="bi bi-lightning-charge-fill me-2 fs-5"></i> Buat PO Langsung
            </a>
        </div>
    </div>

    {{-- BAR PENCARIAN & FILTER MULTI-KRITERIA --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('po.index') }}" method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="tab" id="activeTabInput" value="{{ $activeTab }}">

                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari No. PR / PO / Pemohon</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0 bg-light"
                               placeholder="No PR, No PO, vendor, pemohon..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">PT Penanggung</label>
                    <select name="company_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua PT</option>
                        @foreach($companies as $cmp)
                            <option value="{{ $cmp->id }}" {{ request('company_id') == $cmp->id ? 'selected' : '' }}>
                                {{ $cmp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Vendor Tujuan</label>
                    <select name="vendor_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Vendor</option>
                        @foreach($vendors as $vendor)
                            <option value="{{ $vendor->id }}" {{ request('vendor_id') == $vendor->id ? 'selected' : '' }}>
                                {{ $vendor->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Status / Tipe</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <optgroup label="Antrean PR">
                            <option value="pr_full" {{ request('status') === 'pr_full' ? 'selected' : '' }}>PR Siap PO (Full)</option>
                            <option value="pr_partial" {{ request('status') === 'pr_partial' ? 'selected' : '' }}>PR Parsial (Sisa)</option>
                        </optgroup>
                        <optgroup label="Dokumen PO">
                            <option value="direct_po" {{ request('status') === 'direct_po' ? 'selected' : '' }}>Direct PO (Tanpa PR)</option>
                            @foreach($poStatuses as $st)
                                <option value="{{ $st->slug }}" {{ request('status') === $st->slug ? 'selected' : '' }}>
                                    PO: {{ $st->name }}
                                </option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>

                <div class="col-lg-2 col-md-8">
                    <label class="mb-1 form-label small fw-bold text-muted">Periode Tanggal</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="date_from" class="form-control bg-light" value="{{ request('date_from') }}" title="Dari Tanggal">
                        <input type="date" name="date_to" class="form-control bg-light" value="{{ request('date_to') }}" title="Sampai Tanggal">
                    </div>
                </div>

                <div class="gap-2 col-lg-1 col-md-4 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100" title="Terapkan Filter">
                        <i class="bi bi-funnel-fill"></i>
                    </button>
                    @if($hasActiveFilter)
                        <a href="{{ route('po.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- QUICK STATS CARD --}}
    <div class="mb-4 row g-4">
        <div class="col-md-6 col-lg-4">
            <div class="shadow-sm card stat-card h-100">
                <div class="p-4 card-body d-flex align-items-center">
                    <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 56px; height: 56px;">
                        <i class="bi bi-inbox-fill fs-3"></i>
                    </div>
                    <div>
                        <div class="mb-1 text-muted small fw-bold text-uppercase">Antrean PR Siap PO</div>
                        <h3 class="mb-0 fw-bolder text-dark">{{ $readyPrs->total() ?? $readyPrs->count() }} <span class="fs-6 text-muted fw-normal">Dokumen</span></h3>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="shadow-sm card stat-card h-100">
                <div class="p-4 card-body d-flex align-items-center">
                    <div class="bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 56px; height: 56px;">
                        <i class="bi bi-check-circle-fill fs-3"></i>
                    </div>
                    <div>
                        <div class="mb-1 text-muted small fw-bold text-uppercase">Total PO Terbit {{ $hasActiveFilter ? '(Hasil Filter)' : '(All)' }}</div>
                        <h3 class="mb-0 fw-bolder text-dark">{{ $purchaseOrders->total() ?? $purchaseOrders->count() }} <span class="fs-6 text-muted fw-normal">Dokumen</span></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ALERT NOTIFIKASI ERROR --}}
    @if(session('error'))
        <div class="mb-4 border-0 shadow-sm alert alert-danger alert-dismissible fade show rounded-4 d-flex align-items-center">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-3 text-danger"></i>
            <div class="fw-medium">{{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('success'))
        <div class="mb-4 border-0 shadow-sm alert alert-success alert-dismissible fade show rounded-4 d-flex align-items-center">
            <i class="bi bi-check-circle-fill fs-5 me-3 text-success"></i>
            <div class="fw-medium">{{ session('success') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- TABS NAVIGATION --}}
    <div class="po-tab-container" id="poTabs" role="tablist">
        <button class="po-tab-btn {{ $activeTab == 'pr' ? 'active' : '' }}" id="pr-ready-tab" data-bs-toggle="pill" data-bs-target="#pr-ready" type="button" role="tab" aria-controls="pr-ready" aria-selected="{{ $activeTab == 'pr' ? 'true' : 'false' }}" onclick="document.getElementById('activeTabInput').value='pr'">
            <i class="bi bi-inbox me-1"></i> Antrean PR Siap Proses
            <span class="badge {{ $activeTab == 'pr' ? 'bg-white text-primary' : 'bg-secondary text-white' }} rounded-pill ms-2 shadow-sm">{{ $readyPrs->total() ?? $readyPrs->count() }}</span>
        </button>

        <button class="po-tab-btn {{ $activeTab == 'po' ? 'active' : '' }}" id="po-history-tab" data-bs-toggle="pill" data-bs-target="#po-history" type="button" role="tab" aria-controls="po-history" aria-selected="{{ $activeTab == 'po' ? 'true' : 'false' }}" onclick="document.getElementById('activeTabInput').value='po'">
            <i class="bi bi-clock-history me-1"></i> Riwayat &amp; Draft PO
            <span class="badge {{ $activeTab == 'po' ? 'bg-white text-primary' : 'bg-secondary text-white' }} rounded-pill ms-2 shadow-sm">{{ $purchaseOrders->total() ?? $purchaseOrders->count() }}</span>
        </button>
    </div>

    {{-- TAB CONTENT --}}
    <div class="tab-content" id="poTabsContent">

        {{-- ======================================================== --}}
        {{-- TAB 1: DAFTAR PR SIAP DIPROSES                           --}}
        {{-- ======================================================== --}}
        <div class="tab-pane fade {{ $activeTab == 'pr' ? 'show active' : '' }}" id="pr-ready" role="tabpanel" aria-labelledby="pr-ready-tab">
            @if($readyPrs->count() > 0)
                <div class="px-1 pb-3 table-responsive">
                    <table class="table align-middle po-custom-table w-100">
                        <thead>
                            <tr>
                                <th class="ps-4" width="20%">No. Dokumen PR</th>
                                <th width="20%">PT Penanggung / Dept</th>
                                <th width="15%" class="text-center">Status PR</th>
                                <th width="15%">Disetujui Pada</th>
                                <th width="15%">Target Selesai</th>
                                <th class="text-center pe-4" width="15%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($readyPrs as $index => $pr)
                                @php
                                    $needDate = \Carbon\Carbon::parse($pr->need_date);
                                    $isUrgent = $needDate->isPast() || $needDate->diffInDays(now()) <= 3;
                                    $prStatusSlug = strtolower(optional($pr->status)->slug);
                                @endphp
                                <tr class="{{ $isUrgent ? 'border-start border-4 border-danger' : 'border-start border-4 border-primary' }}">
                                    <td class="py-3 ps-4">
                                        <div class="fw-bolder text-dark fs-6">{{ $pr->pr_number }}</div>
                                        <div class="mt-1 small text-muted"><i class="bi bi-person-circle me-1"></i>{{ $pr->user->name ?? 'System' }}</div>
                                    </td>
                                    <td class="py-3">
                                        <div class="fw-bold text-primary small">
                                            <i class="bi bi-building me-1"></i>{{ optional($pr->company)->name ?? 'Head Office' }}
                                        </div>
                                        <div class="mt-1 text-muted fw-medium" style="font-size: 0.75rem;">
                                            <i class="bi bi-diagram-2 me-1"></i>{{ optional($pr->department)->name ?? 'Umum' }}
                                        </div>
                                    </td>

                                    <td class="py-3 text-center">
                                        @if(in_array($prStatusSlug, ['partial_po', 'parsial']))
                                            <span class="px-3 py-2 border shadow-sm badge bg-warning-subtle text-warning border-warning-subtle rounded-pill fw-bolder" style="font-size: 0.7rem;">
                                                <i class="bi bi-pie-chart-fill me-1"></i> PARSIAL (Sisa)
                                            </span>
                                        @else
                                            <span class="px-3 py-2 border shadow-sm badge bg-success-subtle text-success border-success-subtle rounded-pill fw-bolder" style="font-size: 0.7rem;">
                                                <i class="bi bi-check-circle-fill me-1"></i> SIAP PO (Full)
                                            </span>
                                        @endif
                                    </td>

                                    <td class="py-3 small text-muted fw-medium">
                                        <div class="d-flex align-items-center">
                                            <div class="bg-success rounded-circle me-2" style="width: 8px; height: 8px;"></div>
                                            {{ \Carbon\Carbon::parse($pr->updated_at)->format('d M Y') }}
                                        </div>
                                    </td>
                                    <td class="py-3 small">
                                        <span class="{{ $isUrgent ? 'text-danger fw-bolder' : 'text-dark fw-bold' }}">
                                            <i class="bi bi-calendar-event me-1"></i>{{ $needDate->format('d M Y') }}
                                        </span>
                                        @if($isUrgent)
                                            <div class="mt-1"><span class="px-2 border badge bg-danger-subtle text-danger border-danger-subtle rounded-pill" style="font-size: 0.65rem;">Mendesak</span></div>
                                        @endif
                                    </td>
                                    <td class="py-3 text-center pe-4">
                                        <a href="{{ route('po.process_pr', $pr->pr_number) }}" class="px-4 shadow-sm btn btn-primary rounded-pill fw-bold btn-hover-lift">
                                            <i class="bi bi-cart-plus-fill me-1"></i> Buat PO
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($readyPrs->hasPages())
                    <div class="mt-4 d-flex justify-content-center">
                        {{ $readyPrs->appends(array_merge(request()->query(), ['tab' => 'pr']))->links() }}
                    </div>
                @endif
            @else
                {{-- EMPTY STATE PR --}}
                <div class="py-5 text-center border-0 shadow-sm card rounded-4">
                    <div class="py-5 card-body">
                        <img src="https://cdn-icons-png.flaticon.com/512/7486/7486744.png" alt="Empty" width="120" class="mb-4 opacity-50" style="filter: grayscale(100%);">
                        @if($hasActiveFilter)
                            <h4 class="fw-bolder text-dark">Data PR Tidak Ditemukan</h4>
                            <p class="mb-4 text-muted">Tidak ada PR siap proses yang cocok dengan filter yang dipilih.<br>Silakan ubah filter atau cek tab Riwayat PO.</p>
                            <a href="{{ route('po.index') }}" class="px-4 btn btn-outline-primary rounded-pill fw-bold btn-hover-lift">Reset Filter</a>
                        @else
                            <h4 class="fw-bolder text-dark">Antrean Bersih!</h4>
                            <p class="mb-0 text-muted">Hore! Belum ada Purchase Request baru yang menunggu untuk diproses menjadi PO saat ini.</p>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- ======================================================== --}}
        {{-- TAB 2: DAFTAR RIWAYAT PO YANG SUDAH TERBIT               --}}
        {{-- ======================================================== --}}
        <div class="tab-pane fade {{ $activeTab == 'po' ? 'show active' : '' }}" id="po-history" role="tabpanel" aria-labelledby="po-history-tab">
            @if($purchaseOrders->count() > 0)
                <div class="px-1 pb-3 table-responsive">
                    <table class="table align-middle po-custom-table w-100">
                        <thead>
                            <tr>
                                <th class="ps-4" width="22%">No. PO &amp; Ref PR</th>
                                <th width="20%">PT Penanggung</th>
                                <th width="20%">Vendor Tujuan</th>
                                <th class="text-center" width="15%">Status PO</th>
                                <th class="text-end" width="15%">Total Nominal</th>
                                <th class="text-center pe-4" width="8%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($purchaseOrders as $po)
                                @php
                                    $borderColor = 'border-secondary';
                                    $statusSlug = strtolower(optional($po->status)->slug);

                                    if(in_array($statusSlug, ['issued', 'approved', 'completed', 'closed_short'])) $borderColor = 'border-success';
                                    if(in_array($statusSlug, ['draft', 'pending_approval', 'pending'])) $borderColor = 'border-warning';
                                    if(in_array($statusSlug, ['rejected', 'canceled', 'cancelled'])) $borderColor = 'border-danger';
                                @endphp
                                <tr class="border-start border-4 {{ $borderColor }}">
                                    <td class="py-3 ps-4">
                                        <div class="fw-bolder text-dark fs-6">{{ $po->po_number }}</div>
                                        <div class="mt-1 text-muted fw-medium d-flex align-items-center" style="font-size: 0.75rem;">
                                            @if($po->purchaseRequest)
                                                <i class="bi bi-link-45deg me-1"></i> {{ $po->purchaseRequest->pr_number }}
                                            @else
                                                <span class="px-2 py-1 border badge bg-success-subtle text-success border-success-subtle"><i class="bi bi-lightning-charge-fill"></i> Direct PO</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <div class="fw-bold text-primary small">
                                            <i class="bi bi-building me-1"></i>
                                            {{ optional($po->company)->name ?? optional(optional($po->purchaseRequest)->company)->name ?? 'Head Office' }}
                                        </div>
                                    </td>
                                    <td class="py-3 small fw-bolder text-secondary">
                                        <i class="bi bi-shop me-1 text-muted"></i> {{ $po->vendor->name ?? 'Vendor Dihapus' }}
                                    </td>
                                    <td class="py-3 text-center">
                                        @if($po->status)
                                            <span class="badge bg-{{ $po->status->color }}-subtle text-{{ $po->status->color }} border border-{{ $po->status->color }}-subtle rounded-pill px-3 py-2 fw-bolder shadow-sm">
                                                <i class="bi bi-circle-fill me-1" style="font-size: 0.4rem; vertical-align: middle;"></i> {{ mb_strtoupper($po->status->name) }}
                                            </span>
                                        @else
                                            <span class="px-3 py-2 border shadow-sm badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill fw-bolder">DRAFT</span>
                                        @endif
                                    </td>
                                    <td class="py-3 text-end fw-bolder text-dark fs-6">
                                        <span class="text-muted small me-1 fw-normal">{{ $po->currency ?? 'IDR' }}</span>
                                        {{ number_format($po->grand_total, 0, ',', '.') }}
                                    </td>
                                    <td class="py-3 text-center pe-4">
                                        <a href="{{ route('po.show', $po->po_number) }}" class="mx-auto bg-white border shadow-sm btn btn-light rounded-circle btn-hover-lift d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;" title="Lihat Detail">
                                            <i class="bi bi-chevron-right text-primary fw-bolder"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($purchaseOrders->hasPages())
                    <div class="mt-4 d-flex justify-content-center">
                        {{ $purchaseOrders->appends(array_merge(request()->query(), ['tab' => 'po']))->links() }}
                    </div>
                @endif
            @else
                {{-- EMPTY STATE PO --}}
                <div class="py-5 text-center border-0 shadow-sm card rounded-4">
                    <div class="py-5 card-body">
                        <img src="https://cdn-icons-png.flaticon.com/512/2855/2855562.png" alt="Empty" width="120" class="mb-4 opacity-50" style="filter: grayscale(100%);">
                        @if($hasActiveFilter)
                            <h4 class="fw-bolder text-dark">Dokumen PO Tidak Ditemukan</h4>
                            <p class="mb-4 text-muted">Tidak ada dokumen PO yang cocok dengan filter yang dipilih.</p>
                            <a href="{{ route('po.index') }}" class="px-4 btn btn-outline-primary rounded-pill fw-bold btn-hover-lift">Reset Filter</a>
                        @else
                            <h4 class="fw-bolder text-dark">Riwayat PO Kosong</h4>
                            <p class="mb-0 text-muted">Belum ada Purchase Order yang diterbitkan sejauh ini. Silakan proses PR di tab sebelah untuk membuat PO baru.</p>
                        @endif
                    </div>
                </div>
            @endif
        </div>

    </div>
</div>
@endsection
