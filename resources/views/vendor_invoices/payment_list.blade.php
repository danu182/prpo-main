@extends('layouts.app')

@section('content')
<div class="container-fluid pb-5 text-dark">

    {{-- HEADER HALAMAN --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-wallet2 me-2 text-success"></i>Daftar Riwayat Pembayaran</h4>
            <div class="text-muted small">Semua log transaksi kas keluar untuk pembayaran tagihan vendor.</div>
        </div>
        <div>
            <a href="{{ route('vendor-invoices.index') }}" class="shadow-sm btn btn-outline-secondary rounded-pill fw-bold">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Tagihan
            </a>
        </div>
    </div>

    {{-- CARD FILTER & PENCARIAN --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ url()->current() }}" method="GET" class="row g-3 align-items-end">
                {{-- Baris 1: Pencarian, Perusahaan, Vendor --}}
                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Transaksi</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text"
                               name="search"
                               class="shadow-sm form-control border-start-0 bg-light"
                               placeholder="No. Bayar, No. Tagihan, atau Bank..."
                               value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Perusahaan (PT)</label>
                    <select name="company_id" class="shadow-sm form-select bg-light" onchange="this.form.submit()">
                        <option value="">-- Semua Perusahaan --</option>
                        @foreach($companies ?? [] as $comp)
                            <option value="{{ $comp->id }}" {{ (string) request('company_id') === (string) $comp->id ? 'selected' : '' }}>
                                {{ $comp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Vendor</label>
                    <select name="vendor_id" class="shadow-sm form-select bg-light" onchange="this.form.submit()">
                        <option value="">-- Semua Vendor --</option>
                        @foreach($vendors ?? [] as $vend)
                            <option value="{{ $vend->id }}" {{ (string) request('vendor_id') === (string) $vend->id ? 'selected' : '' }}>
                                {{ $vend->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Baris 2: Metode Bayar, Rentang Tanggal, Tombol --}}
                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Metode Bayar</label>
                    <select name="payment_method" class="shadow-sm form-select bg-light" onchange="this.form.submit()">
                        <option value="">-- Semua Metode --</option>
                        @foreach($paymentMethods ?? [] as $method)
                            <option value="{{ $method }}" {{ request('payment_method') == $method ? 'selected' : '' }}>
                                {{ strtoupper($method) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Dari Tanggal</label>
                    <input type="date" name="start_date" class="shadow-sm form-control bg-light" value="{{ request('start_date') }}">
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Sampai Tanggal</label>
                    <input type="date" name="end_date" class="shadow-sm form-control bg-light" value="{{ request('end_date') }}">
                </div>

                <div class="gap-2 col-md-3 d-flex">
                    <button type="submit" class="shadow-sm btn btn-success fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Terapkan Filter
                    </button>
                    @if(request()->hasAny(['search', 'company_id', 'vendor_id', 'payment_method', 'start_date', 'end_date']))
                        <a href="{{ url()->current() }}" class="border shadow-sm btn btn-light rounded-pill" title="Reset Semua Filter">
                            <i class="bi bi-arrow-counterclockwise text-danger"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL DAFTAR PEMBAYARAN --}}
    <div class="mb-4 border-0 border-4 shadow-sm card rounded-4 border-top border-success">
        <div class="flex-wrap gap-2 py-3 bg-white border-bottom card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark">
                <i class="bi bi-list-columns me-2 text-primary"></i>Semua Pembayaran
                @if(method_exists($payments, 'total'))
                    <span class="badge bg-secondary-subtle text-secondary rounded-pill ms-1">{{ number_format($payments->total(), 0, ',', '.') }} data</span>
                @endif
            </h6>
            @if(isset($totalAmount))
                <div class="small fw-bold text-muted">
                    Total Kas Keluar (Sesuai Filter):
                    <span class="text-success fs-6 ms-1">IDR {{ number_format($totalAmount, 0, ',', '.') }}</span>
                </div>
            @endif
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="14%">Tanggal Bayar</th>
                        <th class="py-3" width="18%">No. Pembayaran</th>
                        <th class="py-3" width="33%">Tagihan, Perusahaan &amp; Vendor</th>
                        <th class="py-3" width="15%">Metode Bank</th>
                        <th class="py-3 text-end pe-4" width="20%">Nominal (IDR)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $pay)
                    @php
                        $inv = $pay->vendorInvoice ?? $pay->invoice ?? null;
                    @endphp
                    <tr>
                        {{-- 1. Tanggal --}}
                        <td class="py-3 ps-4 text-muted small fw-bold">
                            {{ \Carbon\Carbon::parse($pay->payment_date)->format('d M Y') }}
                        </td>

                        {{-- 2. Nomor Bayar --}}
                        <td class="py-3">
                            <span class="fw-bolder text-dark">{{ $pay->payment_number }}</span>
                        </td>

                        {{-- 3. Referensi Dokumen Asal --}}
                        <td class="py-3">
                            @if($inv)
                                <a href="{{ route('vendor-invoices.show', $inv->invoice_number) }}" class="text-decoration-none fw-bold text-primary" target="_blank" title="Buka Detail Tagihan">
                                    <i class="bi bi-file-earmark-invoice me-1"></i> {{ $inv->invoice_number }}
                                </a>
                                <div class="mt-1 text-muted small">
                                    <i class="bi bi-shop me-1"></i> {{ optional($inv->vendor)->name ?? 'Vendor tidak diketahui' }}
                                </div>
                                @if(optional($inv->company)->name)
                                    <div class="mt-1">
                                        <span class="border badge bg-light text-secondary" style="font-size: 0.65rem;">
                                            <i class="bi bi-building me-1"></i>{{ $inv->company->name }}
                                        </span>
                                    </div>
                                @endif
                            @else
                                <span class="text-muted fst-italic">Referensi terputus</span>
                            @endif
                        </td>

                        {{-- 4. Metode --}}
                        <td class="py-3 text-uppercase small fw-semibold text-secondary">
                            {{ $pay->payment_method }}
                            @if($pay->bank_name)
                                <div class="text-muted" style="font-size: 0.65rem;">{{ $pay->bank_name }}</div>
                            @endif
                        </td>

                        {{-- 5. Nominal --}}
                        <td class="py-3 text-end pe-4">
                            <span class="fw-bolder text-success fs-6">
                                {{ number_format($pay->amount, 0, ',', '.') }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="py-5 text-center text-muted fst-italic">
                            <i class="mb-2 opacity-50 bi bi-cash-stack fs-2 d-block"></i>
                            @if(request()->hasAny(['search', 'company_id', 'vendor_id', 'payment_method', 'start_date', 'end_date']))
                                Tidak ada riwayat pembayaran yang cocok dengan filter Anda.
                            @else
                                Belum ada riwayat pembayaran yang dicatat.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($payments, 'hasPages') && $payments->hasPages())
            <div class="p-3 bg-white border-top card-footer rounded-bottom-4 d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    Menampilkan <strong>{{ $payments->firstItem() }}</strong> - <strong>{{ $payments->lastItem() }}</strong> dari <strong>{{ $payments->total() }}</strong> pembayaran
                </div>
                <div>
                    {{ $payments->links() }}
                </div>
            </div>
        @endif
    </div>

</div>
@endsection