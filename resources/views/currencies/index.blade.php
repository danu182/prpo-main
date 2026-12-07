@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-currency-exchange me-2 text-primary"></i> Master Mata Uang (Currency)
            </h4>
            <div class="mt-1 text-muted small">Kelola kode ISO, nama, dan simbol mata uang untuk transaksi pembelian &amp; pembayaran.</div>
        </div>

        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddCurrency">
            <i class="bi bi-plus-circle me-1"></i> Tambah Mata Uang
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
            <form action="{{ route('currencies.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Kode ISO, Nama, atau Simbol</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchCurrency" class="form-control border-start-0 bg-light"
                               placeholder="Contoh: IDR, USD, Rupiah, Rp, $..." value="{{ request('search') }}">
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
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'status']))
                        <a href="{{ route('currencies.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL MASTER MATA UANG --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Mata Uang Terdaftar</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="currencyCountBadge">
                Menampilkan {{ $currencies->count() }} dari {{ $currencies->total() }} Mata Uang
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="currencyTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="15%">Kode ISO</th>
                        <th class="py-3 text-center" width="15%">Simbol</th>
                        <th class="py-3" width="30%">Nama Mata Uang</th>
                        <th class="py-3 text-center" width="15%">Penggunaan</th>
                        <th class="py-3 text-center" width="10%">Status</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($currencies as $curr)
                    @php
                        $totalUsage = ($curr->purchase_orders_count ?? 0) + ($curr->bill_requests_count ?? 0);
                        $isUsed = $totalUsage > 0;
                    @endphp
                    <tr class="currency-row">
                        <td class="py-3 ps-4">
                            <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold font-monospace fs-6">
                                {{ $curr->code }}
                            </span>
                        </td>
                        <td class="py-3 text-center">
                            <span class="px-3 py-1 border badge bg-light text-dark fw-bold fs-6">{{ $curr->symbol }}</span>
                        </td>
                        <td class="py-3 fw-bold text-dark">{{ $curr->name }}</td>
                        <td class="py-3 text-center">
                            @if($isUsed)
                                <span class="px-3 py-1 border badge bg-info-subtle text-info-emphasis border-info-subtle rounded-pill"
                                      title="PO: {{ $curr->purchase_orders_count }} | OPEX: {{ $curr->bill_requests_count }}">
                                    <i class="bi bi-lock-fill me-1"></i> {{ $totalUsage }} Dokumen
                                </span>
                            @else
                                <span class="text-muted small fst-italic">Belum digunakan</span>
                            @endif
                        </td>
                        <td class="py-3 text-center">
                            @if($curr->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditCurrency{{ $curr->id }}">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </button>

                            @if($isUsed)
                                <button type="button"
                                    class="px-3 border btn btn-sm btn-light text-muted rounded-pill fw-bold"
                                    disabled
                                    title="Tidak dapat dihapus karena sudah digunakan pada {{ $totalUsage }} dokumen">
                                    <i class="bi bi-lock-fill"></i>
                                </button>
                            @else
                                <button type="button"
                                    class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-currency"
                                    data-url="{{ route('currencies.destroy', $curr->id) }}"
                                    data-currname="{{ $curr->code }} - {{ $curr->name }}"
                                    title="Hapus Mata Uang">
                                    <i class="bi bi-trash-fill"></i>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-currency-dollar fs-1 d-block"></i>
                            @if(request()->hasAny(['search', 'status']))
                                <h6 class="fw-bold text-dark">Mata Uang Tidak Ditemukan</h6>
                                <small>Tidak ada mata uang yang cocok dengan filter pencarian Anda.</small>
                            @else
                                Belum ada Master Mata Uang. Klik tombol <strong>Tambah Mata Uang</strong> untuk memulai.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($currencies->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">
                {{ $currencies->links() }}
            </div>
        @endif
    </div>
</div>

{{-- MODAL EDIT MATA UANG --}}
@foreach($currencies as $curr)
<div class="modal fade" id="modalEditCurrency{{ $curr->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('currencies.update', $curr->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Mata Uang</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3 row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Kode ISO (3 Huruf) <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="3" minlength="3" value="{{ $curr->code }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Simbol <span class="text-danger">*</span></label>
                            <input type="text" name="symbol" class="shadow-sm form-control fw-bold" maxlength="10" value="{{ $curr->symbol }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Mata Uang <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control fw-semibold" value="{{ $curr->name }}" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Status</label>
                        <select name="is_active" class="shadow-sm form-select">
                            <option value="1" {{ $curr->is_active ? 'selected' : '' }}>🟢 Aktif</option>
                            <option value="0" {{ !$curr->is_active ? 'selected' : '' }}>🔴 Non-Aktif</option>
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

{{-- MODAL TAMBAH MATA UANG --}}
<div class="modal fade" id="modalAddCurrency" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('currencies.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Mata Uang Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3 row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Kode ISO (3 Huruf) <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="3" minlength="3" placeholder="Contoh: IDR, USD, SGD" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Simbol <span class="text-danger">*</span></label>
                            <input type="text" name="symbol" class="shadow-sm form-control fw-bold" maxlength="10" placeholder="Contoh: Rp, $, S$" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Mata Uang <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Contoh: Indonesian Rupiah, US Dollar" required>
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
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Mata Uang</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS --}}
<div class="modal fade" id="deleteCurrencyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-trash3-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Mata Uang?</h6>
                <p class="mb-2 text-muted small">Mata uang berikut akan dihapus permanen:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteCurrencyName">
                    -
                </div>

                <form id="formDeleteCurrency" method="POST" class="gap-2 d-flex justify-content-center">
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
    document.getElementById('liveSearchCurrency')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#currencyTable tbody .currency-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('currencyCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Mata Uang`;
    });

    document.querySelectorAll('.btn-delete-currency').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteCurrency').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteCurrencyName').textContent = this.getAttribute('data-currname');
            new bootstrap.Modal(document.getElementById('deleteCurrencyModal')).show();
        });
    });
</script>
@endsection
