@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-boxes me-2 text-primary"></i> Master Tipe Item (Item Types)
            </h4>
            <div class="mt-1 text-muted small">Kelola klasifikasi tipe item (Barang Stok/Inventory, Jasa/Service, Non-Stok, Aset Tetap).</div>
        </div>
        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddItemType">
            <i class="bi bi-plus-circle me-1"></i> Tambah Tipe Item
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
            <form action="{{ route('item-types.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Kode atau Nama Tipe Item</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchIt" class="form-control border-start-0 bg-light" placeholder="Contoh: STOCK, SERVICE, ASSET..." value="{{ request('search') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Status</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="1" {{ request('status') === '1' ? 'selected' : '' }}>Aktif</option>
                        <option value="0" {{ request('status') === '0' ? 'selected' : '' }}>Non-Aktif</option>
                    </select>
                </div>
                <div class="gap-2 col-md-3 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100"><i class="bi bi-funnel-fill me-1"></i> Filter</button>
                    @if(request()->hasAny(['search', 'status']))
                        <a href="{{ route('item-types.index') }}" class="border btn btn-light rounded-pill fw-bold"><i class="bi bi-arrow-counterclockwise"></i></a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Tipe Item Terdaftar</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="itCountBadge">Menampilkan {{ $itemTypes->count() }} dari {{ $itemTypes->total() }} Tipe</span>
        </div>
        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="itTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="18%">Kode</th>
                        <th class="py-3" width="37%">Nama Tipe Item</th>
                        <th class="py-3 text-center" width="18%">Penggunaan</th>
                        <th class="py-3 text-center" width="12%">Status</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($itemTypes as $it)
                    @php
                        $usedCount = $usageMap[$it->id] ?? 0;
                        $isUsed = $usedCount > 0;
                    @endphp
                    <tr class="it-row">
                        <td class="py-3 ps-4">
                            <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold font-monospace">{{ $it->code }}</span>
                        </td>
                        <td class="py-3 fw-bold text-dark">{{ $it->name }}</td>
                        <td class="py-3 text-center">
                            @if($isUsed)
                                <span class="px-3 py-1 border badge bg-info-subtle text-info-emphasis border-info-subtle rounded-pill"><i class="bi bi-lock-fill me-1"></i> {{ $usedCount }} Item</span>
                            @else
                                <span class="text-muted small fst-italic">Belum digunakan</span>
                            @endif
                        </td>
                        <td class="py-3 text-center">
                            @if($it->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditIt{{ $it->id }}"><i class="bi bi-pencil-fill me-1"></i> Edit</button>
                            @if($isUsed)
                                <button type="button" class="px-3 border btn btn-sm btn-light text-muted rounded-pill fw-bold" disabled title="Sudah dipakai pada {{ $usedCount }} item"><i class="bi bi-lock-fill"></i></button>
                            @else
                                <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-it" data-url="{{ route('item-types.destroy', $it->id) }}" data-name="{{ $it->code }} - {{ $it->name }}"><i class="bi bi-trash-fill"></i></button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-5 text-center text-muted">Belum ada data Tipe Item.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($itemTypes->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">{{ $itemTypes->links() }}</div>
        @endif
    </div>
</div>

@foreach($itemTypes as $it)
<div class="modal fade" id="modalEditIt{{ $it->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('item-types.update', $it->id) }}" method="POST">
                @csrf @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Tipe Item</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Kode Tipe <span class="text-danger">*</span></label>
                        <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="50" value="{{ $it->code }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Tipe Item <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control fw-semibold" value="{{ $it->name }}" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Status</label>
                        <select name="is_active" class="shadow-sm form-select">
                            <option value="1" {{ $it->is_active ? 'selected' : '' }}>🟢 Aktif</option>
                            <option value="0" {{ !$it->is_active ? 'selected' : '' }}>🔴 Non-Aktif</option>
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

<div class="modal fade" id="modalAddItemType" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('item-types.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Tipe Item Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Kode (Kosongkan = Auto TYP-001)</label>
                        <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="50" placeholder="Contoh: STOCK, SERVICE, NON_STOCK">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Tipe Item <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Contoh: Barang Persediaan (Stok), Jasa / Service" required>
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
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Tipe Item</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteItModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;"><i class="bi bi-trash3-fill fs-4"></i></div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Tipe Item?</h6>
                <p class="mb-2 text-muted small">Data berikut akan dihapus permanen:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteItName">-</div>
                <form id="formDeleteIt" method="POST" class="gap-2 d-flex justify-content-center">
                    @csrf @method('DELETE')
                    <button type="button" class="px-3 border btn btn-light rounded-pill fw-semibold w-50" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-3 btn btn-danger rounded-pill fw-semibold w-50">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.getElementById('liveSearchIt')?.addEventListener('input', function () {
        const kw = this.value.toLowerCase().trim();
        let count = 0;
        document.querySelectorAll('#itTable tbody .it-row').forEach(r => {
            const m = r.textContent.toLowerCase().includes(kw);
            r.style.display = m ? '' : 'none';
            if (m) count++;
        });
        const b = document.getElementById('itCountBadge');
        if (b) b.textContent = `Menampilkan ${count} Tipe`;
    });
    document.querySelectorAll('.btn-delete-it').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('formDeleteIt').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteItName').textContent = this.getAttribute('data-name');
            new bootstrap.Modal(document.getElementById('deleteItModal')).show();
        });
    });
</script>
@endsection