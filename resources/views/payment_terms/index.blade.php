@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-calendar-check-fill me-2 text-primary"></i> Master Termin Pembayaran (TOP)
            </h4>
            <div class="mt-1 text-muted small">Kelola jangka waktu jatuh tempo pembayaran ke vendor (COD, Net 7, Net 14, Net 30, Net 45, dll).</div>
        </div>

        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddPaymentTerm">
            <i class="bi bi-plus-circle me-1"></i> Tambah Termin Baru
        </button>
    </div>

    {{-- ALERT NOTIFIKASI --}}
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
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- BAR PENCARIAN & FILTER --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('payment-terms.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Kode, Nama Termin, atau Keterangan</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchPt" class="form-control border-start-0 bg-light"
                               placeholder="Contoh: NET-30, COD, Cash On Delivery..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Status Termin</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="1" {{ request('status') === '1' ? 'selected' : '' }}>Aktif</option>
                        <option value="0" {{ request('status') === '0' ? 'selected' : '' }}>Non-Aktif</option>
                    </select>
                </div>

                <div class="gap-2 col-md-3 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'status']))
                        <a href="{{ route('payment-terms.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL MASTER TERMIN PEMBAYARAN --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Termin Pembayaran</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="ptCountBadge">
                Menampilkan {{ $paymentTerms->count() }} dari {{ $paymentTerms->total() }} Termin
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="ptTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="14%">Kode</th>
                        <th class="py-3" width="22%">Nama Termin</th>
                        <th class="py-3 text-center" width="14%">Jatuh Tempo</th>
                        <th class="py-3" width="23%">Keterangan</th>
                        <th class="py-3 text-center" width="12%">Status</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($paymentTerms as $pt)
                    @php
                        $isUsed = ($pt->purchase_orders_count ?? 0) > 0;
                    @endphp
                    <tr class="pt-row">
                        <td class="py-3 ps-4">
                            <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold font-monospace">
                                {{ $pt->code }}
                            </span>
                        </td>
                        <td class="py-3">
                            <div class="fw-bold text-dark">{{ $pt->name }}</div>
                            @if($isUsed)
                                <div class="mt-1 text-info-emphasis" style="font-size: 0.72rem;">
                                    <i class="bi bi-lock-fill me-1"></i> Dipakai di {{ $pt->purchase_orders_count }} PO
                                </div>
                            @endif
                        </td>
                        <td class="py-3 text-center">
                            @if($pt->days === 0)
                                <span class="px-3 py-1 border badge bg-warning-subtle text-warning-emphasis border-warning-subtle rounded-pill fw-bold">
                                    0 Hari (Tunai / COD)
                                </span>
                            @else
                                <span class="px-3 py-1 border badge bg-info-subtle text-info-emphasis border-info-subtle rounded-pill fw-bold">
                                    +{{ $pt->days }} Hari
                                </span>
                            @endif
                        </td>
                        <td class="py-3 text-muted small">
                            {{ $pt->description ?: '-' }}
                        </td>
                        <td class="py-3 text-center">
                            @if($pt->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditPt{{ $pt->id }}">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </button>

                            @if($isUsed)
                                <button type="button"
                                    class="px-3 border btn btn-sm btn-light text-muted rounded-pill fw-bold"
                                    disabled
                                    title="Tidak dapat dihapus karena sudah digunakan pada {{ $pt->purchase_orders_count }} PO">
                                    <i class="bi bi-lock-fill"></i>
                                </button>
                            @else
                                <button type="button"
                                    class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-pt"
                                    data-url="{{ route('payment-terms.destroy', $pt->id) }}"
                                    data-ptname="{{ $pt->code }} - {{ $pt->name }}"
                                    title="Hapus Termin Pembayaran">
                                    <i class="bi bi-trash-fill"></i>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-calendar-x fs-1 d-block"></i>
                            @if(request()->hasAny(['search', 'status']))
                                <h6 class="fw-bold text-dark">Data Termin Tidak Ditemukan</h6>
                                <small>Tidak ada termin pembayaran yang cocok dengan filter pencarian Anda.</small>
                            @else
                                Belum ada Master Termin Pembayaran. Klik tombol <strong>Tambah Termin Baru</strong> untuk memulai.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($paymentTerms->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">
                {{ $paymentTerms->links() }}
            </div>
        @endif
    </div>
</div>

{{-- MODAL EDIT TERMIN PEMBAYARAN --}}
@foreach($paymentTerms as $pt)
<div class="modal fade" id="modalEditPt{{ $pt->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('payment-terms.update', $pt->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Termin Pembayaran</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3 row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Kode Termin <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="255" value="{{ $pt->code }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Jumlah Hari (Days) <span class="text-danger">*</span></label>
                            <input type="number" name="days" class="shadow-sm form-control fw-bold" min="0" max="3650" value="{{ $pt->days }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Termin <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control fw-semibold" value="{{ $pt->name }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Keterangan (Opsional)</label>
                        <textarea name="description" class="shadow-sm form-control" rows="2" placeholder="Catatan ketentuan pembayaran...">{{ $pt->description }}</textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Status</label>
                        <select name="is_active" class="shadow-sm form-select">
                            <option value="1" {{ $pt->is_active ? 'selected' : '' }}>🟢 Aktif</option>
                            <option value="0" {{ !$pt->is_active ? 'selected' : '' }}>🔴 Non-Aktif</option>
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

{{-- MODAL TAMBAH TERMIN BARU --}}
<div class="modal fade" id="modalAddPaymentTerm" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('payment-terms.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Termin Pembayaran</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3 row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Kode (Kosongkan = Auto)</label>
                            <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="255" placeholder="Contoh: NET-30, COD">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Jumlah Hari (Days) <span class="text-danger">*</span></label>
                            <input type="number" name="days" class="shadow-sm form-control fw-bold" min="0" max="3650" value="0" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Termin <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Contoh: Cash On Delivery, Net 30 Days" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Keterangan (Opsional)</label>
                        <textarea name="description" class="shadow-sm form-control" rows="2" placeholder="Contoh: Pembayaran dilakukan maksimal 30 hari setelah invoice diterima"></textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Status</label>
                        <select name="is_active" class="shadow-sm form-select">
                            <option value="1" selected>🟢 Aktif</option>
                            <option value="0">🔴 Non-Aktif</option>
                        </select>
                    </div>
                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Termin</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS --}}
<div class="modal fade" id="deletePtModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-trash3-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Termin Pembayaran?</h6>
                <p class="mb-2 text-muted small">Termin pembayaran berikut akan dihapus permanen:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deletePtName">
                    -
                </div>

                <form id="formDeletePt" method="POST" class="gap-2 d-flex justify-content-center">
                    @csrf
                    @method('DELETE')
                    <button type="button" class="px-3 border btn btn-light rounded-pill fw-semibold w-50" data-bs-dismiss="modal">
                        Batal
                    </button>
                    <button type="submit" class="px-3 btn btn-danger rounded-pill fw-semibold w-50">
                        Ya, Hapus
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Live Search Instan
    document.getElementById('liveSearchPt')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#ptTable tbody .pt-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('ptCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Termin`;
    });

    // Modal Konfirmasi Hapus
    document.querySelectorAll('.btn-delete-pt').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeletePt').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deletePtName').textContent = this.getAttribute('data-ptname');
            new bootstrap.Modal(document.getElementById('deletePtModal')).show();
        });
    });
</script>
@endsection
