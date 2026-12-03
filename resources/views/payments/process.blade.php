@extends('layouts.app')

@section('content')

@php
    $statusSlug = strtolower(optional($bill->status)->slug ?? (string) $bill->status);
    $totalPaid  = (float) $bill->payments->sum('amount_paid');
    $remaining  = max(0, round((float) $bill->amount - $totalPaid, 2));
    $percent    = $bill->amount > 0 ? min(100, ($totalPaid / $bill->amount) * 100) : 0;

    $initialAmount    = old('amount_paid', $remaining);
    $formattedInitial = floor($initialAmount) == $initialAmount
        ? number_format($initialAmount, 0, ',', '.')
        : rtrim(rtrim(number_format($initialAmount, 2, ',', '.'), '0'), ',');
@endphp

{{-- HEADER & TOMBOL KEMBALI --}}
<div class="flex-wrap gap-3 mb-4 d-flex align-items-center justify-content-between">
    <div class="d-flex align-items-center">
        <a href="{{ route('payments.index') }}" class="border shadow-sm btn btn-light rounded-circle me-3">
            <i class="bi bi-arrow-left"></i>
        </a>
        <div>
            <h4 class="mb-0 fw-bold text-dark">Proses Pembayaran</h4>
            <div class="text-muted small">Input pembayaran untuk: <span class="badge bg-secondary">{{ $bill->bill_number }}</span></div>
        </div>
    </div>

    {{-- KELOMPOK KANAN: STATUS BADGE & MEGA DROPDOWN CETAK BPR --}}
    <div class="gap-3 d-flex align-items-center">
        <div>
            @if($statusSlug === 'paid')
                <span class="px-3 py-2 shadow-sm badge bg-success rounded-pill"><i class="bi bi-check-circle me-1"></i> LUNAS</span>
            @elseif($statusSlug === 'partial')
                <span class="px-3 py-2 shadow-sm badge bg-warning text-dark rounded-pill"><i class="bi bi-clock-history me-1"></i> CICILAN</span>
            @else
                <span class="px-3 py-2 shadow-sm badge bg-info text-primary rounded-pill"><i class="bi bi-plus-circle me-1"></i> BARU</span>
            @endif
        </div>

        @if(!in_array($statusSlug, ['rejected', 'canceled', 'cancelled']))
            <div class="shadow-sm btn-group">
                <button class="btn btn-dark fw-bold rounded-start-pill" type="button" style="pointer-events: none;">
                    <i class="bi bi-printer me-1"></i> Cetak BPR (Opex)
                </button>
                <button type="button" class="px-3 btn btn-dark dropdown-toggle dropdown-toggle-split rounded-end-pill" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="visually-hidden">Toggle Dropdown</span>
                </button>

                <ul class="mt-2 border-0 shadow-lg dropdown-menu dropdown-menu-end" style="width: 450px; max-height: 80vh; overflow-y: auto;">
                    {{-- OPSI 1: DIGITAL --}}
                    <li><h6 class="py-2 dropdown-header text-primary fw-bold fs-6 bg-primary-subtle"><i class="bi bi-laptop me-1"></i> VERSI DIGITAL (TTD/Stempel Otomatis)</h6></li>
                    <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr', ['slug' => $bill->bill_number, 'type' => 'digital']) }}" target="_blank"><i class="bi bi-grid-1x2 text-primary me-2"></i> Cetak BPR Standar (Global)</a></li>
                    <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'digital', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-primary me-2"></i> Cetak BPR Standar + Lampiran</a></li>
                    <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_detail', ['slug' => $bill->bill_number, 'type' => 'digital']) }}" target="_blank">
                        <i class="bi bi-list-columns-reverse text-warning-emphasis me-2"></i> Cetak BPR Detail (Pajak, Diskon & Biaya)
                    </a></li>
                    <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'digital', 'format' => 'detail']) }}" target="_blank">
                        <i class="bi bi-collection text-warning-emphasis me-2"></i> Cetak BPR Detail + Lampiran
                    </a></li>

                    <li><hr class="my-2 border-3 opacity-10 dropdown-divider border-dark"></li>

                    {{-- OPSI 2: MANUAL --}}
                    <li><h6 class="py-2 mt-2 dropdown-header text-danger fw-bold fs-6 bg-danger-subtle"><i class="bi bi-pen me-1"></i> VERSI MANUAL (TTD Basah Penuh)</h6></li>
                    <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr', ['slug' => $bill->bill_number, 'type' => 'manual']) }}" target="_blank"><i class="bi bi-grid-1x2 text-danger me-2"></i> Cetak BPR Standar (Global)</a></li>
                    <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'manual', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-danger me-2"></i> Cetak BPR Standar + Lampiran</a></li>
                    <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_detail', ['slug' => $bill->bill_number, 'type' => 'manual']) }}" target="_blank">
                        <i class="bi bi-list-columns-reverse text-danger me-2"></i> Cetak BPR Detail (Pajak, Diskon & Biaya)
                    </a></li>
                    <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'manual', 'format' => 'detail']) }}" target="_blank">
                        <i class="bi bi-collection text-danger me-2"></i> Cetak BPR Detail + Lampiran
                    </a></li>

                    <li><hr class="my-2 border-3 opacity-10 dropdown-divider border-dark"></li>

                    {{-- OPSI 3: HYBRID --}}
                    <li><h6 class="py-2 mt-2 dropdown-header text-success fw-bold fs-6 bg-success-subtle"><i class="bi bi-magic me-1"></i> VERSI HYBRID (Gambar Jika Ada)</h6></li>
                    <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr', ['slug' => $bill->bill_number, 'type' => 'hybrid']) }}" target="_blank"><i class="bi bi-grid-1x2 text-success me-2"></i> Cetak BPR Standar (Global)</a></li>
                    <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'hybrid', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-success me-2"></i> Cetak BPR Standar + Lampiran</a></li>
                    <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_detail', ['slug' => $bill->bill_number, 'type' => 'hybrid']) }}" target="_blank">
                        <i class="bi bi-list-columns-reverse text-success me-2"></i> Cetak BPR Detail (Pajak, Diskon & Biaya)
                    </a></li>
                    <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'hybrid', 'format' => 'detail']) }}" target="_blank">
                        <i class="bi bi-collection text-success me-2"></i> Cetak BPR Detail + Lampiran
                    </a></li>
                </ul>
            </div>
        @endif
    </div>
</div>

@if(session('error'))
    <div class="mb-4 alert alert-danger rounded-4">
        <i class="bi bi-exclamation-triangle me-2"></i> {{ session('error') }}
    </div>
@endif

<div class="row g-4">
    {{-- KOLOM KIRI: RINCIAN TAGIHAN --}}
    <div class="col-lg-5">
        <div class="border-0 shadow-sm card rounded-4">
            <div class="py-3 bg-white card-header border-bottom-0">
                <h6 class="mb-0 fw-bold text-secondary"><i class="bi bi-receipt me-2"></i>Rincian Tagihan</h6>
            </div>
            <div class="pt-0 card-body">
                <div class="p-3 mb-3 border-0 rounded-3 bg-light">
                    <small class="mb-1 text-uppercase text-muted fw-bold d-block" style="font-size: 0.65rem;">Vendor Penerima</small>
                    <div class="fw-bold fs-5 text-primary">{{ $bill->vendor_name }}</div>
                    <div class="small text-muted">{{ $bill->title }}</div>
                </div>

                <div class="mb-4 border rounded table-responsive">
                    <table class="table mb-0 table-sm small">
                        <thead class="bg-light text-muted">
                            <tr>
                                <th>Item</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($bill->items as $item)
                            <tr>
                                <td class="py-2">{{ $item->description ?: $item->name }} <span class="text-muted">x{{ $item->qty }}</span></td>
                                <td class="py-2 text-end fw-bold">{{ $bill->currency }} {{ number_format($item->amount, 0, ',', '.') }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-light fw-bold text-dark">
                            <tr>
                                <td class="py-2">TOTAL TAGIHAN</td>
                                <td class="py-2 text-end">{{ $bill->currency }} {{ number_format($bill->amount, 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="p-3 bg-white border shadow-sm rounded-4">
                    <div class="mb-2 d-flex justify-content-between align-items-center">
                        <span class="small fw-bold text-muted">Sudah Dibayar</span>
                        <span class="fw-bold text-success">{{ $bill->currency }} {{ number_format($totalPaid, 0, ',', '.') }}</span>
                    </div>
                    <div class="mb-3 d-flex justify-content-between align-items-center">
                        <span class="small fw-bold text-muted">Sisa Kekurangan</span>
                        <span class="fw-bold text-danger fs-5">{{ $bill->currency }} {{ number_format($remaining, 0, ',', '.') }}</span>
                    </div>
                    <div class="progress rounded-pill" style="height: 10px;">
                        <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" role="progressbar" style="width: {{ $percent }}%"></div>
                    </div>
                    <div class="mt-2 text-center small text-muted">Progres Pelunasan: {{ round($percent) }}%</div>
                </div>

                <div class="mt-4 border-0 shadow-sm card rounded-4">
                    <div class="card-body">
                        <h6 class="mb-3 fw-bold"><i class="bi bi-filter me-2"></i>Filter Cetak Rekap</h6>
                        <form action="{{ route('payments.statement.print', $bill->bill_number) }}" method="GET" target="_blank">
                            <div class="row g-2">
                                <div class="col-md-5">
                                    <label class="small text-muted">Dari Tanggal</label>
                                    <input type="date" name="start_date" class="form-control form-control-sm" value="{{ date('Y-m-01') }}">
                                </div>
                                <div class="col-md-5">
                                    <label class="small text-muted">Sampai Tanggal</label>
                                    <input type="date" name="end_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-dark btn-sm w-100 rounded-pill">
                                        <i class="bi bi-printer"></i>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- AUDIT TRAIL --}}
                <div class="mt-4 border-0 shadow-sm card rounded-4">
                    <div class="py-3 bg-white card-header">
                        <h6 class="mb-0 fw-bold text-secondary"><i class="bi bi-journal-text me-2"></i>Audit Trail (Log Aktivitas)</h6>
                    </div>
                    <div class="card-body">
                        <div class="timeline-small">
                            @php
                                $logs = \App\Models\History::where('record_type', \App\Models\BillRequest::class)
                                            ->where('record_id', $bill->id)
                                            ->latest()
                                            ->get();
                            @endphp

                            @forelse($logs as $log)
                                <div class="mb-3 d-flex">
                                    <div class="text-center me-3" style="width: 50px;">
                                        @if(str_contains($log->action, 'VOID'))
                                            <i class="bi bi-x-circle-fill text-danger fs-5"></i>
                                        @else
                                            <i class="bi bi-check-circle-fill text-success fs-5"></i>
                                        @endif
                                        <div class="mx-auto vr h-100"></div>
                                    </div>
                                    <div>
                                        <div class="fw-bold small">{{ $log->action }}</div>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            {{ $log->note }} <br>
                                            <span class="text-primary fw-bold">{{ $log->user->name ?? 'System' }}</span>
                                            - {{ $log->created_at->format('d M Y H:i') }} WIB
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <p class="italic text-center text-muted small">Belum ada riwayat aktivitas.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    {{-- KOLOM KANAN: FORM INPUT & RIWAYAT --}}
    <div class="col-lg-7">
        <div class="border-0 shadow-sm card rounded-4">
            <div class="py-3 bg-white card-header border-bottom-0">
                <h6 class="mb-0 fw-bold text-primary"><i class="bi bi-plus-circle me-2"></i>Form Input Pembayaran</h6>
            </div>
            <div class="p-4 pt-0 card-body">
                @if($remaining <= 0)
                    <div class="py-5 text-center">
                        <div class="mb-3 display-1 text-success"><i class="bi bi-check-circle-fill"></i></div>
                        <h4 class="fw-bold text-dark">Tagihan Lunas!</h4>
                        <p class="text-muted">Semua kewajiban pembayaran telah selesai.</p>
                        <a href="{{ route('payments.index') }}" class="px-4 btn btn-outline-primary rounded-pill">Kembali</a>
                    </div>
                @else
                    @if ($errors->any())
                        <div class="mb-4 alert alert-danger alert-dismissible fade show rounded-4" role="alert">
                            <ul class="mb-0 small">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    <form action="{{ route('payments.store', $bill->bill_number) }}" method="POST" enctype="multipart/form-data" id="formPembayaran">
                        @csrf

                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label fw-bold small text-uppercase">Dibayarkan Oleh PT <span class="text-danger">*</span></label>
                                <select name="paid_by_company_id" class="form-select border-primary bg-light" required>
                                    @foreach($companies as $company)
                                        <option value="{{ $company->id }}" {{ old('paid_by_company_id', $bill->company_id) == $company->id ? 'selected' : '' }}>
                                            {{ $company->name }} {{ $company->code ? '('.$company->code.')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- NOMINAL BAYAR DENGAN PEMISAH RIBUAN OTOMATIS --}}
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center">
                                    <label class="mb-1 form-label fw-bold small text-uppercase">Nominal Bayar <span class="text-danger">*</span></label>
                                    <button type="button" class="p-0 btn btn-link btn-sm text-decoration-none small fw-bold" id="btnPayFull">
                                        Bayar Penuh
                                    </button>
                                </div>
                                <div class="input-group">
                                    <span class="text-white input-group-text bg-primary fw-bold">{{ $bill->currency }}</span>
                                    <input type="text"
                                           id="amountDisplayInput"
                                           class="form-control fw-bold text-primary fs-6"
                                           value="{{ $formattedInitial }}"
                                           data-max="{{ $remaining }}"
                                           inputmode="decimal"
                                           autocomplete="off"
                                           required>
                                    <input type="hidden" name="amount_paid" id="amountRealInput" value="{{ $initialAmount }}">
                                </div>
                                <div class="mt-1 text-muted" style="font-size: 0.72rem;">
                                    Maksimal: <strong>{{ $bill->currency }} {{ number_format($remaining, 0, ',', '.') }}</strong>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="mb-1 form-label fw-bold small text-uppercase">Tanggal Transaksi <span class="text-danger">*</span></label>
                                <input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', date('Y-m-d')) }}" required>
                            </div>

                            {{-- METODE PEMBAYARAN DARI TABEL payment_methods --}}
                            <div class="col-md-12">
                                <label class="form-label fw-bold small text-uppercase">Metode Pembayaran <span class="text-danger">*</span></label>
                                <select name="payment_method_id" id="paymentMethodSelect" class="form-select" required>
                                    <option value="" data-req="0" data-name="">-- Pilih Metode Pembayaran --</option>
                                    @foreach($paymentMethods as $method)
                                        <option value="{{ $method->id }}"
                                                data-req="{{ $method->require_reference }}"
                                                data-name="{{ strtolower($method->name) }}"
                                                {{ old('payment_method_id') == $method->id ? 'selected' : '' }}>
                                            {{ $method->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- BANK ASAL DARI TABEL banks (MUNCUL SAAT TRANSFER / BUTUH REFERENSI) & NO. REF --}}
                            <div class="col-md-6 d-none" id="bankFieldWrapper">
                                <label class="form-label fw-bold small text-uppercase">Bank Asal / Pengirim</label>
                                <select name="bank_id" id="bankSelect" class="form-select">
                                    <option value="">-- Pilih Bank --</option>
                                    @if(isset($banks))
                                        @foreach($banks as $bank)
                                            <option value="{{ $bank->id }}" {{ old('bank_id') == $bank->id ? 'selected' : '' }}>
                                                {{ $bank->name }}{{ !empty($bank->account_number) ? ' - ' . $bank->account_number : '' }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>

                            <div class="col-md-12" id="refFieldWrapper">
                                <label class="form-label fw-bold small text-uppercase">
                                    No. Ref / Kode Transaksi <span id="refRequiredStar" class="text-danger d-none">*</span>
                                </label>
                                <input type="text" name="transaction_reference" id="transactionRefInput" class="form-control"
                                       value="{{ old('transaction_reference') }}" placeholder="No. bukti transfer / cek">
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-bold small text-uppercase">Upload Bukti & Dokumen <span class="text-danger">*</span></label>
                                <div id="dynamicFileContainer">
                                    <div class="mb-2 input-group file-row">
                                        <input type="file" name="payment_proofs[]" class="form-control border-primary bg-light" required>
                                        <input type="text" name="payment_proof_descriptions[]" class="form-control" placeholder="Msl: Bukti Transfer / Faktur..." required>
                                        <button class="btn btn-outline-danger remove-file" type="button" disabled>
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="button" class="mt-1 btn btn-outline-primary btn-sm rounded-pill fw-bold" id="addFileRow">
                                    <i class="bi bi-plus-lg me-1"></i> Tambah Lampiran Lain
                                </button>
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-bold small text-uppercase">Keterangan / Note</label>
                                <textarea name="note" class="form-control" rows="2" placeholder="Catatan...">{{ old('note') }}</textarea>
                            </div>
                        </div>

                        <hr class="my-4">

                        <div class="d-grid">
                            <button type="button" id="btnSubmitProses" class="py-2 shadow-sm btn btn-primary fw-bold rounded-pill">
                                <i class="bi bi-save2 me-2"></i> Simpan Pembayaran
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        {{-- RIWAYAT PEMBAYARAN --}}
        @if($bill->payments->count() > 0)
        <div class="mt-4">
            <h6 class="mb-3 fw-bold text-dark"><i class="bi bi-clock-history me-2"></i>Riwayat Pembayaran Termin</h6>
            @foreach($bill->payments as $history)
                <div class="mb-3 border-0 shadow-sm card rounded-4">
                    <div class="py-3 card-body">
                        <div class="row align-items-center">
                            <div class="col-md-5">
                                <div class="mb-1 fw-bold text-dark fs-6">{{ $history->payment_number }}</div>
                                <div class="mb-2 border badge bg-light text-secondary">
                                    {{ $history->paymentMethod->name ?? 'Metode Lain' }}
                                </div>
                                <div class="small text-muted">
                                    <i class="bi bi-calendar-event me-1"></i> {{ \Carbon\Carbon::parse($history->payment_date)->format('d M Y') }}
                                    <i class="bi bi-clock me-1"></i> {{ $history->created_at->format('H:i') }} WIB
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="fw-bold text-success fs-5">{{ $bill->currency }} {{ number_format($history->amount_paid, 0, ',', '.') }}</div>
                                <div class="small text-muted text-truncate">Ref: {{ $history->transaction_reference ?? '-' }}</div>
                            </div>

                            {{-- KELOMPOK TOMBOL HISTORY (CETAK BPR, KUITANSI & DELETE) --}}
                            <div class="gap-2 col-md-4 d-flex justify-content-end align-items-center">
                                <div class="shadow-sm btn-group">
                                    <a href="{{ route('payments.receipt.print', $history->payment_number) }}" target="_blank" class="btn btn-outline-secondary btn-sm rounded-start-pill" title="Cetak Kuitansi & BPR">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                    <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle dropdown-toggle-split rounded-end-pill" data-bs-toggle="dropdown" aria-expanded="false">
                                        <span class="visually-hidden">Toggle Dropdown</span>
                                    </button>

                                    <ul class="mt-1 border-0 shadow-lg dropdown-menu dropdown-menu-end" style="width: 420px; max-height: 75vh; overflow-y: auto;">
                                        <li><h6 class="py-2 dropdown-header text-dark fw-bold fs-6 bg-light"><i class="bi bi-receipt me-1"></i> BUKTI KUITANSI PEMBAYARAN</h6></li>
                                        <li>
                                            <a class="py-2 dropdown-item fw-medium" href="{{ route('payments.receipt.print_with_attachments', $history->payment_number) }}" target="_blank">
                                                <i class="bi bi-file-earmark-plus text-dark me-2"></i> Cetak Kuitansi + Lampiran
                                            </a>
                                        </li>

                                        <li><hr class="my-2 border-3 opacity-10 dropdown-divider border-dark"></li>

                                        {{-- OPSI BPR DIGITAL --}}
                                        <li><h6 class="py-2 dropdown-header text-primary fw-bold fs-6 bg-primary-subtle"><i class="bi bi-laptop me-1"></i> BPR - DIGITAL (TTD Otomatis)</h6></li>
                                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr', ['slug' => $bill->bill_number, 'type' => 'digital']) }}" target="_blank"><i class="bi bi-grid-1x2 text-primary me-2"></i> Cetak BPR Standar (Global)</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'digital', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-primary me-2"></i> Cetak BPR Standar + Lampiran</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_detail', ['slug' => $bill->bill_number, 'type' => 'digital']) }}" target="_blank"><i class="bi bi-list-columns-reverse text-primary me-2"></i> Cetak BPR Detail</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'digital', 'format' => 'detail']) }}" target="_blank"><i class="bi bi-collection text-primary me-2"></i> Cetak BPR Detail + Lampiran</a></li>

                                        {{-- OPSI BPR MANUAL --}}
                                        <li><h6 class="py-2 mt-2 dropdown-header text-danger fw-bold fs-6 bg-danger-subtle"><i class="bi bi-pen me-1"></i> BPR - MANUAL (TTD Basah Penuh)</h6></li>
                                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr', ['slug' => $bill->bill_number, 'type' => 'manual']) }}" target="_blank"><i class="bi bi-grid-1x2 text-danger me-2"></i> Cetak BPR Standar (Global)</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'manual', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-danger me-2"></i> Cetak BPR Standar + Lampiran</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_detail', ['slug' => $bill->bill_number, 'type' => 'manual']) }}" target="_blank"><i class="bi bi-list-columns-reverse text-danger me-2"></i> Cetak BPR Detail</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'manual', 'format' => 'detail']) }}" target="_blank"><i class="bi bi-collection text-danger me-2"></i> Cetak BPR Detail + Lampiran</a></li>

                                        {{-- OPSI BPR HYBRID --}}
                                        <li><h6 class="py-2 mt-2 dropdown-header text-success fw-bold fs-6 bg-success-subtle"><i class="bi bi-magic me-1"></i> BPR - HYBRID (Gambar Jika Ada)</h6></li>
                                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr', ['slug' => $bill->bill_number, 'type' => 'hybrid']) }}" target="_blank"><i class="bi bi-grid-1x2 text-success me-2"></i> Cetak BPR Standar (Global)</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'hybrid', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-success me-2"></i> Cetak BPR Standar + Lampiran</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_detail', ['slug' => $bill->bill_number, 'type' => 'hybrid']) }}" target="_blank"><i class="bi bi-list-columns-reverse text-success me-2"></i> Cetak BPR Detail</a></li>
                                        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('payments.print_bpr_attachments', ['slug' => $bill->bill_number, 'type' => 'hybrid', 'format' => 'detail']) }}" target="_blank"><i class="bi bi-collection text-success me-2"></i> Cetak BPR Detail + Lampiran</a></li>
                                    </ul>
                                </div>

                                <button type="button"
                                        class="p-2 shadow-sm btn btn-outline-danger btn-sm rounded-circle btn-void-payment"
                                        data-id="{{ $history->payment_number }}"
                                        data-number="{{ $history->payment_number }}"
                                        title="Batalkan Pembayaran"
                                        style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;">
                                    <i class="bi bi-trash-fill"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @endif
    </div>
</div>

@endsection

@push('css')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        // ============================================================
        // 0. FORMAT PEMISAH RIBUAN PADA NOMINAL BAYAR
        // ============================================================
        const displayInput = document.getElementById('amountDisplayInput');
        const realInput    = document.getElementById('amountRealInput');
        const btnPayFull   = document.getElementById('btnPayFull');

        function formatThousandID(rawStr) {
            let cleaned = String(rawStr).replace(/[^0-9,]/g, '');
            let parts   = cleaned.split(',');
            let intPart = parts[0].replace(/^0+(?=\d)/, '');
            let formattedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

            if (parts.length > 1) {
                let decPart = parts[1].substring(0, 2);
                return (formattedInt || '0') + ',' + decPart;
            }
            return formattedInt;
        }

        function parseNumericID(formattedStr) {
            if (!formattedStr) return 0;
            let normalized = String(formattedStr).replace(/\./g, '').replace(',', '.');
            return parseFloat(normalized) || 0;
        }

        if (displayInput && realInput) {
            const maxVal = parseFloat(displayInput.getAttribute('data-max')) || 0;

            displayInput.addEventListener('input', function() {
                let formatted = formatThousandID(this.value);
                let numVal    = parseNumericID(formatted);

                if (numVal > maxVal) {
                    numVal    = maxVal;
                    formatted = formatThousandID(String(maxVal).replace('.', ','));
                }

                this.value      = formatted;
                realInput.value = numVal;
            });

            if (btnPayFull) {
                btnPayFull.addEventListener('click', function() {
                    let formatted   = formatThousandID(String(maxVal).replace('.', ','));
                    displayInput.value = formatted;
                    realInput.value    = maxVal;
                });
            }
        }

        // ============================================================
        // 1. LOGIKA PILIHAN METODE BAYAR & BANK ASAL
        // ============================================================
        const methodSelect  = document.getElementById('paymentMethodSelect');
        const bankWrapper   = document.getElementById('bankFieldWrapper');
        const bankSelect    = document.getElementById('bankSelect');
        const refWrapper    = document.getElementById('refFieldWrapper');
        const refInput      = document.getElementById('transactionRefInput');
        const starRef       = document.getElementById('refRequiredStar');

        function togglePaymentMethodFields() {
            if (!methodSelect) return;
            const selectedOption = methodSelect.options[methodSelect.selectedIndex];
            const isRequired     = (selectedOption.getAttribute('data-req') || '0') === '1';
            const methodName     = (selectedOption.getAttribute('data-name') || '').toLowerCase();
            const isTransfer     = isRequired || methodName.includes('transfer') || methodName.includes('bank') || methodName.includes('giro') || methodName.includes('cek');

            if (isTransfer && methodSelect.value !== '') {
                if (bankWrapper) bankWrapper.classList.remove('d-none');
                if (refWrapper) {
                    refWrapper.classList.remove('col-md-12');
                    refWrapper.classList.add('col-md-6');
                }
            } else {
                if (bankWrapper) bankWrapper.classList.add('d-none');
                if (bankSelect) bankSelect.value = '';
                if (refWrapper) {
                    refWrapper.classList.remove('col-md-6');
                    refWrapper.classList.add('col-md-12');
                }
            }

            if (isRequired) {
                refInput.setAttribute('required', 'required');
                if (starRef) starRef.classList.remove('d-none');
                refInput.placeholder = "Nomor referensi wajib diisi";
            } else {
                refInput.removeAttribute('required');
                if (starRef) starRef.classList.add('d-none');
                refInput.placeholder = "Opsional untuk metode ini";
            }
        }

        if (methodSelect) {
            methodSelect.addEventListener('change', togglePaymentMethodFields);
            togglePaymentMethodFields();
        }

        // ============================================================
        // 2. LOGIKA TOMBOL SIMPAN (KONFIRMASI SEBELUM SUBMIT)
        // ============================================================
        const btnSubmit = document.getElementById('btnSubmitProses');

        if (btnSubmit) {
            btnSubmit.addEventListener('click', function() {
                const form = document.getElementById('formPembayaran');

                if (realInput && parseFloat(realInput.value) <= 0) {
                    Swal.fire('Nominal Tidak Valid', 'Masukkan nominal pembayaran lebih dari 0.', 'warning');
                    displayInput.focus();
                    return;
                }

                if (!form.checkValidity()) {
                    form.reportValidity();
                    return;
                }

                Swal.fire({
                    title: 'Konfirmasi Pembayaran',
                    text: `Proses pembayaran sebesar {{ $bill->currency }} ${displayInput ? displayInput.value : ''}?`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0d6efd',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Ya, Proses!',
                    cancelButtonText: 'Batal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        btnSubmit.disabled = true;
                        btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Memproses...';
                        btnSubmit.classList.remove('shadow-sm');
                        btnSubmit.classList.add('disabled');

                        Swal.fire({
                            title: 'Menyimpan...',
                            text: 'Mohon tunggu, jangan tutup halaman ini.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            didOpen: () => { Swal.showLoading(); }
                        });

                        form.submit();
                    }
                });
            });
        }

        // ============================================================
        // 3. LOGIKA TOMBOL HAPUS / VOID (POPUP ALASAN)
        // ============================================================
        document.body.addEventListener('click', function(e) {
            const targetButton = e.target.closest('.btn-void-payment');

            if (targetButton) {
                e.preventDefault();

                const paymentId = targetButton.dataset.id;
                const paymentNo = targetButton.dataset.number;

                Swal.fire({
                    title: 'Batalkan Pembayaran?',
                    text: `Anda akan membatalkan nomor: ${paymentNo}. Masukkan alasan pembatalan:`,
                    icon: 'warning',
                    input: 'textarea',
                    inputPlaceholder: 'Contoh: Salah input nominal / Transfer gagal...',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Ya, Batalkan!',
                    cancelButtonText: 'Kembali',
                    reverseButtons: true,
                    inputValidator: (value) => {
                        if (!value) {
                            return 'Wajib mengisi alasan pembatalan untuk Audit Trail!';
                        }
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: 'Memproses Pembatalan...',
                            allowOutsideClick: false,
                            didOpen: () => { Swal.showLoading(); }
                        });

                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = `/payments/destroy/${paymentId}`;

                        const csrfToken = document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '{{ csrf_token() }}';
                        const csrfInput = document.createElement('input');
                        csrfInput.type = 'hidden';
                        csrfInput.name = '_token';
                        csrfInput.value = csrfToken;
                        form.appendChild(csrfInput);

                        const methodInput = document.createElement('input');
                        methodInput.type = 'hidden';
                        methodInput.name = '_method';
                        methodInput.value = 'DELETE';
                        form.appendChild(methodInput);

                        const reasonInput = document.createElement('input');
                        reasonInput.type = 'hidden';
                        reasonInput.name = 'void_reason';
                        reasonInput.value = result.value;
                        form.appendChild(reasonInput);

                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            }
        });

        // ============================================================
        // 4. LOGIKA FORM UPLOAD FILE DINAMIS
        // ============================================================
        const fileContainer = document.getElementById('dynamicFileContainer');
        const btnAddFile = document.getElementById('addFileRow');

        if (btnAddFile) {
            btnAddFile.addEventListener('click', function() {
                const newRow = document.createElement('div');
                newRow.className = 'mb-2 input-group file-row';
                newRow.innerHTML = `
                    <input type="file" name="payment_proofs[]" class="form-control border-primary bg-light" required>
                    <input type="text" name="payment_proof_descriptions[]" class="form-control" placeholder="Msl: Bukti Transfer / Faktur..." required>
                    <button class="btn btn-outline-danger remove-file" type="button">
                        <i class="bi bi-trash"></i>
                    </button>
                `;
                fileContainer.appendChild(newRow);
            });

            fileContainer.addEventListener('click', function(e) {
                if (e.target.closest('.remove-file')) {
                    const row = e.target.closest('.file-row');
                    if (fileContainer.querySelectorAll('.file-row').length > 1) {
                        row.remove();
                    }
                }
            });
        }
    });
</script>
@endpush