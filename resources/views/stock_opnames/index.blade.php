@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER & TOMBOL AKSI UTAMA --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-ui-checks-grid me-2 text-warning"></i> Audit &amp; Stock Opname
            </h4>
            <div class="mt-1 text-muted small">Kelola dan pantau perhitungan fisik persediaan gudang.</div>
        </div>

        <div>
            <a href="{{ route('stock-opnames.create') }}" class="px-4 shadow-sm btn btn-warning fw-bold text-dark rounded-pill text-nowrap">
                <i class="bi bi-plus-lg me-1"></i> Buka Sesi Opname
            </a>
        </div>
    </div>

    {{-- ALERT NOTIFIKASI --}}
    @if(session('success'))
        <div class="p-3 mb-4 border-0 border-4 shadow-sm alert alert-success rounded-4 fw-bold border-start border-success d-flex align-items-center alert-dismissible fade show">
            <i class="bi bi-check-circle-fill fs-4 me-3"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="p-3 mb-4 border-0 border-4 shadow-sm alert alert-danger rounded-4 fw-bold border-start border-danger d-flex align-items-center alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
            <div>{{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- BAR PENCARIAN & FILTER MULTI-KRITERIA --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('stock-opnames.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari No. Dokumen / Auditor</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0 bg-light"
                               placeholder="No dokumen SO atau nama pembuat..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Lokasi Gudang</label>
                    <select name="warehouse_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Gudang</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ request('warehouse_id') == $wh->id ? 'selected' : '' }}>
                                {{ $wh->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Status Opname</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft / Menghitung</option>
                        <option value="pending_approval" {{ request('status') === 'pending_approval' ? 'selected' : '' }}>Menunggu Persetujuan</option>
                        <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Disetujui / Selesai</option>
                        <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Ditolak</option>
                    </select>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Periode Tanggal Mulai</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="date_from" class="form-control bg-light" value="{{ request('date_from') }}" title="Dari Tanggal">
                        <input type="date" name="date_to" class="form-control bg-light" value="{{ request('date_to') }}" title="Sampai Tanggal">
                    </div>
                </div>

                <div class="gap-2 col-lg-2 col-md-12 d-flex">
                    <button type="submit" class="btn btn-warning text-dark fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'warehouse_id', 'status', 'date_from', 'date_to']))
                        <a href="{{ route('stock-opnames.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL DATA --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card rounded-4 border-top border-warning">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Sesi Audit &amp; Stock Opname</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill">
                Menampilkan {{ $opnames->count() }} dari {{ $opnames->total() }} Dokumen
            </span>
        </div>

        <div class="p-0 card-body">
            <div class="table-responsive">
                <table class="table mb-0 align-middle table-hover">
                    <thead class="table-light text-muted small text-uppercase fw-bold border-bottom">
                        <tr>
                            <th class="py-3 ps-4">Dokumen Opname</th>
                            <th class="py-3">Tanggal Mulai</th>
                            <th class="py-3">Lokasi Gudang</th>
                            <th class="py-3 text-end">Valuasi Sistem</th>
                            <th class="py-3 text-end">Total Selisih</th>
                            <th class="py-3 text-center">Status</th>
                            <th class="py-3 text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($opnames as $so)
                           @php
                                $hasApprovals = isset($so->approvals) && $so->approvals->count() > 0;
                                $statusSlug = optional($so->status)->slug ?? 'draft';
                                $statusName = optional($so->status)->name ?? 'Draft / Menghitung';

                                // Sinkronisasi Status Approval
                                if ($hasApprovals) {
                                    $pendingApproval = $so->approvals->reject(function($app) {
                                        $st = strtoupper($app->status ?? '');
                                        return $st === 'APPROVED' || $st === 'REJECTED';
                                    })->first();

                                    $isRejected = $so->approvals->contains(function($app) {
                                        return strtoupper($app->status ?? '') === 'REJECTED';
                                    });

                                    if ($isRejected) {
                                        $statusSlug = 'rejected';
                                        $statusName = 'Ditolak';
                                    } elseif ($pendingApproval) {
                                        $statusSlug = 'pending_approval';
                                        $statusName = 'Menunggu Persetujuan';
                                    } else {
                                        $statusSlug = 'approved';
                                        $statusName = 'Disetujui / Selesai';
                                    }
                                }

                                $badgeClass = match($statusSlug) {
                                    'draft' => 'bg-secondary-subtle text-secondary border-secondary-subtle',
                                    'pending_approval', 'pending' => 'bg-warning-subtle text-warning border-warning-subtle',
                                    'approved' => 'bg-success-subtle text-success border-success-subtle',
                                    'rejected' => 'bg-danger-subtle text-danger border-danger-subtle',
                                    default => 'bg-light text-dark border'
                                };
                            @endphp
                        <tr>
                            <td class="py-3 ps-4">
                                <a href="{{ route('stock-opnames.show', $so->id) }}" class="fw-bold text-primary text-decoration-none">
                                    {{ $so->document_number }}
                                </a>
                                <div class="mt-1 small text-muted"><i class="bi bi-person me-1"></i>{{ optional($so->creator)->name ?? 'Sistem' }}</div>
                            </td>
                            <td class="fw-semibold text-dark">{{ \Carbon\Carbon::parse($so->start_date)->format('d M Y') }}</td>
                            <td>
                                <span class="px-3 py-1 border badge bg-light text-dark border-secondary-subtle rounded-pill">
                                    <i class="bi bi-shop me-1 text-muted"></i>{{ optional($so->warehouse)->name }}
                                </span>
                            </td>
                            <td class="text-end fw-semibold text-secondary">Rp {{ number_format($so->total_system_value, 0, ',', '.') }}</td>
                            <td class="text-end fw-bold {{ $so->total_variance_value > 0 ? 'text-danger' : 'text-success' }}">
                                Rp {{ number_format($so->total_variance_value, 0, ',', '.') }}
                            </td>
                            <td class="text-center">
                                <span class="px-3 py-2 border badge rounded-pill {{ $badgeClass }}">
                                    {{ strtoupper($statusName) }}
                                </span>
                            </td>
                            <td class="text-end pe-4 text-nowrap">
                                @if($statusSlug === 'draft' || empty($so->status_id))
                                    <a href="{{ route('stock-opnames.edit', $so->id) }}" class="px-3 shadow-sm btn btn-sm btn-warning fw-bold text-dark rounded-pill">
                                        <i class="bi bi-pencil-square me-1"></i> Input Fisik
                                    </a>
                                @else
                                    <a href="{{ route('stock-opnames.show', $so->id) }}" class="px-3 btn btn-sm btn-outline-primary fw-bold rounded-pill">
                                        <i class="bi bi-eye me-1"></i> Lihat Detail
                                    </a>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="py-5 text-center text-muted">
                                <i class="mb-3 opacity-50 bi bi-ui-checks-grid fs-1 d-block text-secondary"></i>
                                @if(request()->hasAny(['search', 'warehouse_id', 'status', 'date_from', 'date_to']))
                                    <h6 class="fw-bold text-dark">Data Tidak Ditemukan</h6>
                                    <small>Tidak ada dokumen Stock Opname yang sesuai dengan filter yang dipilih.</small>
                                @else
                                    Belum ada riwayat Stock Opname. Mulai buat sesi baru!
                                @endif
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- PAGINATION Bawah Tabel --}}
        @if($opnames->hasPages())
        <div class="py-3 bg-white card-footer border-top pe-4">
            {{ $opnames->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
