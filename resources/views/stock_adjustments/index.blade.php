@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER HALAMAN --}}
    <div class="flex-wrap gap-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-journal-text text-warning me-2"></i> Riwayat Penyesuaian Stock
            </h4>
            <div class="mt-1 text-muted small">Daftar seluruh penyesuaian stok dan koreksi inventaris.</div>
        </div>
        <div>
            <a href="{{ route('stock-adjustments.create') }}" class="px-4 shadow-sm btn btn-warning text-dark fw-bold rounded-pill">
                <i class="bi bi-plus-lg me-1"></i> Buat Penyesuaian Stok Baru
            </a>
        </div>
    </div>

    {{-- FLASH MESSAGES --}}
    @if(session('success'))
        <div class="border-0 border-4 shadow-sm alert alert-success alert-dismissible fade show rounded-3 border-start border-success">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- KARTU PENCARIAN & FILTER --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 bg-white p-md-4 card-body rounded-4">
            <form action="{{ route('stock-adjustments.index') }}" method="GET" class="row g-3 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted text-uppercase">Pencarian Cepat</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0"
                               value="{{ request('search') }}"
                               placeholder="No. Dokumen, Nama/Kode Barang, PIC, Alasan...">
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted text-uppercase">Lokasi Gudang</label>
                    <select name="warehouse_id" class="form-select form-select-sm">
                        <option value="">-- Semua Gudang --</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ (string) request('warehouse_id') === (string) $wh->id ? 'selected' : '' }}>
                                {{ $wh->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted text-uppercase">Dari Tanggal BA</label>
                    <input type="date" name="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
                </div>

                <div class="col-lg-2 col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted text-uppercase">Sampai Tanggal BA</label>
                    <input type="date" name="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
                </div>

                <div class="gap-1 col-lg-1 col-md-4 d-flex">
                    <button type="submit" class="btn btn-sm btn-warning text-dark fw-bold w-100" title="Terapkan Filter">
                        <i class="bi bi-funnel-fill"></i>
                    </button>
                    @if(request()->hasAny(['search', 'warehouse_id', 'date_from', 'date_to']) && (request('search') || request('warehouse_id') || request('date_from') || request('date_to')))
                        <a href="{{ route('stock-adjustments.index') }}" class="btn btn-sm btn-outline-secondary" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL UTAMA --}}
    <div class="border-0 border-4 shadow-sm card rounded-4 border-top border-warning">
        <div class="p-0 card-body">
            <div class="table-responsive">
                <table class="table mb-0 align-middle table-hover">
                    <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                        <tr>
                            <th class="py-3 ps-4" width="16%">No. Dokumen</th>
                            <th class="py-3" width="14%">Tanggal BA</th>
                            <th class="py-3" width="16%">Lokasi Gudang</th>
                            <th class="py-3 text-center" width="10%">Total Item</th>
                            <th class="py-3" width="19%">Di-Opname Oleh</th>
                            <th class="py-3" width="18%">Keterangan / Alasan</th>
                            <th class="py-3 pe-4 text-end" width="7%">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($adjustments as $adj)
                        <tr>
                            <td class="py-3 ps-4">
                                <span class="fw-bold text-primary">{{ $adj->adjustment_number }}</span>
                            </td>
                            <td class="py-3 fw-semibold">
                                {{ \Carbon\Carbon::parse($adj->adjustment_date)->format('d M Y') }}
                            </td>
                            <td class="py-3">
                                <span class="px-3 border badge bg-info-subtle text-info-emphasis border-info-subtle rounded-pill">
                                    <i class="bi bi-shop me-1"></i> {{ optional($adj->warehouse)->name ?? '-' }}
                                </span>
                            </td>
                            <td class="py-3 text-center">
                                <span class="badge bg-secondary rounded-pill">
                                    {{ $adj->items_count ?? $adj->items->count() }} Item
                                </span>
                            </td>
                            <td class="py-3">
                                <div class="d-flex align-items-center">
                                    <div class="rounded-circle bg-warning-subtle d-flex align-items-center justify-content-center me-2" style="width: 30px; height: 30px;">
                                        <i class="bi bi-person-fill text-warning"></i>
                                    </div>
                                    <div class="fw-bold text-dark small">
                                        {{ optional($adj->adjuster)->name ?? 'Sistem' }}
                                    </div>
                                </div>
                            </td>
                            <td class="py-3">
                                <div class="text-muted small text-truncate" style="max-width: 220px;" title="{{ $adj->reason }}">
                                    {{ $adj->reason }}
                                </div>
                            </td>
                            <td class="py-3 pe-4 text-end">
                                <a href="{{ route('stock-adjustments.show', $adj->id) }}" class="px-3 btn btn-sm btn-outline-primary rounded-pill fw-bold">
                                    Rincian
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="py-5 text-center text-muted">
                                <i class="mb-3 opacity-25 bi bi-clipboard-x display-4 d-block"></i>
                                @if(request()->hasAny(['search', 'warehouse_id', 'date_from', 'date_to']) && (request('search') || request('warehouse_id') || request('date_from') || request('date_to')))
                                    <p class="mb-1 fw-bold">Tidak ada data penyesuaian stok yang sesuai dengan filter.</p>
                                    <a href="{{ route('stock-adjustments.index') }}" class="mt-2 btn btn-sm btn-outline-secondary rounded-pill">
                                        Reset Pencarian
                                    </a>
                                @else
                                    <p class="mb-0 fw-bold">Belum ada data penyesuaian stok.</p>
                                    <small>Lakukan Stock Opname untuk menyeimbangkan fisik gudang dengan sistem.</small>
                                @endif
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- PAGINATION --}}
        @if($adjustments->hasPages())
        <div class="flex-wrap gap-2 p-3 bg-light card-footer border-top d-flex justify-content-between align-items-center">
            <small class="text-muted">
                Menampilkan {{ $adjustments->firstItem() }}–{{ $adjustments->lastItem() }} dari {{ $adjustments->total() }} dokumen
            </small>
            <div>
                {{ $adjustments->links() }}
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
