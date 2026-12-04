@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid">

    {{-- HEADER --}}
    <div class="flex-wrap gap-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark">
                <i class="bi bi-file-earmark-medical-fill me-2 text-primary"></i>Master Jenis Dokumen
            </h4>
            <p class="mb-0 text-muted">Daftar modul yang mendukung sistem Matriks Persetujuan.</p>
        </div>
        <a href="{{ route('document-types.create') }}" class="px-4 shadow-sm btn btn-primary rounded-pill fw-bold text-nowrap">
            <i class="bi bi-plus-circle me-1"></i> Tambah Dokumen Baru
        </a>
    </div>

    {{-- ALERT NOTIFIKASI --}}
    @if(session('success'))
        <div class="border-0 shadow-sm alert alert-success rounded-4 fw-bold">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close float-end" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="border-0 shadow-sm alert alert-danger rounded-4 fw-bold">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close float-end" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- BAR PENCARIAN & FILTER --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('document-types.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Jenis Dokumen atau Namespace Model</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchDocType" class="form-control border-start-0 bg-light"
                               placeholder="Nama dokumen (mis: Purchase Request) atau nama model..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Status Modul</label>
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
                        <a href="{{ route('document-types.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL MASTER JENIS DOKUMEN --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Jenis Dokumen Terdaftar</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="docTypeCountBadge">
                Menampilkan {{ $types->count() }} Dokumen
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="docTypeTable">
                <thead class="bg-light text-muted small text-uppercase border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="35%">Nama Dokumen</th>
                        <th class="py-3" width="35%">Namespace Model (Class)</th>
                        <th class="py-3" width="15%">Status</th>
                        <th class="py-3 text-center pe-4" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($types as $type)
                    @php
                        $isCore = in_array($type->model_class, ['App\Models\PurchaseRequest', 'App\Models\PurchaseOrder']);
                    @endphp
                    <tr class="doctype-row">
                        <td class="py-3 ps-4">
                            <span class="fw-bold text-dark">{{ $type->name }}</span>
                            @if($isCore)
                                <span class="border border-opacity-25 ms-1 badge bg-primary bg-opacity-10 text-primary border-primary" style="font-size: 0.7rem;">
                                    Inti Sistem
                                </span>
                            @endif
                        </td>
                        <td class="py-3"><code>{{ $type->model_class }}</code></td>
                        <td class="py-3">
                            @if($type->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 text-center pe-4 text-nowrap">
                            <a href="{{ route('document-types.edit', $type->id) }}" class="px-3 shadow-sm btn btn-sm btn-outline-warning text-dark rounded-pill fw-bold me-1" title="Edit Dokumen">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </a>
                            <button type="button"
                                class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-doctype"
                                data-url="{{ route('document-types.destroy', $type->id) }}"
                                data-docname="{{ $type->name }} ({{ $type->model_class }})"
                                {{ $isCore ? 'disabled' : '' }}
                                title="{{ $isCore ? 'Dokumen inti sistem tidak dapat dihapus' : 'Hapus Dokumen' }}">
                                <i class="bi bi-trash-fill"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-search fs-2 d-block"></i>
                            Tidak ada jenis dokumen yang cocok dengan pencarian Anda.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS MODERN --}}
<div class="modal fade" id="deleteDocTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-file-earmark-x-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Jenis Dokumen?</h6>
                <p class="mb-2 text-muted small">Modul dokumen berikut akan dihapus dari daftar persetujuan:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteDocTypeName">
                    -
                </div>

                <form id="formDeleteDocType" method="POST" class="gap-2 d-flex justify-content-center">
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
    document.getElementById('liveSearchDocType')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#docTypeTable tbody .doctype-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('docTypeCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Dokumen`;
    });

    // Modal Konfirmasi Hapus
    document.querySelectorAll('.btn-delete-doctype').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteDocType').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteDocTypeName').textContent = this.getAttribute('data-docname');
            new bootstrap.Modal(document.getElementById('deleteDocTypeModal')).show();
        });
    });
</script>
@endsection
