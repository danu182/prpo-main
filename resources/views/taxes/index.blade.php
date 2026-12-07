@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-percent me-2 text-primary"></i> Master Tarif Pajak (PPN / PPh)
            </h4>
            <div class="mt-1 text-muted small">Kelola jenis pajak, persentase tarif, dan tanggal mulai berlaku untuk transaksi pembelian.</div>
        </div>

        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddTax">
            <i class="bi bi-plus-circle me-1"></i> Tambah Tarif Pajak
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
            <form action="{{ route('taxes.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Nama Pajak atau Keterangan</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchTax" class="form-control border-start-0 bg-light"
                               placeholder="Contoh: PPN 11%, PPh 23, Bebas Pajak..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Status Pajak</label>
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
                        <a href="{{ route('taxes.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL MASTER PAJAK --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Tarif Pajak Terdaftar</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="taxCountBadge">
                Menampilkan {{ $taxes->count() }} dari {{ $taxes->total() }} Pajak
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="taxTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="24%">Nama Pajak</th>
                        <th class="py-3 text-center" width="14%">Tarif (%)</th>
                        <th class="py-3 text-center" width="16%">Berlaku Efektif</th>
                        <th class="py-3" width="21%">Keterangan</th>
                        <th class="py-3 text-center" width="10%">Status</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($taxes as $tax)
                    @php
                        $usageCount = $hasTaxIdOnPoItems ? ($tax->purchase_order_items_count ?? 0) : 0;
                        $isUsed = $usageCount > 0;
                    @endphp
                    <tr class="tax-row">
                        <td class="py-3 ps-4">
                            <div class="fw-bold text-dark">{{ $tax->name }}</div>
                            @if($isUsed)
                                <div class="mt-1 text-info-emphasis" style="font-size: 0.72rem;">
                                    <i class="bi bi-lock-fill me-1"></i> Dipakai pada {{ $usageCount }} item PO
                                </div>
                            @endif
                        </td>
                        <td class="py-3 text-center">
                            <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold font-monospace fs-6">
                                {{ rtrim(rtrim(number_format((float) $tax->percent, 2, '.', ''), '0'), '.') }}%
                            </span>
                        </td>
                        <td class="py-3 text-center fw-semibold text-secondary">
                            {{ \Carbon\Carbon::parse($tax->effective_date)->format('d M Y') }}
                        </td>
                        <td class="py-3 text-muted small">
                            {{ $tax->description ?: '-' }}
                        </td>
                        <td class="py-3 text-center">
                            @if($tax->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditTax{{ $tax->id }}">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </button>

                            @if($isUsed)
                                <button type="button"
                                    class="px-3 border btn btn-sm btn-light text-muted rounded-pill fw-bold"
                                    disabled
                                    title="Tidak dapat dihapus karena sudah digunakan pada {{ $usageCount }} item PO">
                                    <i class="bi bi-lock-fill"></i>
                                </button>
                            @else
                                <button type="button"
                                    class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-tax"
                                    data-url="{{ route('taxes.destroy', $tax->id) }}"
                                    data-taxname="{{ $tax->name }} ({{ (float) $tax->percent }}%)"
                                    title="Hapus Tarif Pajak">
                                    <i class="bi bi-trash-fill"></i>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-percent fs-1 d-block"></i>
                            @if(request()->hasAny(['search', 'status']))
                                <h6 class="fw-bold text-dark">Tarif Pajak Tidak Ditemukan</h6>
                                <small>Tidak ada tarif pajak yang cocok dengan filter pencarian Anda.</small>
                            @else
                                Belum ada Master Tarif Pajak. Klik tombol <strong>Tambah Tarif Pajak</strong> untuk memulai.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($taxes->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">
                {{ $taxes->links() }}
            </div>
        @endif
    </div>
</div>

{{-- MODAL EDIT PAJAK --}}
@foreach($taxes as $tax)
<div class="modal fade" id="modalEditTax{{ $tax->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('taxes.update', $tax->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Tarif Pajak</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Pajak <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control fw-semibold" value="{{ $tax->name }}" required>
                    </div>
                    <div class="mb-3 row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Tarif Persen (%) <span class="text-danger">*</span></label>
                            <div class="shadow-sm input-group">
                                <input type="number" step="0.01" min="0" max="100" name="percent" class="form-control fw-bold" value="{{ $tax->percent }}" required>
                                <span class="bg-white input-group-text fw-bold">%</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Tanggal Berlaku <span class="text-danger">*</span></label>
                            <input type="date" name="effective_date" class="shadow-sm form-control" value="{{ \Carbon\Carbon::parse($tax->effective_date)->format('Y-m-d') }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Keterangan (Opsional)</label>
                        <textarea name="description" class="shadow-sm form-control" rows="2">{{ $tax->description }}</textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Status</label>
                        <select name="is_active" class="shadow-sm form-select">
                            <option value="1" {{ $tax->is_active ? 'selected' : '' }}>🟢 Aktif</option>
                            <option value="0" {{ !$tax->is_active ? 'selected' : '' }}>🔴 Non-Aktif</option>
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

{{-- MODAL TAMBAH PAJAK --}}
<div class="modal fade" id="modalAddTax" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('taxes.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Tarif Pajak Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Pajak <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Contoh: PPN 11%, PPN 12%, PPh 23 (2%)" required>
                    </div>
                    <div class="mb-3 row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Tarif Persen (%) <span class="text-danger">*</span></label>
                            <div class="shadow-sm input-group">
                                <input type="number" step="0.01" min="0" max="100" name="percent" class="form-control fw-bold" placeholder="11.00" required>
                                <span class="bg-white input-group-text fw-bold">%</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Tanggal Berlaku <span class="text-danger">*</span></label>
                            <input type="date" name="effective_date" class="shadow-sm form-control" value="{{ date('Y-m-d') }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Keterangan (Opsional)</label>
                        <textarea name="description" class="shadow-sm form-control" rows="2" placeholder="Catatan regulasi atau ketentuan penggunaan pajak..."></textarea>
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
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Pajak</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS --}}
<div class="modal fade" id="deleteTaxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-trash3-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Tarif Pajak?</h6>
                <p class="mb-2 text-muted small">Tarif pajak berikut akan dihapus permanen:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteTaxName">
                    -
                </div>

                <form id="formDeleteTax" method="POST" class="gap-2 d-flex justify-content-center">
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
    document.getElementById('liveSearchTax')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#taxTable tbody .tax-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('taxCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Pajak`;
    });

    document.querySelectorAll('.btn-delete-tax').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteTax').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteTaxName').textContent = this.getAttribute('data-taxname');
            new bootstrap.Modal(document.getElementById('deleteTaxModal')).show();
        });
    });
</script>
@endsection
