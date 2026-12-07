@extends('layouts.app')

@section('content')
@php
    $colorOptions = [
        'secondary' => 'Abu-abu (Secondary) — Draft / Menunggu',
        'warning'   => 'Kuning (Warning) — Pending / Proses Approval',
        'info'      => 'Biru Muda (Info) — Sebagian / Dalam Pengiriman',
        'primary'   => 'Biru (Primary) — Disetujui / Aktif',
        'success'   => 'Hijau (Success) — Selesai / Lunas (Paid)',
        'danger'    => 'Merah (Danger) — Ditolak / Batal / Overdue',
        'dark'      => 'Gelap (Dark) — Arsip / Ditutup',
    ];
@endphp

<div class="pb-5 container-fluid text-dark">
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-stoplights-fill me-2 text-primary"></i> Master Status Dokumen (Statuses)
            </h4>
            <div class="mt-1 text-muted small">Kelola daftar status alur dokumen per modul (PR, PO, GR, INV, OPEX, ASSET), warna badge, dan urutan tampilnya.</div>
        </div>
        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddStatus">
            <i class="bi bi-plus-circle me-1"></i> Tambah Status Baru
        </button>
    </div>

    @if(session('success'))
        <div class="border-0 border-4 shadow-sm alert alert-success rounded-4 fw-bold border-start border-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="border-0 border-4 shadow-sm alert alert-danger rounded-4 fw-bold border-start border-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="border-0 shadow-sm alert alert-danger rounded-4 small alert-dismissible fade show">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('statuses.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Nama Status atau Slug</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchStatus" class="form-control border-start-0 bg-light" placeholder="Contoh: Approved, Paid, draft, pending..." value="{{ request('search') }}">
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Filter Modul (Type)</label>
                    <select name="type" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Modul</option>
                        @foreach($types as $t)
                            <option value="{{ $t }}" {{ request('type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="gap-2 col-md-3 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100"><i class="bi bi-funnel-fill me-1"></i> Filter</button>
                    @if(request()->hasAny(['search', 'type']))
                        <a href="{{ route('statuses.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Status Dokumen</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="statusCountBadge">Menampilkan {{ $statuses->count() }} dari {{ $statuses->total() }} Status</span>
        </div>
        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="statusTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="14%">Modul (Type)</th>
                        <th class="py-3 text-center" width="10%">Urutan</th>
                        <th class="py-3" width="23%">Nama Status</th>
                        <th class="py-3" width="20%">Slug Sistem</th>
                        <th class="py-3 text-center" width="18%">Pratinjau Badge</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($statuses as $st)
                    @php
                        $badgeColor = $st->color ?: 'secondary';
                    @endphp
                    <tr class="status-row">
                        <td class="py-3 ps-4">
                            <span class="px-3 py-1 border badge bg-dark-subtle text-dark border-dark-subtle rounded-pill fw-bold font-monospace">
                                {{ $st->type }}
                            </span>
                        </td>
                        <td class="py-3 text-center">
                            <span class="px-2 py-1 border badge bg-light text-secondary rounded-pill fw-bold">#{{ $st->sequence }}</span>
                        </td>
                        <td class="py-3 fw-bold text-dark">{{ $st->name }}</td>
                        <td class="py-3">
                            <code class="px-2 py-1 border rounded bg-light text-secondary">{{ $st->slug }}</code>
                        </td>
                        <td class="py-3 text-center">
                            <span class="px-3 py-1 border badge bg-{{ $badgeColor }}-subtle text-{{ $badgeColor }} border-{{ $badgeColor }}-subtle rounded-pill fw-bold">
                                {{ $st->name }}
                            </span>
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditStatus{{ $st->id }}">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </button>
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-status"
                                data-url="{{ route('statuses.destroy', $st->id) }}"
                                data-name="[{{ $st->type }}] {{ $st->name }}">
                                <i class="bi bi-trash-fill"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="py-5 text-center text-muted">Belum ada data Status Dokumen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($statuses->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">{{ $statuses->links() }}</div>
        @endif
    </div>
</div>

@foreach($statuses as $st)
<div class="modal fade" id="modalEditStatus{{ $st->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('statuses.update', $st->id) }}" method="POST">
                @csrf @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Status Dokumen</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3 row g-2">
                        <div class="col-md-8">
                            <label class="form-label fw-bold small text-muted">Modul (Type) <span class="text-danger">*</span></label>
                            <input type="text" name="type" class="shadow-sm form-control text-uppercase fw-bold" maxlength="50" value="{{ $st->type }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold small text-muted">Urutan <span class="text-danger">*</span></label>
                            <input type="number" name="sequence" class="shadow-sm form-control fw-bold" min="1" max="999" value="{{ $st->sequence }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Tampilan Status <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control fw-semibold" value="{{ $st->name }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Slug Sistem <span class="text-danger">*</span></label>
                        <input type="text" name="slug" class="shadow-sm form-control font-monospace" value="{{ $st->slug }}" required>
                        <div class="form-text text-warning-emphasis small"><i class="bi bi-info-circle me-1"></i>Pastikan slug tetap konsisten jika dipakai pada kondisi kode controller.</div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Warna Badge <span class="text-danger">*</span></label>
                        <select name="color" class="shadow-sm form-select" required>
                            @foreach($colorOptions as $cKey => $cLabel)
                                <option value="{{ $cKey }}" {{ $st->color === $cKey ? 'selected' : '' }}>{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-primary rounded-pill fw-bold">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

<div class="modal fade" id="modalAddStatus" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('statuses.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Status Dokumen</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3 row g-2">
                        <div class="col-md-8">
                            <label class="form-label fw-bold small text-muted">Modul (Type) <span class="text-danger">*</span></label>
                            <input type="text" name="type" list="moduleTypeList" class="shadow-sm form-control text-uppercase fw-bold" maxlength="50" placeholder="Contoh: PR, PO, GR, INV, OPEX" required>
                            <datalist id="moduleTypeList">
                                @foreach($types as $t)
                                    <option value="{{ $t }}">
                                @endforeach
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold small text-muted">Urutan (Auto)</label>
                            <input type="number" name="sequence" class="shadow-sm form-control fw-bold" min="1" max="999" placeholder="Auto">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Tampilan Status <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Contoh: Menunggu Persetujuan, Lunas" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Slug Sistem (Kosongkan = Auto dari Nama)</label>
                        <input type="text" name="slug" class="shadow-sm form-control font-monospace" placeholder="Contoh: pending_approval, paid">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Warna Badge <span class="text-danger">*</span></label>
                        <select name="color" class="shadow-sm form-select" required>
                            @foreach($colorOptions as $cKey => $cLabel)
                                <option value="{{ $cKey }}">{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;"><i class="bi bi-trash3-fill fs-4"></i></div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Status Dokumen?</h6>
                <p class="mb-2 text-muted small">Status berikut akan dihapus permanen:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteStatusName">-</div>
                <form id="formDeleteStatus" method="POST" class="gap-2 d-flex justify-content-center">
                    @csrf @method('DELETE')
                    <button type="button" class="px-3 border btn btn-light rounded-pill fw-semibold w-50" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-3 btn btn-danger rounded-pill fw-semibold w-50">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.getElementById('liveSearchStatus')?.addEventListener('input', function () {
        const kw = this.value.toLowerCase().trim();
        let count = 0;
        document.querySelectorAll('#statusTable tbody .status-row').forEach(r => {
            const m = r.textContent.toLowerCase().includes(kw);
            r.style.display = m ? '' : 'none';
            if (m) count++;
        });
        const b = document.getElementById('statusCountBadge');
        if (b) b.textContent = `Menampilkan ${count} Status`;
    });
    document.querySelectorAll('.btn-delete-status').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('formDeleteStatus').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteStatusName').textContent = this.getAttribute('data-name');
            new bootstrap.Modal(document.getElementById('deleteStatusModal')).show();
        });
    });
</script>
@endsection