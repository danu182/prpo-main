@extends('layouts.app')

@push('css')
<style>
    .inv-kpi-card {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #ffffff;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .inv-kpi-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.06) !important;
    }
    .kpi-icon-box {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
    }
    .quick-action-btn {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 0.75rem 1rem;
        background: #ffffff;
        color: #1e293b;
        font-weight: 600;
        font-size: 0.85rem;
        transition: all 0.2s ease;
        display: flex;
        align-items: center;
        gap: 0.65rem;
        text-decoration: none;
    }
    .quick-action-btn:hover {
        background: #f8fafc;
        border-color: #0d6efd;
        color: #0d6efd;
        transform: translateY(-1px);
    }
    .section-card {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
    }
    .table-dash thead th {
        background-color: #f8fafc;
        color: #64748b;
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        font-weight: 700;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.75rem 1rem;
    }
    .table-dash tbody td {
        padding: 0.75rem 1rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.84rem;
    }
</style>
@endpush

@section('content')
<div class="pb-5 container-fluid px-2 px-md-4 text-dark">

    {{-- HEADER & FILTER GUDANG --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-lg-row justify-content-between align-items-lg-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark">
                <i class="bi bi-speedometer2 me-2 text-primary"></i>Dashboard Gudang &amp; Inventory
            </h4>
            <p class="mb-0 text-muted small">Ringkasan saldo fisik, nilai persediaan, peringatan restock, dan aktivitas keluar-masuk barang.</p>
        </div>

        <div class="gap-2 d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center">
            <form action="{{ route('inventory.dashboard') }}" method="GET" class="d-flex gap-2">
                <select name="warehouse_id" class="bg-white border shadow-sm form-select rounded-pill fw-semibold" style="min-width: 220px;" onchange="this.form.submit()">
                    <option value="">Semua Gudang (Konsolidasi)</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" {{ (string) $warehouseId === (string) $wh->id ? 'selected' : '' }}>
                            {{ $wh->name }}
                        </option>
                    @endforeach
                </select>
                @if($warehouseId)
                    <a href="{{ route('inventory.dashboard') }}" class="border shadow-sm btn btn-light rounded-pill text-danger fw-bold" title="Reset Filter Gudang">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </form>

            <a href="{{ route('inventory.index', ['warehouse_id' => $warehouseId]) }}" class="px-4 shadow-sm btn btn-primary rounded-pill fw-bold text-nowrap">
                <i class="bi bi-boxes me-1"></i> Kartu Stok Lengkap
            </a>
        </div>
    </div>

    {{-- 4 KARTU KPI UTAMA --}}
    <div class="mb-4 row g-3">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="p-3 shadow-sm inv-kpi-card h-100 border-start border-4 border-primary">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Total Nilai Persediaan</div>
                        <h4 class="mb-1 fw-bolder text-dark">Rp {{ number_format($totalValuation, 0, ',', '.') }}</h4>
                        <div class="small text-muted">Estimasi harga PO terakhir</div>
                    </div>
                    <div class="kpi-icon-box bg-primary-subtle text-primary">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="p-3 shadow-sm inv-kpi-card h-100 border-start border-4 border-success">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Total Saldo Fisik</div>
                        <h4 class="mb-1 fw-bolder text-success">{{ number_format($totalUnits, 0, ',', '.') }} <span class="fs-6 fw-normal text-muted">Unit</span></h4>
                        <div class="small text-muted">Dari {{ number_format($totalSku, 0, ',', '.') }} SKU terdaftar</div>
                    </div>
                    <div class="kpi-icon-box bg-success-subtle text-success">
                        <i class="bi bi-box-seam-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('inventory.smart_restock', ['warehouse_id' => $warehouseId]) }}" class="text-decoration-none">
                <div class="p-3 shadow-sm inv-kpi-card h-100 border-start border-4 border-danger">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="mb-1 text-danger small fw-bold text-uppercase" style="font-size: 0.7rem;">Perlu Restock (Kritis)</div>
                            <h4 class="mb-1 fw-bolder text-danger">{{ $criticalItems->count() }} <span class="fs-6 fw-normal text-muted">Item</span></h4>
                            <div class="small text-danger-emphasis">{{ $outOfStockCount }} SKU bersaldo kosong (0)</div>
                        </div>
                        <div class="kpi-icon-box bg-danger-subtle text-danger">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                        </div>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <a href="{{ route('fixed-assets.index', ['warehouse_id' => $warehouseId]) }}" class="text-decoration-none">
                <div class="p-3 shadow-sm inv-kpi-card h-100 border-start border-4 border-info">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Aset Tetap di Gudang</div>
                            <h4 class="mb-1 fw-bolder text-info-emphasis">{{ number_format($availableAssetsCount, 0, ',', '.') }} <span class="fs-6 fw-normal text-muted">Unit</span></h4>
                            <div class="small text-muted">Status Available (Siap Pakai)</div>
                        </div>
                        <div class="kpi-icon-box bg-info-subtle text-info-emphasis">
                            <i class="bi bi-pc-display"></i>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    {{-- BARIS AKSES CEPAT MODUL INVENTORY --}}
    <div class="mb-4 row g-2">
        <div class="col-6 col-md-3">
            <a href="{{ route('inventory.smart_restock', ['warehouse_id' => $warehouseId]) }}" class="shadow-sm quick-action-btn">
                <i class="bi bi-magic text-danger fs-5"></i>
                <span>Smart Restock (Auto PR)</span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="{{ route('inventory.stock-as-of', ['warehouse_id' => $warehouseId]) }}" class="shadow-sm quick-action-btn">
                <i class="bi bi-arrow-left-right text-primary fs-5"></i>
                <span>Laporan Mutasi Stok</span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="{{ route('inventory.valuation', ['warehouse_id' => $warehouseId]) }}" class="shadow-sm quick-action-btn">
                <i class="bi bi-graph-up-arrow text-success fs-5"></i>
                <span>Laporan Valuasi Aset</span>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="{{ route('inventory.price-analysis') }}" class="shadow-sm quick-action-btn">
                <i class="bi bi-tags-fill text-warning fs-5"></i>
                <span>Analisa Harga Beli</span>
            </a>
        </div>
    </div>

    {{-- GRAFIK TREN MUTASI & RINGKASAN PER GUDANG --}}
    <div class="mb-4 row g-4">
        <div class="col-12 col-lg-7">
            <div class="p-3 p-md-4 section-card h-100">
                <div class="mb-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-bar-chart-line-fill me-2 text-primary"></i>Tren Mutasi Barang (7 Hari Terakhir)</h6>
                        <small class="text-muted">Perbandingan kuantitas barang masuk (IN) dan keluar (OUT)</small>
                    </div>
                </div>
                <div style="position: relative; height: 265px;">
                    <canvas id="mutationTrendChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="p-3 p-md-4 section-card h-100">
                <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-building-fill me-2 text-success"></i>Distribusi Stok per Gudang</h6>
                <p class="mb-3 text-muted small">Klik nama gudang untuk memfilter dashboard</p>

                <div class="gap-3 d-flex flex-column">
                    @forelse($warehouseSummary as $whSum)
                        @php
                            $pct = $totalValuation > 0 ? round(($whSum->value / $totalValuation) * 100, 1) : 0;
                        @endphp
                        <a href="{{ route('inventory.dashboard', ['warehouse_id' => $whSum->id]) }}" class="p-3 border rounded-3 text-decoration-none {{ (string)$warehouseId === (string)$whSum->id ? 'border-primary bg-primary-subtle bg-opacity-25' : 'bg-light' }}">
                            <div class="mb-1 d-flex justify-content-between align-items-center">
                                <span class="fw-bold text-dark"><i class="bi bi-shop me-1 text-primary"></i>{{ $whSum->name }}</span>
                                <span class="badge bg-white text-dark border">{{ number_format($whSum->units, 0, ',', '.') }} Unit ({{ $whSum->sku_count }} SKU)</span>
                            </div>
                            <div class="mb-2 d-flex justify-content-between align-items-center small">
                                <span class="text-muted">Estimasi Nilai:</span>
                                <span class="fw-bold text-success">Rp {{ number_format($whSum->value, 0, ',', '.') }} ({{ $pct }}%)</span>
                            </div>
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar bg-primary" role="progressbar" style="width: {{ min(100, $pct) }}%"></div>
                            </div>
                        </a>
                    @empty
                        <div class="py-4 text-center text-muted small">Belum ada data gudang terdaftar.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- TABEL STOK KRITIS & AKTIVITAS MUTASI TERBARU --}}
    <div class="row g-4">
        {{-- KIRI: PERINGATAN STOK KRITIS --}}
        <div class="col-12 col-lg-5">
            <div class="overflow-hidden section-card h-100">
                <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-danger"><i class="bi bi-exclamation-diamond-fill me-2"></i>Peringatan Stok Minimum</h6>
                    @if($criticalItems->count() > 0)
                        <a href="{{ route('inventory.smart_restock', ['warehouse_id' => $warehouseId]) }}" class="btn btn-sm btn-danger rounded-pill fw-bold px-3">
                            Buat PR Restock
                        </a>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table mb-0 table-dash">
                        <thead>
                            <tr>
                                <th>Barang &amp; Gudang</th>
                                <th class="text-center">Sisa / Min</th>
                                <th class="text-end">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($criticalItems->take(8) as $crit)
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark">{{ optional($crit->item)->name ?? '-' }}</div>
                                        <div class="text-muted" style="font-size: 0.74rem;">
                                            <span class="badge bg-light text-secondary border me-1">{{ optional($crit->item)->code }}</span>
                                            {{ optional($crit->warehouse)->name ?? '-' }}
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-bold text-danger">{{ number_format($crit->real_qty, 0, ',', '.') }}</span>
                                        <span class="text-muted">/ {{ number_format($crit->min_stock, 0, ',', '.') }} {{ optional(optional($crit->item)->uom)->code ?? 'PCS' }}</span>
                                    </td>
                                    <td class="text-end">
                                        @if($crit->real_qty <= 0)
                                            <span class="badge bg-danger">HABIS</span>
                                        @else
                                            <span class="badge bg-warning text-dark">MENIPIS</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="py-5 text-center text-muted">
                                        <i class="mb-2 bi bi-check-circle-fill text-success fs-3 d-block"></i>
                                        Semua stok berada di atas batas minimum.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- KANAN: 10 MUTASI STOK TERBARU --}}
        <div class="col-12 col-lg-7">
            <div class="overflow-hidden section-card h-100">
                <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-clock-history me-2 text-primary"></i>Aktivitas Mutasi Terakhir</h6>
                    <a href="{{ route('inventory.stock-as-of', ['warehouse_id' => $warehouseId]) }}" class="small fw-bold text-decoration-none">Lihat Semua &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0 table-dash">
                        <thead>
                            <tr>
                                <th>Waktu &amp; Ref</th>
                                <th>Barang &amp; Gudang</th>
                                <th class="text-center">Tipe</th>
                                <th class="text-end">Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentMutations as $mut)
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $mut->reference_number ?? '-' }}</div>
                                        <div class="text-muted" style="font-size: 0.72rem;">{{ \Carbon\Carbon::parse($mut->created_at)->format('d M Y H:i') }}</div>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ optional($mut->item)->name ?? '-' }}</div>
                                        <div class="text-muted" style="font-size: 0.74rem;">{{ optional($mut->warehouse)->name ?? '-' }}</div>
                                    </td>
                                    <td class="text-center">
                                        @if($mut->type === 'IN')
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">MASUK (IN)</span>
                                        @else
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">KELUAR (OUT)</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold {{ $mut->type === 'IN' ? 'text-success' : 'text-danger' }}">
                                        {{ $mut->type === 'IN' ? '+' : '-' }}{{ number_format($mut->qty, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-5 text-center text-muted">Belum ada catatan mutasi stok.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const ctx = document.getElementById('mutationTrendChart');
        if (!ctx) return;

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: @json($daysLabels),
                datasets: [
                    {
                        label: 'Barang Masuk (IN)',
                        data: @json($daysIn),
                        backgroundColor: 'rgba(25, 135, 84, 0.82)',
                        borderRadius: 6,
                        maxBarThickness: 28
                    },
                    {
                        label: 'Barang Keluar (OUT)',
                        data: @json($daysOut),
                        backgroundColor: 'rgba(220, 53, 69, 0.82)',
                        borderRadius: 6,
                        maxBarThickness: 28
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { usePointStyle: true, boxWidth: 8 }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    });
</script>
@endpush