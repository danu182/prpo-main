@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-arrow-return-left me-2 text-danger"></i>Riwayat Return to Vendor (RTV)
            </h4>
            <div class="mt-1 text-muted small">Daftar barang yang dikembalikan ke pihak Supplier/Vendor.</div>
        </div>

        <div>
            {{-- TOMBOL BUAT RETUR BARU (Diarahkan ke daftar GR) --}}
            <a href="{{ route('gr.index') }}" class="px-4 shadow-sm btn btn-danger rounded-pill fw-bold text-nowrap">
                <i class="bi bi-plus-lg me-1"></i> Buat Retur Baru
            </a>
        </div>
    </div>

    {{-- ALERT NOTIFIKASI --}}
    @if(session('success'))
        <div class="border-0 border-4 shadow-sm alert alert-success rounded-4 fw-bold border-start border-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="border-0 border-4 shadow-sm alert alert-danger rounded-4 fw-bold border-start border-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- BAR PENCARIAN & FILTER MULTI-KRITERIA --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('rtv.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari No. RTV / No. GR / No. PO / SJ Keluar</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0 bg-light"
                               placeholder="No RTV, GR, PO, atau No SJ Keluar..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Supplier / Vendor</label>
                    <select name="vendor_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Vendor</option>
                        @foreach($vendors as $vendor)
                            <option value="{{ $vendor->id }}" {{ request('vendor_id') == $vendor->id ? 'selected' : '' }}>
                                {{ $vendor->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Periode Tanggal Retur</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="date_from" class="form-control bg-light" value="{{ request('date_from') }}" title="Dari Tanggal">
                        <input type="date" name="date_to" class="form-control bg-light" value="{{ request('date_to') }}" title="Sampai Tanggal">
                    </div>
                </div>

                <div class="gap-2 col-lg-2 col-md-6 d-flex">
                    <button type="submit" class="btn btn-danger fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'vendor_id', 'date_from', 'date_to']))
                        <a href="{{ route('rtv.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL RTV --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-danger rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Dokumen Return to Vendor (RTV)</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill">
                Menampilkan {{ $rtvs->count() }} dari {{ $rtvs->total() }} Dokumen
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover">
                <thead class="text-white small text-uppercase" style="background-color: #212529;">
                    <tr>
                        <th class="py-3 ps-4">No Dokumen (RTV)</th>
                        <th class="py-3">Tanggal Retur</th>
                        <th class="py-3">Referensi GR &amp; PO</th>
                        <th class="py-3">Vendor</th>
                        <th class="py-3">No. SJ Keluar</th>
                        <th class="py-3 text-center pe-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rtvs as $rtv)
                        <tr class="border-bottom">
                            <td class="py-3 ps-4">
                                <a href="{{ route('rtv.show', $rtv->rtv_number) }}" class="fw-bold text-danger text-decoration-none">
                                    {{ $rtv->rtv_number }}
                                </a>
                            </td>
                            <td class="text-muted">{{ \Carbon\Carbon::parse($rtv->return_date)->format('d M Y') }}</td>
                            <td>
                                <div class="small fw-bold text-success">{{ optional($rtv->goodsReceipt)->gr_number ?? '-' }}</div>
                                <div class="small text-primary" style="font-size: 0.7rem;">
                                    PO: {{ optional(optional($rtv->goodsReceipt)->po)->po_number ?? '-' }}
                                </div>
                            </td>
                            <td class="fw-bold text-dark">{{ optional($rtv->vendor)->name ?? '-' }}</td>
                            <td class="text-muted small">{{ $rtv->delivery_note_number ?? '-' }}</td>
                            <td class="py-3 text-center pe-4">
                                <a href="{{ route('rtv.show', $rtv->rtv_number) }}" class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold">
                                    <i class="bi bi-eye-fill me-1"></i> Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-5 text-center text-muted">
                                <i class="mb-2 opacity-50 bi bi-inboxes fs-1 d-block text-secondary"></i>
                                @if(request()->hasAny(['search', 'vendor_id', 'date_from', 'date_to']))
                                    <h6 class="fw-bold text-dark">Data Tidak Ditemukan</h6>
                                    <p class="mb-0 small">Tidak ada dokumen RTV yang sesuai dengan filter Anda.</p>
                                @else
                                    Belum ada dokumen retur yang diterbitkan.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($rtvs->hasPages())
        <div class="p-3 bg-white card-footer border-top rounded-bottom-4">
            {{ $rtvs->links() }}
        </div>
        @endif
    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        @if(session('print_url'))
            Swal.fire({
                title: 'RTV Berhasil Dibuat! 🎉',
                text: "Apakah Anda ingin mencetak dokumen fisik Return To Vendor (RTV) ini untuk dibawa supir?",
                icon: 'success',
                showCancelButton: true,
                confirmButtonColor: '#0d6efd',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="bi bi-printer"></i> Ya, Cetak Sekarang',
                cancelButtonText: 'Tutup'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.open('{{ session('print_url') }}', '_blank');
                }
            });
        @endif
    });
</script>
@endpush
