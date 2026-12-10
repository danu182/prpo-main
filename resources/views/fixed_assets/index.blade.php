@extends('layouts.app')

@push('css')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
<style>
    /* Select2 Kustomisasi Modern */
    .select2-container .select2-selection--single { height: 38px !important; border: 1px solid #e2e8f0 !important; border-radius: 8px !important; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; color: #475569 !important; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px !important; }
    .select2-results__options { max-height: 250px !important; overflow-y: auto !important; }

    /* Nomor Urut Desktop */
    .row-number-pill {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        background-color: #f1f5f9;
        color: #475569;
        font-weight: 700;
        font-size: 0.78rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #e2e8f0;
    }

    /* Avatar Ikon Modern */
    .avatar-circle-modern {
        width: 44px;
        height: 44px;
        background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
        color: #0284c7;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 12px;
        font-size: 1.2rem;
        box-shadow: 0 2px 5px rgba(14, 165, 233, 0.15);
    }

    /* Tabel SaaS Modern */
    .card-table-wrapper { border-radius: 14px; overflow: hidden; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); background: #fff; }
    .table-modern { margin-bottom: 0; }
    .table-modern thead th { background-color: #f8fafc; color: #64748b; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 1rem 1rem; border-bottom: 1px solid #e2e8f0; font-weight: 700; border-top: none; }
    .table-modern tbody td { padding: 1rem 1rem; vertical-align: middle; border-bottom: 1px solid #f1f5f9; color: #334155; }
    .table-modern tbody tr.main-row { transition: all 0.2s ease; background-color: #ffffff; }
    .table-modern tbody tr.main-row:hover { background-color: #f8fafc !important; }

    /* Baris Detail (Collapse) */
    .collapse-row td { padding: 0 !important; border: none; background-color: #f8fafc; }
    .inner-collapse-modern { margin: 0 1.25rem 1.25rem 1.25rem; padding: 1.25rem; background-color: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.02); }

    /* Bersihkan efek border/padding tabel induk pada tabel rincian di dalam collapse */
    .table-modern .spec-inner-table td {
        padding: 0.35rem 0 !important;
        border: none !important;
        background: transparent !important;
        vertical-align: top;
    }
    .spec-detail-box {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0.65rem 0.85rem;
        font-size: 0.83rem;
        line-height: 1.55;
        color: #1e293b;
    }
    .spec-detail-box p:last-child {
        margin-bottom: 0;
    }

    /* Tag & Badges Halus */
    .badge-soft { padding: 0.32em 0.65em; font-weight: 600; border-radius: 6px; font-size: 0.7rem; letter-spacing: 0.2px; display: inline-flex; align-items: center; }
    .badge-item-code { font-size: 0.68rem; background-color: #f1f5f9; color: #475569; padding: 0.15rem 0.45rem; border-radius: 4px; border: 1px solid #cbd5e1; font-weight: 600; }

    /* Metadata Grid Desktop */
    .asset-meta-strip {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin-top: 0.5rem;
    }

    /* Tombol Aksi */
    .btn-action-icon { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; transition: all 0.2s; color: #64748b; border: 1px solid transparent; background: transparent; }
    .btn-action-icon:hover { background-color: #f1f5f9; color: #0f172a; border-color: #e2e8f0; }
    .dropdown-action-menu { border: 1px solid #e2e8f0; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); border-radius: 12px; padding: 0.5rem; }
    .dropdown-action-menu .dropdown-item { border-radius: 6px; padding: 0.5rem 1rem; font-size: 0.85rem; font-weight: 500; transition: 0.2s; }
    .dropdown-action-menu .dropdown-item:hover { background-color: #f8fafc; }
    .timeline-container .border-bottom:last-child { border-bottom: 0 !important; padding-bottom: 0 !important; margin-bottom: 0 !important; }

    /* FOTO GALLERY HOVER */
    .photo-gallery-item { transition: transform 0.2s ease-in-out; border: 1px solid #dee2e6; border-radius: 8px; overflow: hidden; background: #fff; padding: 3px; display: inline-block; }
    .photo-gallery-item:hover { transform: scale(1.06); z-index: 10; border-color: #0dcaf0; box-shadow: 0 4px 8px rgba(0,0,0,0.1); }

    /* KUSTOMISASI MODAL EDUKASI */
    .math-formula { font-family: 'Courier New', Courier, monospace; background: #f1f5f9; padding: 10px 15px; border-left: 4px solid #0d6efd; border-radius: 4px; font-weight: 600; color: #334155; margin-bottom: 1rem; }

    /* Filter Bar Desktop */
    .asset-filter-form { min-width: 490px; }
    .asset-filter-select { width: 215px; }

    @media (max-width: 991.98px) {
        .asset-filter-form { min-width: 100%; width: 100%; }
        .asset-filter-select { width: 100%; }
    }

    /* ========================================================
       DESAIN KARTU MODERN UNTUK LAYAR HP (< 768px)
       ======================================================== */
    @media (max-width: 767.98px) {
        .card-table-wrapper {
            background: transparent;
            border: none;
            box-shadow: none;
            overflow: visible;
        }
        .table-modern,
        .table-modern tbody,
        .table-modern tr,
        .table-modern td {
            display: block;
            width: 100%;
        }
        .table-modern thead {
            display: none;
        }
        .table-modern tbody tr.main-row {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left-width: 4px;
            border-left-color: var(--status-accent, #0ea5e9);
            border-radius: 16px;
            margin-bottom: 0.9rem;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }
        .table-modern tbody tr.main-row.has-open-collapse {
            margin-bottom: 0;
            border-bottom-left-radius: 0;
            border-bottom-right-radius: 0;
        }
        /* Kolom Nomor & Status Desktop disembunyikan karena sudah masuk ke Header Kartu Mobile */
        .table-modern tbody td.col-no-desktop,
        .table-modern tbody td.col-status-desktop {
            display: none;
        }
        .table-modern tbody td {
            padding: 0.85rem 1rem;
            border-bottom: none;
            text-align: left !important;
        }
        .table-modern tbody td.col-pic-mobile {
            padding-top: 0;
            padding-bottom: 0.85rem;
        }
        .table-modern tbody td.col-action-mobile {
            border-top: 1px solid #f1f5f9;
            background-color: #f8fafc;
            padding: 0.65rem 1rem;
        }
        .mobile-card-header {
            background: linear-gradient(90deg, #f8fafc 0%, #ffffff 100%);
            margin: -0.85rem -1rem 0.85rem -1rem;
            padding: 0.65rem 1rem;
            border-bottom: 1px solid #f1f5f9;
        }
        .mobile-no-badge {
            background-color: #0f172a;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.72rem;
            padding: 0.22rem 0.55rem;
            border-radius: 6px;
            letter-spacing: 0.3px;
        }
        .mobile-kpi-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            margin-top: 0.75rem;
        }
        .mobile-kpi-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.5rem 0.65rem;
        }
        .mobile-kpi-label {
            font-size: 0.63rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            font-weight: 700;
            display: block;
            margin-bottom: 0.15rem;
        }
        .mobile-kpi-value {
            font-size: 0.78rem;
            font-weight: 700;
            color: #0f172a;
        }
        .mobile-pic-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.65rem 0.75rem;
        }
        .avatar-circle-modern {
            width: 38px;
            height: 38px;
            font-size: 1.05rem;
            border-radius: 10px;
        }
        .collapse-row {
            margin-bottom: 0.9rem;
        }
        .collapse-row td {
            background-color: transparent;
        }
        .inner-collapse-modern {
            margin: 0 0 0.9rem 0;
            padding: 1rem;
            border-top: 1px dashed #cbd5e1;
            border-top-left-radius: 0;
            border-top-right-radius: 0;
        }
        .photo-gallery-item img {
            width: 78px !important;
            height: 78px !important;
        }
        .math-formula {
            font-size: 0.8rem;
            padding: 8px 12px;
            overflow-x: auto;
        }
    }
</style>
@endpush

@section('content')
<div class="pb-5 container-fluid text-dark">
    {{-- HEADER & TOOLBAR FILTER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-lg-row justify-content-between align-items-lg-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark"><i class="bi bi-pc-display me-2 text-info"></i> Register Aset Tetap</h4>
            <div class="mt-1 text-muted small">
                Kelola data aset tetap, kepemilikan PT, penyusutan, dan penugasan.
                <a href="#" class="mt-1 ms-md-2 text-primary fw-bold text-decoration-none d-inline-block mt-md-0" data-bs-toggle="modal" data-bs-target="#modalEdukasiPenyusutan">
                    <i class="bi bi-lightbulb-fill text-warning"></i> Info Perhitungan Nilai Buku
                </a>
            </div>
        </div>

        <div class="gap-2 d-flex flex-column flex-md-row align-items-stretch align-items-md-center">
            {{-- BARIS TOMBOL AKSI CEPAT --}}
            <div class="gap-2 d-flex">
                @if(count($assets) > 0)
                    <a href="{{ route('inventory.print_label') }}?ids={{ implode(',', $assets->pluck('id')->toArray()) }}" target="_blank" class="shadow-sm btn btn-outline-primary rounded-pill fw-bold text-nowrap flex-grow-1 flex-md-grow-0">
                        <i class="bi bi-printer-fill me-1"></i> Cetak <span class="d-none d-sm-inline">Aset Halaman Ini</span><span class="d-inline d-sm-none">Label</span> ({{ count($assets) }})
                    </a>
                @endif

                <div class="dropdown flex-grow-1 flex-md-grow-0">
                    <button class="shadow-sm btn btn-primary rounded-pill fw-bold dropdown-toggle w-100 text-nowrap" type="button" data-bs-toggle="dropdown">
                        <i class="bi bi-plus-circle me-1"></i> Aksi Aset
                    </button>
                    <ul class="border-0 shadow dropdown-menu dropdown-menu-end rounded-4">
                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('fixed-assets.create_manual') }}"><i class="bi bi-pencil-square me-2 text-primary"></i> Input Manual (Hibah)</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('fixed-assets.hibah_history') }}"><i class="bi bi-gift me-2 text-warning"></i> Riwayat Penerimaan Hibah</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('fixed-assets.create_import') }}"><i class="bi bi-file-earmark-excel me-2 text-success"></i> Import Excel Aset</a></li>
                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('fixed-assets.import_history') }}"><i class="bi bi-clock-history me-2 text-secondary"></i> Riwayat Import &amp; BAST</a></li>
                    </ul>
                </div>
            </div>

            {{-- FORM FILTER & PENCARIAN --}}
            <form action="{{ route('fixed-assets.index') }}" method="GET" class="gap-2 d-flex flex-column flex-md-row asset-filter-form">
                <select name="warehouse_id" class="shadow-sm form-select rounded-pill border-info asset-filter-select" onchange="this.form.submit()">
                    <option value="">-- Semua Lokasi --</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" {{ request('warehouse_id') == $wh->id ? 'selected' : '' }}>{{ $wh->name }}</option>
                    @endforeach
                </select>

                <div class="overflow-hidden border shadow-sm input-group rounded-pill flex-grow-1">
                    <input type="text" name="search" class="px-3 bg-white border-0 px-md-4 form-control" placeholder="Cari No Aset, Varian, Nama, PT, S/N..." value="{{ request('search') }}">
                    <button class="px-3 text-white border-0 px-md-4 btn btn-info fw-bold" type="submit"><i class="bi bi-search"></i></button>
                    @if(request('search') || request('warehouse_id'))
                        <a href="{{ route('fixed-assets.index') }}" class="px-3 btn btn-light border-start text-danger d-flex align-items-center" title="Reset"><i class="bi bi-x-lg"></i></a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- ALERT MESSAGES --}}
    @if($errors->any())
        <div class="border-0 border-4 shadow-sm alert alert-danger alert-dismissible fade show rounded-4 border-start border-danger">
            <i class="bi bi-exclamation-triangle-fill me-2 text-danger"></i> <strong>Gagal Memproses:</strong>
            <ul class="mt-1 mb-0 small">
                @foreach($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error')) <div class="border-0 border-4 shadow-sm alert alert-danger alert-dismissible fade show rounded-4 border-start border-danger"><i class="bi bi-exclamation-triangle-fill me-2 text-danger"></i> {{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div> @endif
    @if(session('success')) <div class="border-0 border-4 shadow-sm alert alert-success alert-dismissible fade show rounded-4 border-start border-success"><i class="bi bi-check-circle-fill me-2 text-success"></i> {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div> @endif

    {{-- MODERN EXPANDABLE DATA TABLE --}}
    <div class="mb-4 card-table-wrapper">
        <div class="p-0 table-responsive-md">
            <table class="table table-modern">
                <thead>
                    <tr>
                        <th width="5%" class="text-center">No</th>
                        <th width="43%">Identitas, Perolehan &amp; Nilai Buku</th>
                        <th width="13%" class="text-center">Status</th>
                        <th width="26%">Lokasi / Penanggung Jawab &amp; PT</th>
                        <th width="13%" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($assets as $ast)
                        @php
                            $rowNumber = (method_exists($assets, 'firstItem') && $assets->firstItem() !== null)
                                ? ($assets->firstItem() + $loop->index)
                                : $loop->iteration;

                            $poItemName = null;
                            if ($ast->goodsReceipt) {
                                $poData = $ast->goodsReceipt->po ?? $ast->goodsReceipt->purchaseOrder;
                                if ($poData && $poData->items) {
                                    $foundPoItem = $poData->items->where('item_id', $ast->item_id)->first();
                                    if ($foundPoItem) {
                                        $poItemName = $foundPoItem->item_name;
                                    }
                                }
                            }

                            $currCode   = strtoupper(optional($ast->currency)->code ?? 'IDR');
                            $currSymbol = optional($ast->currency)->symbol ?? ($currCode === 'IDR' ? 'Rp' : $currCode);
                            $currDec    = ($currCode === 'IDR') ? 0 : 2;

                            $activeUpgrades = ($ast->upgrades ?? collect())->whereNotIn('status', ['REMOVED_GOOD', 'REMOVED_DEFECTIVE']);
                            $assetTitle     = $ast->name ?? optional($ast->item)->name ?? 'Aset Tanpa Nama';

                            $statusColorMap = [
                                'success'   => '#198754',
                                'primary'   => '#0d6efd',
                                'info'      => '#0dcaf0',
                                'warning'   => '#ffc107',
                                'danger'    => '#dc3545',
                                'secondary' => '#6c757d',
                            ];
                            $statusColorKey = optional($ast->status)->color ?? 'secondary';
                            $accentHex      = $statusColorMap[$statusColorKey] ?? '#0ea5e9';
                        @endphp
                        <tr class="main-row" style="--status-accent: {{ $accentHex }};">
                            {{-- KOLOM 0: NOMOR URUT (DESKTOP) --}}
                            <td class="text-center col-no-desktop">
                                <span class="row-number-pill">{{ $rowNumber }}</span>
                            </td>

                            {{-- KOLOM 1: IDENTITAS UTAMA & METADATA NILAI --}}
                            <td>
                                {{-- HEADER KARTU KHUSUS MOBILE: NOMOR URUT + NO ASET + STATUS --}}
                                <div class="d-flex d-md-none justify-content-between align-items-center mobile-card-header">
                                    <div class="gap-2 d-flex align-items-center">
                                        <span class="mobile-no-badge">#{{ $rowNumber }}</span>
                                        <span class="fw-bold text-primary" style="font-size: 0.78rem;">
                                            <i class="bi bi-tag-fill me-1"></i>{{ $ast->asset_number }}
                                        </span>
                                    </div>
                                    @if($ast->status)
                                        <span class="badge-soft bg-{{ $ast->status->color }}-subtle text-{{ $ast->status->color }} border border-{{ $ast->status->color }}-subtle">
                                            <span class="d-inline-block bg-{{ $ast->status->color }} rounded-circle me-1" style="width: 6px; height: 6px;"></span>{{ $ast->status->name }}
                                        </span>
                                    @else
                                        <span class="border badge-soft bg-secondary-subtle text-secondary border-secondary-subtle">Unknown</span>
                                    @endif
                                </div>

                                <div class="d-flex align-items-start">
                                    <div class="flex-shrink-0 avatar-circle-modern me-3" title="Aset Tetap">
                                        <i class="bi bi-pc-display"></i>
                                    </div>
                                    <div class="min-w-0 flex-grow-1">
                                        {{-- Judul Aset --}}
                                        <div class="fw-bold text-dark fs-6 mb-1 text-break {{ optional($ast->status)->slug === 'disposed' ? 'text-decoration-line-through text-danger' : '' }}">
                                            {{ $assetTitle }}
                                        </div>

                                        {{-- Kode Master + Nama Master --}}
                                        <div class="flex-wrap gap-1 mb-1 d-flex align-items-center">
                                            <span class="badge-item-code" title="Kode Master">
                                                <i class="bi bi-box me-1"></i>{{ optional($ast->item)->code ?? 'No Code' }}
                                            </span>
                                            <span class="text-muted small text-break">{{ optional($ast->item)->name ?? 'Unknown Master' }}</span>
                                        </div>

                                        @if(!empty($ast->item_alias_name))
                                            <div class="mb-1">
                                                <span class="border badge-soft bg-info-subtle text-info-emphasis border-info-subtle text-wrap text-start" title="Nama Alternatif / Varian Barang">
                                                    <i class="bi bi-layers-half me-1"></i>Varian: {{ $ast->item_alias_name }}
                                                </span>
                                            </div>
                                        @endif

                                        @if($poItemName && strtolower(trim($poItemName)) !== strtolower(trim($assetTitle)))
                                            <div class="mb-1 small text-break" style="color: #0284c7; font-weight: 500;">
                                                <i class="bi bi-cart-check me-1"></i>Asal PO: {{ $poItemName }}
                                            </div>
                                        @endif

                                        @if($activeUpgrades->isNotEmpty())
                                            <div class="mb-1">
                                                <span class="border badge-soft bg-warning-subtle text-warning-emphasis border-warning text-wrap text-start" title="Komponen Upgrade Terpasang">
                                                    <i class="bi bi-cpu-fill me-1"></i>Upgrade: {{ $activeUpgrades->pluck('component_name')->implode(', ') }}
                                                </span>
                                            </div>
                                        @endif

                                        {{-- METADATA VERSI DESKTOP --}}
                                        <div class="asset-meta-strip d-none d-md-flex">
                                            <span class="border badge-soft bg-primary-subtle text-primary border-primary-subtle" title="Nomor Registrasi Aset">
                                                <i class="bi bi-tag-fill me-1"></i>{{ $ast->asset_number }}
                                            </span>
                                            <span class="border badge-soft bg-warning-subtle text-dark border-warning-subtle" title="Tanggal Perolehan (Mulai Hitung Susut)">
                                                <i class="bi bi-calendar-check-fill me-1 text-warning" style="filter: brightness(0.8);"></i>{{ $ast->acquisition_date ? \Carbon\Carbon::parse($ast->acquisition_date)->format('d M Y') : '-' }}
                                            </span>
                                            <span class="border badge-soft bg-danger-subtle text-danger border-danger-subtle" title="Nilai Buku Saat Ini">
                                                <i class="bi bi-cash-coin me-1"></i>{{ $currSymbol }} {{ number_format($ast->net_book_value ?? $ast->purchase_price ?? 0, $currDec, ',', '.') }}
                                            </span>
                                            @if($ast->serial_number)
                                                <span class="border badge-soft bg-light text-secondary border-secondary-subtle" title="Serial Number (S/N)">
                                                    <i class="bi bi-upc-scan me-1"></i>S/N: {{ $ast->serial_number }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                {{-- KPI MINI 2 KOLOM KHUSUS MOBILE (TGL PEROLEHAN, NILAI BUKU, S/N) --}}
                                <div class="d-grid d-md-none mobile-kpi-grid">
                                    <div class="mobile-kpi-box">
                                        <span class="mobile-kpi-label"><i class="bi bi-calendar-check me-1 text-warning"></i>Tgl Perolehan</span>
                                        <span class="mobile-kpi-value">{{ $ast->acquisition_date ? \Carbon\Carbon::parse($ast->acquisition_date)->format('d M Y') : '-' }}</span>
                                    </div>
                                    <div class="mobile-kpi-box">
                                        <span class="mobile-kpi-label"><i class="bi bi-cash-coin me-1 text-danger"></i>Nilai Buku</span>
                                        <span class="mobile-kpi-value text-danger">{{ $currSymbol }} {{ number_format($ast->net_book_value ?? $ast->purchase_price ?? 0, $currDec, ',', '.') }}</span>
                                    </div>
                                    @if($ast->serial_number)
                                        <div class="mobile-kpi-box" style="grid-column: span 2;">
                                            <span class="mobile-kpi-label"><i class="bi bi-upc-scan me-1 text-secondary"></i>Serial Number (S/N)</span>
                                            <span class="mobile-kpi-value text-secondary">{{ $ast->serial_number }}</span>
                                        </div>
                                    @endif
                                </div>
                            </td>

                            {{-- KOLOM 2: STATUS (DESKTOP) --}}
                            <td class="text-center col-status-desktop">
                                @if($ast->status)
                                    <span class="badge-soft bg-{{ $ast->status->color }}-subtle text-{{ $ast->status->color }} border border-{{ $ast->status->color }}-subtle">
                                        <span class="d-inline-block bg-{{ $ast->status->color }} rounded-circle me-1" style="width: 6px; height: 6px;"></span>{{ $ast->status->name }}
                                    </span>
                                @else
                                    <span class="border badge-soft bg-secondary-subtle text-secondary border-secondary-subtle">Unknown</span>
                                @endif
                            </td>

                            {{-- KOLOM 3: PENANGGUNG JAWAB / GUDANG & ENTITAS PT --}}
                            <td class="col-pic-mobile">
                                <div class="mobile-pic-box">
                                    @if(optional($ast->status)->slug === 'disposed')
                                        <div class="fw-bold text-danger small"><i class="bi bi-trash-fill me-1"></i>Dihancurkan / Dijual</div>
                                    @elseif($ast->assigned_to)
                                        <div class="fw-bold text-dark small"><i class="bi bi-person-badge me-1 text-primary"></i>{{ optional($ast->assignee)->name }}</div>
                                        <div class="text-muted" style="font-size: 0.74rem;"><i class="bi bi-diagram-3 me-1"></i>{{ optional(optional($ast->assignee)->department)->name ?? '-' }}</div>
                                    @else
                                        <div class="fw-bold text-success small"><i class="bi bi-box-seam me-1"></i>{{ optional($ast->warehouse)->name ?? 'Belum Diset' }}</div>
                                        <div class="text-muted" style="font-size: 0.74rem;"><i class="bi bi-geo-alt me-1"></i>Lokasi Gudang</div>
                                    @endif

                                    <div class="pt-2 mt-2 border-top border-secondary-subtle">
                                        <span class="text-dark fw-semibold d-block text-break" style="font-size: 0.72rem;" title="Entitas Perusahaan Pemilik Aset">
                                            <i class="bi bi-building text-primary me-1"></i>{{ optional($ast->company)->name ?? 'Perusahaan Belum Diset' }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            {{-- KOLOM 4: TOMBOL RINCIAN & MENU AKSI --}}
                            <td class="text-end col-action-mobile">
                                <div class="gap-2 d-flex justify-content-between justify-content-md-end align-items-center">
                                    <button class="px-3 border shadow-sm btn btn-sm btn-white rounded-pill d-inline-flex d-md-none align-items-center fw-semibold text-dark" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-{{ $ast->id }}">
                                        <i class="bi bi-chevron-down me-1 text-primary"></i> Rincian &amp; Foto
                                    </button>
                                    <button class="btn-action-icon d-none d-md-inline-flex" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-{{ $ast->id }}" title="Lihat Detail & Foto"><i class="bi bi-chevron-down"></i></button>
                                    <div class="dropdown">
                                        <button class="bg-white border btn-action-icon" type="button" data-bs-toggle="dropdown" title="Menu Aksi"><i class="bi bi-three-dots-vertical"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end dropdown-action-menu">
                                            <li><a class="dropdown-item text-primary" href="{{ route('fixed-assets.edit', $ast->id) }}"><i class="bi bi-pencil-square me-2"></i> Edit Data Aset</a></li>
                                            <li><a class="dropdown-item text-dark" href="#" data-bs-toggle="modal" data-bs-target="#modalHistory{{ $ast->id }}"><i class="bi bi-clock-history me-2"></i> Log Riwayat Aset</a></li>
                                            <li><hr class="my-1 dropdown-divider"></li>
                                            <li><a class="dropdown-item text-dark" href="{{ route('inventory.print_label', $ast->id) }}" target="_blank"><i class="bi bi-printer-fill me-2 text-primary"></i> Cetak Label Aset (T&amp;J)</a></li>
                                            @if(optional($ast->status)->slug === 'in_use' && $ast->assigned_to) <li><a class="dropdown-item text-info" href="{{ route('fixed-assets.bast', $ast->id) }}" target="_blank"><i class="bi bi-file-earmark-check me-2"></i> Cetak BAST</a></li> @endif
                                            @if(optional($ast->status)->slug === 'disposed') <li><a class="dropdown-item text-danger fw-bold" href="{{ route('fixed-assets.bapp', $ast->id) }}" target="_blank"><i class="bi bi-file-earmark-x-fill me-2"></i> Cetak BAPP</a></li> @endif
                                            @if(empty($ast->assigned_to))
                                            <li><hr class="my-1 dropdown-divider"></li>
                                            <li>
                                                <form action="{{ route('fixed-assets.destroy', $ast->id) }}" method="POST" class="form-delete-asset">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="button" class="dropdown-item text-danger fw-bold btn-delete-asset">
                                                        <i class="bi bi-trash3-fill me-2"></i> Batalkan / Hapus
                                                    </button>
                                                </form>
                                            </li>
                                            @endif
                                        </ul>
                                    </div>
                                </div>
                            </td>
                        </tr>

                        {{-- BARIS DETAIL COLLAPSE --}}
                        <tr class="collapse-row">
                            <td colspan="5">
                                <div class="collapse" id="collapse-{{ $ast->id }}">
                                    <div class="inner-collapse-modern">
                                        <div class="row g-4">
                                            <div class="pb-3 col-md-6 border-bottom border-md-bottom-0 pb-md-0 border-md-end pe-md-4">
                                                <h6 class="mb-3 fw-bold text-dark fs-6"><i class="bi bi-card-text me-2 text-primary"></i>Spesifikasi &amp; Nilai Aset</h6>
                                                <table class="table mb-2 table-sm table-borderless small spec-inner-table">
                                                    <tr><td width="38%" class="text-muted">Pemilik PT</td><td class="fw-bold text-dark">: {{ optional($ast->company)->name ?? '-' }}</td></tr>
                                                    <tr><td class="text-muted">Nama Varian</td><td class="fw-bold text-info-emphasis">: {{ $ast->item_alias_name ?: '-' }}</td></tr>
                                                    <tr><td class="text-muted">Label Akuntansi</td><td class="fw-bold text-dark">: {{ $ast->accounting_asset_number ?? '-' }}</td></tr>
                                                    <tr><td class="text-muted">Kategori</td><td class="fw-bold text-dark">: {{ $ast->assetCategory ? $ast->assetCategory->name . ' (' . $ast->assetCategory->useful_life_years . ' Tahun)' : 'Kelompok 1 (Default)' }}</td></tr>
                                                    <tr><td class="text-muted">Harga Perolehan</td><td class="fw-bold text-dark">: {{ $currSymbol }} {{ number_format($ast->purchase_price ?? 0, $currDec, ',', '.') }}</td></tr>
                                                    <tr><td class="text-muted">Nilai Buku Saat Ini</td><td class="fw-bold text-danger">: {{ $currSymbol }} {{ number_format($ast->net_book_value ?? $ast->purchase_price ?? 0, $currDec, ',', '.') }}</td></tr>
                                                </table>

                                                <div class="mt-2">
                                                    <div class="mb-1 small text-muted fw-semibold">Spesifikasi Detail:</div>
                                                    <div class="spec-detail-box text-break">
                                                        {!! $ast->spesifikasi_detail ?? optional($ast->item)->specification ?? '-' !!}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6 ps-md-4">
                                                <h6 class="mb-3 fw-bold text-dark fs-6"><i class="bi bi-folder2-open me-2 text-warning"></i>Asal Usul Dokumen</h6>
                                                <div class="gap-3 d-flex flex-column">
                                                    <div class="d-flex align-items-center">
                                                        <div class="p-2 rounded bg-light me-3 text-primary"><i class="bi bi-calendar-event fs-5"></i></div>
                                                        <div>
                                                            <div class="small text-muted">Tgl Perolehan (Mulai Susut)</div>
                                                            <div class="fw-bold text-dark">{{ $ast->acquisition_date ? \Carbon\Carbon::parse($ast->acquisition_date)->format('d M Y') : '-' }}</div>
                                                            @if($ast->batch_id && str_contains($ast->batch_id, 'IMP'))
                                                                <div class="mt-1" style="font-size: 0.68rem; line-height: 1.2; color: #0369a1; font-weight: 600;">
                                                                    <i class="bi bi-info-circle-fill"></i> Tgl asli dibeli sebelum di-import ke sistem.
                                                                </div>
                                                            @elseif($ast->batch_id && str_contains($ast->batch_id, 'HIBAH'))
                                                                <div class="mt-1" style="font-size: 0.68rem; line-height: 1.2; color: #15803d; font-weight: 600;">
                                                                    <i class="bi bi-info-circle-fill"></i> Tgl perolehan fisik via registrasi manual/hibah.
                                                                </div>
                                                            @elseif($ast->goods_receipt_id)
                                                                <div class="mt-1" style="font-size: 0.68rem; line-height: 1.2; color: #64748b; font-weight: 600;">
                                                                    <i class="bi bi-info-circle-fill"></i> Tgl penerimaan fisik dari Purchase Order (GR).
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="d-flex align-items-center">
                                                        <div class="p-2 rounded bg-light me-3 text-info"><i class="bi bi-link-45deg fs-5"></i></div>
                                                        <div>
                                                            <div class="small text-muted">Referensi Dokumen / Input</div>
                                                            <div class="fw-bold text-dark text-break">
                                                                @if($ast->goods_receipt_id)
                                                                    GR: {{ optional($ast->goodsReceipt)->gr_number }}
                                                                @elseif($ast->batch_id)
                                                                    Batch: {{ $ast->batch_id }}
                                                                @else
                                                                    Input Manual / Hibah
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @if($ast->supporting_document)
                                                        <a href="{{ asset('storage/' . $ast->supporting_document) }}" target="_blank" class="mt-2 border btn btn-sm btn-light fw-bold text-primary text-start" style="width: fit-content;"><i class="bi bi-file-earmark-pdf-fill me-2 text-danger"></i> Lihat Dokumen BAST/Nota Asli</a>
                                                    @endif
                                                </div>
                                            </div>

                                            @if($ast->photos && $ast->photos->count() > 0)
                                            <div class="col-12">
                                                <div class="flex-wrap gap-2 pt-3 gap-md-3 d-flex border-top">
                                                    @foreach($ast->photos as $photo)
                                                        @php
                                                            $extension = strtolower(pathinfo($photo->file_path, PATHINFO_EXTENSION));
                                                            $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'gif']);
                                                        @endphp

                                                        @if($isImage)
                                                            <a href="{{ asset('storage/' . $photo->file_path) }}" target="_blank" class="photo-gallery-item">
                                                                <img src="{{ asset('storage/' . $photo->file_path) }}" class="rounded-2" style="width: 100px; height: 100px; object-fit: cover;">
                                                            </a>
                                                        @else
                                                            <a href="{{ asset('storage/' . $photo->file_path) }}" target="_blank" class="text-decoration-none">
                                                                <div class="border shadow-sm rounded-2 d-flex flex-column align-items-center justify-content-center bg-light" style="width: 100px; height: 100px;">
                                                                    @if($extension == 'pdf')
                                                                        <i class="bi bi-file-earmark-pdf-fill text-danger fs-1"></i>
                                                                    @elseif(in_array($extension, ['doc', 'docx']))
                                                                        <i class="bi bi-file-earmark-word-fill text-primary fs-1"></i>
                                                                    @elseif(in_array($extension, ['xls', 'xlsx']))
                                                                        <i class="bi bi-file-earmark-excel-fill text-success fs-1"></i>
                                                                    @else
                                                                        <i class="bi bi-file-earmark-zip-fill text-secondary fs-1"></i>
                                                                    @endif
                                                                    <span class="mt-1 small text-dark" style="font-size: 0.65rem;">{{ strtoupper($extension) }}</span>
                                                                </div>
                                                            </a>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            </div>
                                            @endif

                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>

                        {{-- MODAL HISTORY (Jejak Rekam) --}}
                        <div class="modal fade" id="modalHistory{{ $ast->id }}" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                                <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
                                    <div class="py-3 text-white border-0 modal-header bg-dark">
                                        <h5 class="modal-title fw-bold"><i class="bi bi-clock-history me-2"></i>Jejak Rekam Aset</h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="p-0 modal-body bg-light text-start">
                                        <div class="p-3 text-center bg-white shadow-sm p-md-4 border-bottom z-1 position-relative">
                                            <h5 class="mb-1 fw-bold text-dark">{{ $assetTitle }}</h5>
                                            @if(!empty($ast->item_alias_name))
                                                <div class="mb-1"><span class="border badge bg-info-subtle text-info-emphasis border-info-subtle">Varian: {{ $ast->item_alias_name }}</span></div>
                                            @endif
                                            <div class="flex-wrap gap-2 mt-2 d-flex justify-content-center">
                                                <span class="badge bg-primary"><i class="bi bi-tag-fill me-1"></i>{{ $ast->asset_number }}</span>
                                                @if($ast->assigned_to) <span class="text-white badge bg-success"><i class="bi bi-person-check-fill me-1"></i>Dipegang: {{ optional($ast->assignee)->name }}</span> @else <span class="badge bg-info text-dark"><i class="bi bi-geo-alt-fill me-1"></i>{{ optional($ast->warehouse)->name ?? 'Lokasi Belum Diset' }}</span> @endif
                                            </div>
                                        </div>
                                        <div class="p-3 p-md-4">
                                            <div class="p-3 bg-white shadow-sm p-md-4 timeline-container rounded-4">
                                                @forelse($ast->histories as $log)
                                                    <div class="mb-4 d-flex position-relative">
                                                        <div class="flex-shrink-0 mt-1 me-3">
                                                            @if(str_contains(strtolower($log->status), 'use')) <i class="bi bi-person-check-fill text-primary fs-4"></i> @elseif(in_array(strtolower($log->status), ['available', 'maintenance', 'returned'])) <i class="bi bi-arrow-down-circle-fill text-success fs-4"></i> @else <i class="bi bi-info-circle-fill text-secondary fs-4"></i> @endif
                                                        </div>
                                                        <div class="min-w-0 pb-3 border-bottom w-100">
                                                            <div class="flex-wrap gap-1 mb-1 d-flex justify-content-between align-items-center">
                                                                <h6 class="mb-0 fw-bold text-dark">Status: <span class="text-primary">{{ $log->status }}</span></h6>
                                                                <small class="px-2 py-1 rounded text-muted fw-bold bg-light">{{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, H:i') }}</small>
                                                            </div>
                                                            @if($log->assigned_to) <div class="mb-2 small fw-bold text-primary"><i class="bi bi-arrow-right-short"></i> Diserahkan ke: {{ optional($log->assignee)->name }}</div> @elseif(in_array(strtolower($log->status), ['available', 'maintenance', 'returned'])) <div class="mb-2 small fw-bold text-success"><i class="bi bi-arrow-left-short"></i> Gudang: {{ optional($ast->warehouse)->name ?? 'Gudang Terdaftar' }}</div> @endif
                                                            <div class="p-3 mt-2 rounded border-start border-3 border-info text-dark bg-info-subtle small text-break" style="line-height: 1.4;"><em>{!! nl2br(e($log->notes ?? 'Tidak ada catatan.')) !!}</em></div>
                                                            <div class="mt-2 text-end text-muted" style="font-size: 0.65rem;">Oleh: <span class="fw-bold">{{ optional($log->creator)->name ?? 'Sistem' }}</span></div>
                                                        </div>
                                                    </div>
                                                @empty
                                                    <div class="py-5 text-center text-muted"><i class="mb-2 opacity-50 bi bi-journal-x display-6 d-block"></i><div class="fw-bold">Belum Ada Riwayat</div></div>
                                                @endforelse
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-3 bg-white modal-footer border-top"><button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Tutup Riwayat</button></div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <tr><td colspan="5" class="py-5 text-center border-0 text-muted"><div class="py-5 mx-auto bg-light rounded-4" style="max-width: 500px;"><i class="mb-3 opacity-25 bi bi-pc-display text-secondary display-4 d-block"></i><h6 class="mb-1 fw-bold text-dark">Belum Ada Data Aset</h6><p class="mb-0 small text-muted">Data aset tetap yang diregistrasi akan muncul di sini.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(isset($assets) && $assets->hasPages()) <div class="px-3 pt-3 pb-3 overflow-auto bg-white px-md-4 border-top">{{ $assets->links() }}</div> @endif
    </div>
</div>

{{-- MODAL EDUKASI / PANDUAN PENYUSUTAN ASET --}}
<div class="modal fade" id="modalEdukasiPenyusutan" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="border-0 shadow-lg modal-content rounded-4">
            <div class="py-3 text-white border-0 modal-header bg-primary">
                <h5 class="modal-title fw-bold"><i class="bi bi-book-half me-2"></i>Panduan Perhitungan Penyusutan Aset</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="p-3 p-md-4 modal-body bg-light text-start" style="font-size: 0.95rem;">
                <div class="p-3 mb-4 bg-white border shadow-sm rounded-3 border-primary-subtle">
                    <h6 class="mb-2 fw-bold text-primary"><i class="bi bi-bank me-2"></i>Dasar Hukum &amp; Waktu Mulai Penyusutan</h6>
                    <p class="mb-2 text-dark">Penyusutan aset <strong>TIDAK</strong> dihitung berdasarkan tanggal Purchase Order (PO), melainkan dari <strong>Tanggal Perolehan (Acquisition Date)</strong>, yaitu saat barang fisik diterima dan siap digunakan.</p>
                    <ul class="mb-3 text-muted small fw-medium">
                        <li><strong>Pembelian via PO:</strong> Dihitung mulai dari tanggal <em>Goods Receipt (GR)</em> oleh Gudang.</li>
                        <li><strong>Import / Hibah Manual:</strong> Dihitung mulai dari tanggal yang diinputkan oleh staf pada form.</li>
                    </ul>
                    <p class="pt-2 mb-0 text-muted small border-top">Sistem ini mengacu pada Standar Akuntansi &amp; Pajak Indonesia (UU PPh Pasal 11 &amp; PMK No 72 Tahun 2023).</p>
                </div>

                <h6 class="mb-3 fw-bold text-dark"><i class="bi bi-calculator me-2 text-success"></i>Metode Penyusutan: Garis Lurus (Straight-Line)</h6>
                <div class="math-formula">
                    <span class="mb-1 text-muted d-block small">1. Menghitung Penyusutan Bulanan:</span>
                    Penyusutan Bulanan = <span class="text-primary">Harga Perolehan</span> / <span class="text-primary">Masa Manfaat (Dalam Bulan)</span>
                </div>
                <div class="math-formula">
                    <span class="mb-1 text-muted d-block small">2. Menghitung Total Susut hingga Hari Ini:</span>
                    Akumulasi Penyusutan = <span class="text-primary">Penyusutan Bulanan</span> × <span class="text-primary">Durasi Pemakaian (Total Bulan)</span>
                </div>
                <div class="border-4 math-formula border-success bg-success-subtle border-start">
                    <span class="mb-1 text-success d-block small">3. Nilai Akhir yang Muncul di Sistem:</span>
                    Nilai Buku Saat Ini = <span class="text-dark">Harga Perolehan</span> - <span class="text-dark">Akumulasi Penyusutan</span>
                </div>
            </div>
            <div class="p-3 bg-white modal-footer border-top">
                <button type="button" class="px-5 shadow-sm btn btn-primary rounded-pill fw-bold w-100 w-md-auto" data-bs-dismiss="modal">Saya Mengerti</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    $(document).ready(function() {
        $('.collapse-row .collapse').on('show.bs.collapse', function() {
            $(this).closest('tr.collapse-row').prev('tr.main-row').addClass('has-open-collapse');
        }).on('hide.bs.collapse', function() {
            $(this).closest('tr.collapse-row').prev('tr.main-row').removeClass('has-open-collapse');
        });

        $(document).on('click', '.btn-delete-asset', function(e) {
            e.preventDefault();
            e.stopPropagation();

            let form = $(this).closest('form');

            Swal.fire({
                title: 'Batalkan & Hapus Aset?',
                text: "Aset yang salah input ini akan dihapus secara permanen beserta log riwayat dan fotonya. Tindakan ini tidak bisa dibatalkan!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="bi bi-trash3-fill me-1"></i> Ya, Hapus Aset!',
                cancelButtonText: 'Batal',
                customClass: { popup: 'rounded-4 shadow-lg border-0' }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Menghapus Data...',
                        html: 'Mohon tunggu sebentar.',
                        allowOutsideClick: false,
                        showConfirmButton: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    form.submit();
                }
            });
        });
    });
</script>
@endpush
