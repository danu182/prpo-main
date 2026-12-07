@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-bank2 me-2 text-primary"></i> Master Data Bank
            </h4>
            <div class="mt-1 text-muted small">Kelola daftar bank untuk kebutuhan transaksi pembayaran &amp; rekening vendor.</div>
        </div>

        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddBank">
            <i class="bi bi-plus-circle me-1"></i> Tambah Bank Baru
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
            <form action="{{ route('banks.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Kode atau Nama Bank</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchBank" class="form-control border-start-0 bg-light"
                               placeholder="Contoh: BCA, Mandiri, BNI..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Status Bank</label>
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
                        <a href="{{ route('banks.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL MASTER BANK --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Bank Terdaftar</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="bankCountBadge">
                Menampilkan {{ $banks->count() }} dari {{ $banks->total() }} Bank
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="bankTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="15%">Kode Bank</th>
                        <th class="py-3" width="35%">Nama Lengkap Bank</th>
                        <th class="py-3 text-center" width="20%">Penggunaan Transaksi</th>
                        <th class="py-3 text-center" width="15%">Status</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($banks as $bank)
                    @php
                        $totalPayments = ($bank->vendor_payments_count ?? 0) + ($bank->bill_payments_count ?? 0);
                        $isUsed = $totalPayments > 0;
                    @endphp
                    <tr class="bank-row">
                        <td class="py-3 ps-4">
                            <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold font-monospace fs-6">
                                {{ $bank->code }}
                            </span>
                        </td>
                        <td class="py-3 fw-bold text-dark">{{ $bank->name }}</td>
                        <td class="py-3 text-center">
                            @if($isUsed)
                                <span class="px-3 py-1 border badge bg-info-subtle text-info-emphasis border-info-subtle rounded-pill"
                                      title="Vendor Payment: {{ $bank->vendor_payments_count }} | OPEX Payment: {{ $bank->bill_payments_count }}">
                                    <i class="bi bi-lock-fill me-1"></i> {{ $totalPayments }} Pembayaran
                                </span>
                            @else
                                <span class="text-muted small fst-italic">Belum digunakan</span>
                            @endif
                        </td>
                        <td class="py-3 text-center">
                            @if($bank->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-secondary-subtle text-secondary border-secondary-subtle rounded-pill">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditBank{{ $bank->id }}">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </button>

                            @if($isUsed)
                                <button type="button"
                                    class="px-3 border btn btn-sm btn-light text-muted rounded-pill fw-bold"
                                    disabled
                                    title="Tidak dapat dihapus karena sudah digunakan pada {{ $totalPayments }} pembayaran">
                                    <i class="bi bi-lock-fill"></i>
                                </button>
                            @else
                                <button type="button"
                                    class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-bank"
                                    data-url="{{ route('banks.destroy', $bank->id) }}"
                                    data-bankname="{{ $bank->code }} - {{ $bank->name }}"
                                    title="Hapus Bank">
                                    <i class="bi bi-trash-fill"></i>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-bank fs-1 d-block"></i>
                            @if(request()->hasAny(['search', 'status']))
                                <h6 class="fw-bold text-dark">Data Bank Tidak Ditemukan</h6>
                                <small>Tidak ada bank yang cocok dengan filter pencarian Anda.</small>
                            @else
                                Belum ada Master Data Bank. Klik tombol <strong>Tambah Bank Baru</strong> untuk memulai.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($banks->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">
                {{ $banks->links() }}
            </div>
        @endif
    </div>
</div>

{{-- MODAL EDIT BANK (Diletakkan di luar <table> agar struktur HTML valid) --}}
@foreach($banks as $bank)
<div class="modal fade" id="modalEditBank{{ $bank->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('banks.update', $bank->id) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Data Bank</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Kode Bank <span class="text-danger">*</span></label>
                        <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="20" value="{{ $bank->code }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Lengkap Bank <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control fw-semibold" value="{{ $bank->name }}" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Status</label>
                        <select name="is_active" class="shadow-sm form-select">
                            <option value="1" {{ $bank->is_active ? 'selected' : '' }}>🟢 Aktif</option>
                            <option value="0" {{ !$bank->is_active ? 'selected' : '' }}>🔴 Non-Aktif</option>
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

{{-- MODAL TAMBAH BANK BARU --}}
<div class="modal fade" id="modalAddBank" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('banks.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Master Bank Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Kode Bank <span class="text-danger">*</span></label>
                        <input type="text" name="code" class="shadow-sm form-control text-uppercase fw-bold" maxlength="20" placeholder="Contoh: BCA, BNI, MANDIRI" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Lengkap Bank <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Contoh: PT Bank Central Asia Tbk" required>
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
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Bank</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS MODERN --}}
<div class="modal fade" id="deleteBankModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-trash3-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Data Bank?</h6>
                <p class="mb-2 text-muted small">Master bank berikut akan dihapus permanen dari sistem:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteBankName">
                    -
                </div>

                <form id="formDeleteBank" method="POST" class="gap-2 d-flex justify-content-center">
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
    document.getElementById('liveSearchBank')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#bankTable tbody .bank-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('bankCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Bank`;
    });

    // Modal Konfirmasi Hapus Bank
    document.querySelectorAll('.btn-delete-bank').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteBank').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteBankName').textContent = this.getAttribute('data-bankname');
            new bootstrap.Modal(document.getElementById('deleteBankModal')).show();
        });
    });
</script>
@endsection
