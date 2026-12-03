@extends('layouts.app')

@push('css')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <style>
        /* Sembunyikan search box & length bawaan DataTables */
        .dataTables_filter, .dataTables_length { display: none; }

        /* Modern Pill Tabs */
        .nav-custom-pills {
            background-color: #eef2f6;
            padding: 5px;
            border-radius: 50rem;
            display: inline-flex;
            gap: 4px;
        }
        .nav-custom-pills .nav-link {
            color: #64748b;
            border-radius: 50rem;
            padding: 8px 20px;
            font-weight: 600;
            font-size: 0.875rem;
            transition: all 0.25s ease;
            border: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .nav-custom-pills .nav-link:hover {
            color: #0f172a;
            background-color: rgba(255, 255, 255, 0.5);
        }
        .nav-custom-pills .nav-link.active {
            background-color: #ffffff;
            color: #0d6efd;
            box-shadow: 0 3px 8px rgba(15, 23, 42, 0.08);
        }
        .nav-custom-pills .nav-link.active.tab-paid {
            color: #198754;
        }

        /* Table Styling */
        .table-cashier thead th {
            background-color: #f8fafc;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .table-cashier tbody tr {
            transition: background-color 0.15s ease;
        }
        .table-cashier tbody tr:hover {
            background-color: #f8fafc;
        }
        .overdue-row {
            border-left: 4px solid #ef4444 !important;
            background-color: #fff8f8 !important;
        }
        .normal-row {
            border-left: 4px solid transparent;
        }

        /* Vendor Avatar */
        .vendor-avatar {
            width: 38px;
            height: 38px;
            min-width: 38px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: #ffffff;
            font-size: 0.95rem;
        }

        /* KPI Card */
        .kpi-card {
            border: 1px solid rgba(0, 0, 0, 0.05);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06) !important;
        }
    </style>
@endpush

@section('content')
<div class="pb-5 container-fluid text-dark">

    @php
        $groupedDebts = $debts->groupBy('currency');
        $overdueBills = $debts->filter(function($b) {
            $rem = $b->amount - $b->payments->sum('amount_paid');
            return $b->due_date && \Carbon\Carbon::parse($b->due_date)->isPast() && $rem > 0;
        });
    @endphp

    {{-- =================================================================== --}}
    {{-- 1. HEADER & KARTU RINGKASAN KPI --}}
    {{-- =================================================================== --}}
    <div class="flex-wrap gap-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark">
                <i class="bi bi-safe2-fill me-2 text-primary"></i>Meja Kasir (Pembayaran OPEX)
            </h4>
            <p class="mb-0 text-muted small">Kelola antrean pembayaran, cicilan termin, dan pelunasan tagihan operasional.</p>
        </div>

        <div class="flex-wrap gap-3 d-flex">
            {{-- KPI 1: Antrean / Jumlah Dokumen --}}
            <div class="bg-white shadow-sm card kpi-card rounded-4" style="min-width: 190px;">
                <div class="p-3 card-body d-flex align-items-center">
                    <div class="p-3 bg-primary-subtle text-primary rounded-3 me-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="bi bi-receipt-cutoff fs-5"></i>
                    </div>
                    <div>
                        <div class="text-muted fw-bold text-uppercase" style="font-size: 0.68rem; letter-spacing: 0.8px;">
                            {{ $tab === 'paid' ? 'Tagihan Lunas' : 'Antrean Bayar' }}
                        </div>
                        <div class="fs-5 fw-bolder text-dark">
                            {{ $debts->count() }} <span class="fs-6 fw-normal text-muted">Dokumen</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- KPI 2: Overdue (Hanya tampil di tab Belum Lunas jika ada yg telat) --}}
            @if($tab !== 'paid')
            <div class="bg-white shadow-sm card kpi-card rounded-4" style="min-width: 190px;">
                <div class="p-3 card-body d-flex align-items-center">
                    <div class="p-3 {{ $overdueBills->count() > 0 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-light text-muted' }} rounded-3 me-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="bi bi-alarm-fill fs-5"></i>
                    </div>
                    <div>
                        <div class="text-muted fw-bold text-uppercase" style="font-size: 0.68rem; letter-spacing: 0.8px;">Lewat Jatuh Tempo</div>
                        <div class="fs-5 fw-bolder {{ $overdueBills->count() > 0 ? 'text-warning-emphasis' : 'text-dark' }}">
                            {{ $overdueBills->count() }} <span class="fs-6 fw-normal text-muted">Tagihan</span>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            {{-- KPI 3: Total Sisa Hutang / Total Terbayar --}}
            <div class="bg-white border-0 border-4 shadow-sm card kpi-card rounded-4 border-bottom {{ $tab === 'paid' ? 'border-success' : 'border-danger' }}" style="min-width: 240px;">
                <div class="p-3 card-body d-flex align-items-center">
                    <div class="p-3 {{ $tab === 'paid' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} rounded-3 me-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="bi {{ $tab === 'paid' ? 'bi-check-circle-fill' : 'bi-cash-coin' }} fs-5"></i>
                    </div>
                    <div>
                        <div class="text-muted fw-bold text-uppercase" style="font-size: 0.68rem; letter-spacing: 0.8px;">
                            {{ $tab === 'paid' ? 'Total Sudah Lunas' : 'Total Sisa Hutang' }}
                        </div>
                        @php $hasAmount = false; @endphp
                        @foreach($groupedDebts as $currency => $billsInCurrency)
                            @php
                                $totalPerCurrency = $billsInCurrency->sum(function($b) use ($tab) {
                                    return $tab === 'paid'
                                        ? $b->amount
                                        : ($b->amount - $b->payments->sum('amount_paid'));
                                });
                            @endphp
                            @if($totalPerCurrency > 0)
                                @php $hasAmount = true; @endphp
                                <div class="fs-5 fw-bolder {{ $tab === 'paid' ? 'text-success' : 'text-danger' }} lh-sm">
                                    <span class="fs-6 me-1">{{ $currency }}</span>{{ number_format($totalPerCurrency, 0, ',', '.') }}
                                </div>
                            @endif
                        @endforeach

                        @if(!$hasAmount)
                            <div class="fs-5 fw-bolder text-success">Rp 0</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- =================================================================== --}}
    {{-- 2. NAVIGASI TAB & KONTROL BARIS --}}
    {{-- =================================================================== --}}
    <div class="flex-wrap gap-3 mb-3 d-flex justify-content-between align-items-center">
        <ul class="shadow-sm nav nav-custom-pills">
            <li class="nav-item">
                <a class="nav-link {{ $tab !== 'paid' ? 'active' : '' }}" href="{{ route('payments.index', ['tab' => 'unpaid']) }}">
                    <i class="bi bi-hourglass-split"></i>
                    <span>Belum Lunas / Cicilan</span>
                    <span class="badge rounded-pill {{ $tab !== 'paid' ? 'bg-primary text-white' : 'bg-secondary-subtle text-secondary' }}">
                        {{ $unpaidCount ?? 0 }}
                    </span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link tab-paid {{ $tab === 'paid' ? 'active' : '' }}" href="{{ route('payments.index', ['tab' => 'paid']) }}">
                    <i class="bi bi-check-circle-fill"></i>
                    <span>Riwayat Lunas</span>
                    <span class="badge rounded-pill {{ $tab === 'paid' ? 'bg-success text-white' : 'bg-secondary-subtle text-secondary' }}">
                        {{ $paidCount ?? 0 }}
                    </span>
                </a>
            </li>
        </ul>

        <div class="gap-2 d-flex align-items-center">
            <span class="small text-muted fw-semibold">Tampilkan:</span>
            <select id="filterLength" class="bg-white shadow-sm form-select form-select-sm rounded-pill" style="width: 80px;">
                <option value="10" selected>10</option>
                <option value="25">25</option>
                <option value="50">50</option>
                <option value="100">100</option>
            </select>
        </div>
    </div>

    {{-- =================================================================== --}}
    {{-- 3. AREA FILTER PENCARIAN --}}
    {{-- =================================================================== --}}
    <div class="p-3 mb-4 bg-white border-0 shadow-sm card rounded-4">
        <div class="row g-2 align-items-end">
            <div class="col-lg-3 col-md-6">
                <label class="mb-1 small fw-bold text-muted text-uppercase" style="font-size: 0.68rem;">Pencarian Cepat</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="customSearch" class="form-control border-start-0 bg-light" placeholder="No. Bill, Faktur, Vendor...">
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="mb-1 small fw-bold text-muted text-uppercase" style="font-size: 0.68rem;">Perusahaan (PT)</label>
                <select id="filterPT" class="form-select form-select-sm bg-light">
                    <option value="">-- Semua PT --</option>
                    @foreach($companies as $comp)
                        <option value="{{ $comp->name }}">{{ $comp->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-4">
                <label class="mb-1 small fw-bold text-muted text-uppercase" style="font-size: 0.68rem;">Vendor</label>
                <select id="filterVendor" class="form-select form-select-sm bg-light">
                    <option value="">-- Semua Vendor --</option>
                    @foreach($vendors as $ven)
                        <option value="{{ $ven }}">{{ $ven }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-2 col-md-4">
                <label class="mb-1 small fw-bold text-muted text-uppercase" style="font-size: 0.68rem;">
                    {{ $tab === 'paid' ? 'Status' : 'Status / Tempo' }}
                </label>
                <select id="filterStatus" class="form-select form-select-sm bg-light">
                    <option value="">-- Semua --</option>
                    @if($tab === 'paid')
                        <option value="LUNAS">Lunas (Paid)</option>
                    @else
                        <option value="BARU">Baru (0%)</option>
                        <option value="CICILAN">Cicilan (Partial)</option>
                        <option value="OVERDUE">⚠️ Terlambat (Overdue)</option>
                    @endif
                </select>
            </div>
            <div class="col-lg-2 col-md-4">
                <button id="btnReset" class="btn btn-outline-secondary btn-sm w-100 rounded-pill fw-bold">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                </button>
            </div>
        </div>
    </div>

    {{-- =================================================================== --}}
    {{-- 4. TABEL DATA PEMBAYARAN --}}
    {{-- =================================================================== --}}
    <div class="overflow-hidden bg-white border-0 shadow-sm card rounded-4">
        <div class="table-responsive">
            <table id="tablePayments" class="table mb-0 align-middle table-cashier w-100">
                <thead>
                    <tr>
                        <th class="py-3 ps-4" width="23%">Informasi Dokumen</th>
                        <th class="py-3" width="24%">Penerima (Vendor)</th>
                        <th class="py-3 text-center" width="13%">Jatuh Tempo</th>
                        <th class="py-3" width="21%">Progres Pelunasan</th>
                        <th class="py-3 text-center" width="9%">Status</th>
                        <th class="py-3 text-center pe-4" width="10%">Aksi</th>
                        <th class="d-none">HiddenPT</th>
                    </tr>
                </thead>
                <tbody class="border-top-0">
                    @foreach($debts as $bill)
                        @php
                            $paid      = (float) $bill->payments->sum('amount_paid');
                            $remaining = max(0, (float) $bill->amount - $paid);
                            $percent   = $bill->amount > 0 ? min(100, ($paid / $bill->amount) * 100) : 0;

                            $dueDate   = \Carbon\Carbon::parse($bill->due_date);
                            $isOverdue = $dueDate->isPast() && $remaining > 0;

                            $statusSlug = strtoupper(optional($bill->status)->slug ?? '');
                            $statusText = 'BARU';
                            if ($statusSlug === 'PAID' || $remaining <= 0) {
                                $statusText = 'LUNAS';
                            } elseif ($statusSlug === 'PARTIAL' || $paid > 0) {
                                $statusText = 'CICILAN';
                            }

                            $searchTokens = $statusText . ($isOverdue ? ' OVERDUE' : '');

                            // Generator Warna Avatar Konsisten
                            $colors      = ['#2563eb', '#dc2626', '#059669', '#d97706', '#7c3aed', '#db2777', '#0891b2'];
                            $firstLetter = strtoupper(substr(trim($bill->vendor_name), 0, 1)) ?: 'V';
                            $avatarColor = $colors[ord($firstLetter) % count($colors)];
                        @endphp

                        <tr class="{{ $isOverdue ? 'overdue-row' : 'normal-row' }}">
                            {{-- Kolom 1: Info Dokumen --}}
                            <td class="py-3 ps-4">
                                <a href="{{ route('payments.process', $bill->bill_number) }}" class="fw-bold text-decoration-none text-primary d-block">
                                    {{ $bill->bill_number }}
                                </a>
                                @if(!empty($bill->vendor_invoice_number))
                                    <div class="text-dark" style="font-size: 0.72rem;">
                                        Inv: <span class="fw-semibold">{{ $bill->vendor_invoice_number }}</span>
                                    </div>
                                @endif
                                <div class="mt-1 small text-muted text-truncate" style="max-width: 220px;" title="{{ $bill->company->name ?? '-' }}">
                                    <i class="bi bi-building me-1"></i>{{ $bill->company->name ?? '-' }}
                                </div>
                            </td>

                            {{-- Kolom 2: Vendor dengan Avatar --}}
                            <td class="py-3" data-search="{{ $bill->vendor_name }}">
                                <div class="d-flex align-items-center">
                                    <div class="shadow-sm vendor-avatar me-3" style="background-color: {{ $avatarColor }};">
                                        {{ $firstLetter }}
                                    </div>
                                    <div class="overflow-hidden">
                                        <div class="fw-bold text-dark text-truncate" style="max-width: 200px;" title="{{ $bill->vendor_name }}">
                                            {{ $bill->vendor_name }}
                                        </div>
                                        <div class="small text-muted text-truncate" style="max-width: 200px;" title="{{ $bill->title }}">
                                            {{ $bill->title }}
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- Kolom 3: Jatuh Tempo --}}
                            <td class="py-3 text-center" data-order="{{ $dueDate->format('Y-m-d') }}">
                                <div class="{{ $isOverdue ? 'text-danger fw-bold' : 'text-dark fw-semibold' }}">
                                    {{ $dueDate->format('d M Y') }}
                                </div>
                                @if($isOverdue)
                                    <span class="mt-1 border badge bg-danger-subtle text-danger border-danger-subtle" style="font-size: 0.65rem;">
                                        <i class="bi bi-exclamation-circle-fill me-1"></i>Overdue ({{ $dueDate->diffInDays(now()) }} hr)
                                    </span>
                                @elseif($remaining > 0 && $dueDate->diffInDays(now()) <= 3 && !$dueDate->isPast())
                                    <span class="mt-1 border badge bg-warning-subtle text-warning-emphasis border-warning-subtle" style="font-size: 0.65rem;">
                                        Segera Tempo
                                    </span>
                                @endif
                            </td>

                            {{-- Kolom 4: Progres Pelunasan --}}
                            <td class="py-3 pe-3" data-order="{{ $remaining }}">
                                <div class="mb-1 d-flex justify-content-between align-items-baseline" style="font-size: 0.78rem;">
                                    <span class="text-muted">Total: <strong class="text-dark">{{ $bill->currency }} {{ number_format($bill->amount, 0, ',', '.') }}</strong></span>
                                    <span class="fw-bold {{ $remaining > 0 ? 'text-danger' : 'text-success' }}">
                                        {{ $remaining > 0 ? 'Sisa: ' . number_format($remaining, 0, ',', '.') : 'Lunas 100%' }}
                                    </span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 10px; background-color: #e2e8f0;">
                                    <div class="progress-bar {{ $percent >= 100 ? 'bg-success' : ($percent > 0 ? 'bg-warning' : 'bg-primary') }}"
                                         role="progressbar"
                                         style="width: {{ $percent }}%; border-radius: 10px;"
                                         aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                                    </div>
                                </div>
                            </td>

                            {{-- Kolom 5: Status Badge --}}
                            <td class="py-3 text-center" data-search="{{ $searchTokens }}">
                                @if($statusText === 'LUNAS')
                                    <span class="px-2 py-1 border badge bg-success-subtle text-success border-success-subtle rounded-pill" style="font-size: 0.7rem;">
                                        <i class="bi bi-check-circle-fill me-1"></i>LUNAS
                                    </span>
                                @elseif($statusText === 'CICILAN')
                                    <span class="px-2 py-1 border badge bg-warning-subtle text-warning-emphasis border-warning-subtle rounded-pill" style="font-size: 0.7rem;">
                                        <i class="bi bi-pie-chart-fill me-1"></i>CICILAN
                                    </span>
                                @else
                                    <span class="px-2 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill" style="font-size: 0.7rem;">
                                        <i class="bi bi-file-earmark-text me-1"></i>BARU
                                    </span>
                                @endif
                            </td>

                            {{-- Kolom 6: Aksi --}}
                            <td class="py-3 text-center pe-4">
                                @if($remaining > 0)
                                    <a href="{{ route('payments.process', $bill->bill_number) }}" class="px-3 shadow-sm btn btn-sm btn-primary rounded-pill fw-bold">
                                        Bayar <i class="bi bi-arrow-right ms-1"></i>
                                    </a>
                                @else
                                    <a href="{{ route('payments.process', $bill->bill_number) }}" class="px-3 border btn btn-sm btn-light rounded-pill fw-bold text-secondary">
                                        <i class="bi bi-eye me-1"></i> Detail
                                    </a>
                                @endif
                            </td>

                            {{-- Kolom 7: Hidden untuk Filter PT --}}
                            <td class="d-none">{{ $bill->company->name ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function() {
            var table = $('#tablePayments').DataTable({
                "dom": 'rt<"d-flex flex-wrap justify-content-between align-items-center px-4 py-3 border-top bg-light"ip>',
                "ordering": true,
                "order": [[2, "asc"]], // Urutkan berdasarkan Jatuh Tempo terdekat
                "pageLength": 10,
                "language": {
                    "emptyTable": "<div class='py-5 text-center'><i class='mb-2 opacity-50 bi bi-inbox fs-1 text-muted d-block'></i><h6 class='fw-bold text-dark'>Antrean Bersih!</h6><p class='mb-0 text-muted small'>Tidak ada data tagihan pada kategori ini.</p></div>",
                    "zeroRecords": "<div class='py-4 text-center text-muted small'><i class='bi bi-search me-1'></i>Tidak ditemukan tagihan yang cocok dengan filter pencarian.</div>",
                    "info": "<span class='text-muted small'>Menampilkan <strong>_START_</strong> - <strong>_END_</strong> dari <strong>_TOTAL_</strong> tagihan</span>",
                    "infoEmpty": "<span class='text-muted small'>Menampilkan 0 tagihan</span>",
                    "paginate": {
                        "next": "<i class='bi bi-chevron-right'></i>",
                        "previous": "<i class='bi bi-chevron-left'></i>"
                    }
                },
                "columnDefs": [
                    { "orderable": false, "targets": [5] },
                    { "searchable": true, "targets": [6] }
                ]
            });

            // Filter Custom
            $('#customSearch').on('keyup', function () {
                table.search(this.value).draw();
            });

            $('#filterPT').on('change', function () {
                let val = $.fn.dataTable.util.escapeRegex(this.value);
                table.column(6).search(val ? '^' + val + '$' : '', true, false).draw();
            });

            $('#filterVendor').on('change', function () {
                let val = $.fn.dataTable.util.escapeRegex(this.value);
                table.column(1).search(val ? '^' + val + '$' : '', true, false).draw();
            });

            $('#filterStatus').on('change', function () {
                let val = $.fn.dataTable.util.escapeRegex(this.value);
                table.column(4).search(val ? val : '', true, false).draw();
            });

            $('#filterLength').on('change', function() {
                table.page.len(parseInt(this.value)).draw();
            });

            // Reset Semua Filter
            $('#btnReset').on('click', function () {
                $('#customSearch, #filterPT, #filterVendor, #filterStatus').val('');
                $('#filterLength').val('10');
                table.search('').columns().search('').page.len(10).draw();
            });
        });
    </script>
@endpush