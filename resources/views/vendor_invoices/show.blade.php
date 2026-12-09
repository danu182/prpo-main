@extends('layouts.app')

@push('css')
<style>
    .invoice-header { border-left: 5px solid #0d6efd; background-color: #f8f9fa; }
    .status-draft { background-color: #e2e3e5; color: #383d41; }
    .status-posted { background-color: #cce5ff; color: #004085; }
    .status-partial { background-color: #fff3cd; color: #856404; }
    .status-paid { background-color: #d4edda; color: #155724; }
    .status-canceled, .status-cancelled { background-color: #f8d7da; color: #721c24; }
    .table-items th { font-size: 0.8rem; text-transform: uppercase; background-color: #f1f4f9; }
    .summary-box { background: #f8f9fa; border-radius: 10px; padding: 15px; }
</style>
@endpush

@section('content')
<div class="pb-5 container-fluid text-dark">

    @php
        $statusSlug  = strtolower(optional($invoice->status)->slug ?? 'draft');
        $isDraft     = $statusSlug === 'draft';
        $isCanceled  = in_array($statusSlug, ['canceled', 'cancelled']);
        $isPayable   = in_array($statusSlug, ['posted', 'partial']);
        $totalPaid   = $invoice->payments->sum('amount');
        $sisaTagihan = $invoice->grand_total - $totalPaid;

        // Default perusahaan pembayar mengikuti perusahaan pembuat PO
        $defaultPayerCompanyId = optional($invoice->purchaseOrder)->bill_to_company_id
            ?? optional($invoice->purchaseOrder)->company_id
            ?? $invoice->company_id;
        $companyOptions = $companies ?? \App\Models\Company::orderBy('name', 'asc')->get();
    @endphp

    {{-- HEADER HALAMAN & AKSI --}}
    <div class="flex-wrap gap-2 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-file-earmark-invoice me-2 text-primary"></i>Detail Tagihan Vendor</h4>
            <div class="text-muted small">
                No. Internal: <strong class="text-primary">{{ $invoice->invoice_number }}</strong>
            </div>
        </div>
        <div class="flex-wrap gap-2 d-flex align-items-center">
            <a href="{{ route('vendor-invoices.index') }}" class="shadow-sm btn btn-outline-secondary rounded-pill fw-bold">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>

            {{-- Tombol Batal Tagihan (SweetAlert UI) --}}
            @if($totalPaid == 0 && !$isCanceled)
                <form id="form-void-invoice" action="{{ route('vendor-invoices.cancelInvoice', $invoice->invoice_number) }}" method="POST" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="cancel_reason" id="invoice-cancel-reason">
                    <button type="button" class="shadow-sm btn btn-danger rounded-pill fw-bold" onclick="confirmVoidInvoice()">
                        <i class="bi bi-trash-fill me-1"></i> Batalkan Tagihan
                    </button>
                </form>
            @endif

            {{-- DROPDOWN 1: CETAK INVOICE & BUNDLE AUDIT (INVOICE + BPR + PO + GR + LAMPIRAN) --}}
            @if(!$isCanceled)
                <div class="shadow-sm btn-group">
                    <button class="btn btn-primary fw-bold rounded-start-pill" type="button" style="pointer-events: none;">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Cetak Invoice &amp; Bundle
                    </button>
                    <button type="button" class="px-3 btn btn-primary dropdown-toggle dropdown-toggle-split rounded-end-pill" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="visually-hidden">Toggle Dropdown</span>
                    </button>

                    <ul class="mt-2 border-0 shadow-lg dropdown-menu dropdown-menu-end" style="width: 460px; max-height: 80vh; overflow-y: auto;">
                        <li><h6 class="py-2 dropdown-header text-dark fw-bold fs-6 bg-light"><i class="bi bi-receipt me-1"></i> DOKUMEN TAGIHAN STANDAR</h6></li>
                        <li>
                            <a class="py-2 dropdown-item fw-medium" href="{{ route('vendor-invoices.print', $invoice->invoice_number) }}" target="_blank">
                                <i class="bi bi-printer text-dark me-2"></i> Cetak Resmi Tagihan Vendor
                            </a>
                        </li>
                        @if($statusSlug === 'paid')
                        <li>
                            <a class="py-2 dropdown-item fw-bold text-success" href="{{ route('vendor-invoices.final-receipt', $invoice->invoice_number) }}" target="_blank">
                                <i class="bi bi-patch-check-fill text-success me-2"></i> Cetak Kwitansi Pelunasan Final
                            </a>
                        </li>
                        @endif

                        <li><hr class="my-2 border-3 opacity-10 dropdown-divider border-dark"></li>

                        {{-- PAKET BUNDLE AUDIT LENGKAP (3-WAY MATCHING) --}}
                        <li><h6 class="py-2 dropdown-header text-primary fw-bold fs-6 bg-primary-subtle"><i class="bi bi-layers-fill me-1"></i> BUNDLE AUDIT (INV + BPR + PO + GR + LAMPIRAN)</h6></li>
                        <li>
                            <a class="py-2 dropdown-item fw-semibold text-primary" href="{{ route('vendor-invoices.print_audit_bundle', ['slug' => $invoice->invoice_number, 'type' => 'digital', 'format' => 'standar']) }}" target="_blank">
                                <i class="bi bi-laptop me-2"></i> Digital — BPR Standar + PO + GR + Lampiran
                            </a>
                        </li>
                        <li>
                            <a class="py-2 dropdown-item fw-semibold text-primary" href="{{ route('vendor-invoices.print_audit_bundle', ['slug' => $invoice->invoice_number, 'type' => 'digital', 'format' => 'detail']) }}" target="_blank">
                                <i class="bi bi-laptop me-2"></i> Digital — BPR Detail + PO + GR + Lampiran
                            </a>
                        </li>
                        <li>
                            <a class="py-2 dropdown-item fw-semibold text-danger" href="{{ route('vendor-invoices.print_audit_bundle', ['slug' => $invoice->invoice_number, 'type' => 'manual', 'format' => 'standar']) }}" target="_blank">
                                <i class="bi bi-pen me-2"></i> Manual (TTD Basah) — BPR Standar + PO + GR + Lampiran
                            </a>
                        </li>
                        <li>
                            <a class="py-2 dropdown-item fw-semibold text-danger" href="{{ route('vendor-invoices.print_audit_bundle', ['slug' => $invoice->invoice_number, 'type' => 'manual', 'format' => 'detail']) }}" target="_blank">
                                <i class="bi bi-pen me-2"></i> Manual (TTD Basah) — BPR Detail + PO + GR + Lampiran
                            </a>
                        </li>
                        <li>
                            <a class="py-2 dropdown-item fw-semibold text-success" href="{{ route('vendor-invoices.print_audit_bundle', ['slug' => $invoice->invoice_number, 'type' => 'hybrid', 'format' => 'standar']) }}" target="_blank">
                                <i class="bi bi-magic me-2"></i> Hybrid — BPR Standar + PO + GR + Lampiran
                            </a>
                        </li>
                        <li>
                            <a class="py-2 dropdown-item fw-semibold text-success" href="{{ route('vendor-invoices.print_audit_bundle', ['slug' => $invoice->invoice_number, 'type' => 'hybrid', 'format' => 'detail']) }}" target="_blank">
                                <i class="bi bi-magic me-2"></i> Hybrid — BPR Detail + PO + GR + Lampiran
                            </a>
                        </li>
                    </ul>
                </div>

                {{-- DROPDOWN 2: CETAK BPR SAJA --}}
                <x-bpr-print-dropdown module="inv" :slug="$invoice->invoice_number" label="Cetak BPR (Invoice)" />
            @endif

            @if($isPayable)
                <button type="button" class="px-4 shadow-sm btn btn-success rounded-pill fw-bold" data-bs-toggle="modal" data-bs-target="#paymentModal">
                    <i class="bi bi-cash-coin me-1"></i> Bayar Tagihan
                </button>
            @endif
        </div>
    </div>

    {{-- FLASH MESSAGES --}}
    @if(session('success'))
        <div class="border-0 shadow-sm alert alert-success alert-dismissible fade show rounded-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="border-0 shadow-sm alert alert-danger alert-dismissible fade show rounded-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-4">
        {{-- KOLOM KIRI: INFO & FORM --}}
        <div class="col-lg-8">
            {{-- INFORMASI UTAMA --}}
            <div class="p-4 mb-4 border-0 shadow-sm card rounded-4 invoice-header">
                <div class="row g-3">
                    <div class="col-md-6">
                        <h6 class="mb-3 text-uppercase fw-bold text-muted small">Informasi Vendor</h6>
                        @php
                            $subVendor = optional($invoice->purchaseOrder)->vendor_sub_name;
                        @endphp
                        <h5 class="mb-1 fw-bold text-dark">
                            {{ optional($invoice->vendor)->name }}
                            @if(!empty($subVendor))
                                <span class="text-primary">- {{ $subVendor }}</span>
                            @endif
                        </h5>
                        @if(!empty($subVendor))
                            <div class="mb-1">
                                <span class="border badge bg-primary-subtle text-primary border-primary-subtle">
                                    <i class="bi bi-shop me-1"></i> Toko: {{ $subVendor }}
                                </span>
                            </div>
                        @endif
                        <p class="mb-0 text-muted small"><i class="bi bi-geo-alt-fill me-1"></i>{{ optional($invoice->vendor)->address ?? 'Alamat tidak tersedia' }}</p>
                    </div>
                    <div class="col-md-6 border-start">
                        <h6 class="mb-3 text-uppercase fw-bold text-muted small">Referensi Dokumen</h6>
                        <table class="table mb-0 table-sm table-borderless small">
                            <tr>
                                <td class="text-muted" width="40%">Dari PO</td>
                                <td class="fw-bold">:
                                    @if($invoice->purchaseOrder)
                                        <a href="{{ route('po.show', $invoice->purchaseOrder->po_number) }}" target="_blank" class="text-decoration-none">
                                            {{ $invoice->purchaseOrder->po_number }}
                                        </a>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted">PT Pembuat PO</td>
                                <td class="fw-bold text-dark">: {{ optional(optional($invoice->purchaseOrder)->billToCompany ?? optional($invoice->purchaseOrder)->company ?? $invoice->company)->name ?? '-' }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Dari GR</td>
                                <td class="fw-bold text-success">:
                                    @if($invoice->goodsReceipt)
                                        <a href="{{ route('gr.show', $invoice->goodsReceipt->gr_number) }}" target="_blank" class="text-success text-decoration-none">
                                            {{ $invoice->goodsReceipt->gr_number }}
                                        </a>
                                    @else
                                        GABUNGAN (BULK)
                                    @endif
                                </td>
                            </tr>
                            <tr><td class="text-muted">Dibuat Oleh</td><td class="fw-bold">: {{ optional($invoice->creator)->name ?? '-' }}</td></tr>
                        </table>
                    </div>
                </div>
            </div>

            {{-- FORM EDIT DRAF / REVISI DATA FAKTUR FISIK --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4" id="card-faktur-fisik">
                <div class="py-3 bg-white border-bottom card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-info-square me-2 text-primary"></i>Data Faktur Fisik</h6>
                    <span class="badge status-{{ $statusSlug }} rounded-pill px-3 py-2 fw-bold border">
                        Status: {{ strtoupper(optional($invoice->status)->name ?? 'DRAFT') }}
                    </span>
                </div>
                <div class="p-4 card-body">
                    <form action="{{ route('vendor-invoices.update', $invoice->invoice_number) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="mb-1 fw-bold small text-muted">No. Faktur Vendor <span class="text-danger">*</span></label>
                                <input type="text" id="input_vendor_invoice_number" name="vendor_invoice_number" class="form-control fw-bold"
                                       value="{{ old('vendor_invoice_number', $invoice->vendor_invoice_number) }}"
                                       {{ $isCanceled ? 'readonly' : 'required' }}
                                       placeholder="Ketik nomor tagihan fisik dari vendor...">
                            </div>
                            <div class="col-md-6">
                                <label class="mb-1 fw-bold small text-muted">Tanggal Jatuh Tempo <span class="text-danger">*</span></label>
                                <input type="date" name="due_date" class="form-control"
                                       value="{{ old('due_date', \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d')) }}"
                                       {{ $isCanceled ? 'readonly' : 'required' }}>
                            </div>
                        </div>

                        @if($isDraft)
                            <div class="p-3 mt-4 border rounded bg-light border-info-subtle">
                                <div class="mb-2 form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="postInvoiceCheck" name="post_invoice" value="1">
                                    <label class="fw-bold form-check-label text-dark" for="postInvoiceCheck">Posting Tagihan Ini (Kunci &amp; Siap Dibayar)</label>
                                </div>
                                <div class="mb-3 small text-muted"><i class="bi bi-info-circle me-1"></i>Jika di-posting, tagihan akan masuk ke daftar hutang yang siap dibayar.</div>
                                <button type="submit" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill">
                                    <i class="bi bi-save me-1"></i> Simpan Perubahan
                                </button>
                            </div>
                        @elseif(!$isCanceled)
                            <div class="flex-wrap gap-2 pt-3 mt-3 border-top d-flex justify-content-between align-items-center">
                                <div class="small text-muted">
                                    <i class="bi bi-shield-check text-primary me-1"></i>Koreksi nomor faktur atau jatuh tempo akan dicatat otomatis ke log audit.
                                </div>
                                <button type="submit" class="px-3 shadow-sm btn btn-sm btn-outline-primary fw-bold rounded-pill">
                                    <i class="bi bi-pencil-square me-1"></i> Update Data Faktur
                                </button>
                            </div>
                        @endif
                    </form>
                </div>
            </div>

            {{-- LACI DOKUMEN FAKTUR PAJAK / GARANSI --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-folder2-open me-2 text-warning"></i>Laci Dokumen Invoice</h6>
                    <span class="border badge bg-light text-dark"><i class="bi bi-info-circle me-1"></i>Bisa diupload kapan saja</span>
                </div>
                <div class="p-4 card-body">

                    {{-- Form Upload Multi File --}}
                    <form action="{{ route('vendor-invoices.uploadAttachment', $invoice->invoice_number) }}" method="POST" enctype="multipart/form-data" class="mb-4">
                        @csrf

                        <div id="invoice-attachment-container">
                            <div class="mb-2 row g-2 align-items-end invoice-attachment-row">
                                <div class="col-md-5">
                                    <label class="mb-1 small fw-bold text-muted">Jenis Dokumen</label>
                                    <input list="documentTypeOptions" name="document_types[]" class="form-control form-control-sm" placeholder="Ketik atau pilih jenis..." required autocomplete="off">
                                </div>
                                <div class="col-md-6">
                                    <label class="mb-1 small fw-bold text-muted">Pilih File (PDF/JPG/PNG)</label>
                                    <input type="file" name="attachment_files[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>
                                </div>
                                <div class="col-md-1 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="removeInvoiceDocRow(this)" title="Hapus"><i class="bi bi-trash"></i></button>
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 d-flex justify-content-between">
                            <button type="button" class="px-3 btn btn-sm btn-outline-primary rounded-pill fw-bold" onclick="addInvoiceDocRow()">
                                <i class="bi bi-plus-circle me-1"></i> Tambah File
                            </button>
                            <button type="submit" class="px-4 btn btn-sm btn-dark rounded-pill fw-bold">
                                <i class="bi bi-upload me-1"></i> Upload Semua File
                            </button>
                        </div>
                    </form>

                    {{-- Datalist --}}
                    <datalist id="documentTypeOptions">
                        <option value="Faktur Pajak (E-Faktur)"></option>
                        <option value="Surat Jalan (DO)"></option>
                        <option value="Sertifikat Garansi"></option>
                        <option value="Kwitansi Fisik"></option>
                        <option value="Bukti Potong PPh"></option>
                    </datalist>

                    {{-- Daftar File Laci --}}
                    @if(isset($invoice->attachments) && $invoice->attachments->count() > 0)
                        <div class="table-responsive">
                            <table class="table mb-0 align-middle border table-sm table-hover">
                                <thead class="bg-light text-muted small">
                                    <tr>
                                        <th>Jenis</th>
                                        <th>Nama File</th>
                                        <th>Waktu Upload</th>
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="small">
                                    @foreach($invoice->attachments as $doc)
                                    <tr>
                                        <td class="fw-bold text-dark"><i class="bi bi-file-earmark-check text-success me-1"></i>{{ $doc->document_type }}</td>
                                        <td><a href="{{ asset('storage/' . $doc->file_path) }}" target="_blank" class="text-decoration-none">{{ Str::limit($doc->file_name, 35) }}</a></td>
                                        <td class="text-muted">{{ $doc->created_at->format('d M Y, H:i') }}</td>
                                        <td class="text-center">
                                            <form action="{{ route('vendor-invoices.deleteAttachment', $doc->id) }}" method="POST" class="form-delete-doc">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" class="p-0 btn btn-sm btn-link text-danger btn-delete-doc" title="Hapus Dokumen">
                                                    <i class="bi bi-trash fs-5"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="p-3 text-center border border-dashed rounded text-muted small bg-light">
                            Belum ada dokumen yang dilampirkan.
                        </div>
                    @endif
                </div>
            </div>

            {{-- TABEL RINCIAN BARANG DITAGIH --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-list-columns me-2 text-primary"></i>Rincian Barang Ditagih</h6>
                </div>
                <div class="p-0 card-body table-responsive">
                    <table class="table mb-0 align-middle table-hover table-items">
                        <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                            <tr>
                                <th class="py-3 ps-4" width="25%">Barang &amp; Spesifikasi</th>
                                <th class="py-3" width="25%">Referensi Dokumen</th>
                                <th class="py-3 text-center" width="15%">Qty Ditagih</th>
                                <th class="py-3 text-end" width="15%">Harga Satuan</th>
                                <th class="py-3 text-end pe-4" width="20%">Subtotal Baris</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoice->items as $item)
                            @php
                                $grItem = \App\Models\GoodsReceiptItem::find($item->goods_receipt_item_id);
                                $poItem = $grItem ? \App\Models\PurchaseOrderItem::find($grItem->purchase_order_item_id) : null;

                                $grNum = $grItem ? optional($grItem->goodsReceipt)->gr_number : null;
                                $poNum = $poItem ? optional($poItem->purchaseOrder)->po_number : null;

                                $qtyGrAsli = $grItem ? (float) $grItem->qty_received : (float) $item->qty_invoiced;
                                $returQty = $qtyGrAsli - (float) $item->qty_invoiced;

                                $rtvDocs = [];
                                if ($returQty > 0 && $grItem && $grItem->goods_receipt_id) {
                                    $rtvRecords = \Illuminate\Support\Facades\DB::table('return_to_vendors')
                                        ->where('goods_receipt_id', $grItem->goods_receipt_id)
                                        ->select('rtv_number')
                                        ->get();

                                    $rtvDocs = $rtvRecords->pluck('rtv_number')->filter()->toArray();
                                }

                                $masterItem = $item->item;
                                $masterName = optional($masterItem)->name ?? '-';
                                $specificName = optional($grItem)->item_name ?? optional($poItem)->item_name ?? $masterName;
                            @endphp
                            <tr class="border-bottom">
                                {{-- KOLOM 1: NAMA BARANG --}}
                                <td class="py-3 ps-4">
                                    <h6 class="mb-0 fw-bold text-dark text-uppercase">{{ $specificName }}</h6>

                                    @if(strtolower(trim($specificName)) !== strtolower(trim($masterName)))
                                        <div class="mt-1 mb-1 text-muted" style="font-size: 0.75rem;">
                                            <i class="bi bi-box me-1"></i>Master: {{ $masterName }}
                                        </div>
                                    @endif

                                    <div class="mt-1 text-muted small">{{ optional($masterItem)->code }}</div>
                                </td>

                                {{-- KOLOM 2: SUMBER REFERENSI (PO, GR, RTV) --}}
                                <td class="py-3">
                                    <div class="gap-1 d-flex flex-column" style="font-size: 0.75rem;">
                                        @if($poNum)
                                            <a href="{{ route('po.show', $poNum) }}" target="_blank" class="text-decoration-none text-primary fw-semibold" title="Lihat PO">
                                                <i class="bi bi-cart2 me-1"></i> {{ $poNum }}
                                            </a>
                                        @endif

                                        @if($grNum)
                                            <a href="{{ route('gr.show', $grNum) }}" target="_blank" class="text-decoration-none text-success fw-semibold" title="Lihat Surat Jalan / GR">
                                                <i class="bi bi-box-arrow-in-down-left me-1"></i> {{ $grNum }}
                                            </a>
                                        @endif

                                        @if($returQty > 0)
                                            <span class="mt-1 text-danger fw-bold" style="font-size: 0.7rem;">
                                                <i class="bi bi-arrow-return-left me-1"></i> Potong Retur: {{ $returQty }}
                                            </span>

                                            @if(!empty($rtvDocs))
                                                @foreach($rtvDocs as $rtvNum)
                                                    <a href="{{ route('rtv.show', $rtvNum) }}" target="_blank" class="text-decoration-none text-danger fw-semibold" title="Lihat Detail Retur">
                                                        <i class="bi bi-file-earmark-minus me-1"></i> {{ $rtvNum }}
                                                    </a>
                                                @endforeach
                                            @endif
                                        @endif
                                    </div>
                                </td>

                                {{-- KOLOM 3: QTY DITAGIH --}}
                                <td class="text-center fw-bold text-primary">
                                    <span class="fs-6">{{ (float) $item->qty_invoiced }}</span><br>
                                    <span class="text-muted fw-normal" style="font-size: 0.65rem; text-transform: uppercase;">
                                        {{ optional($poItem)->uom ?? 'Unit' }}
                                    </span>
                                </td>

                                {{-- KOLOM 4: HARGA SATUAN --}}
                                <td class="text-end">
                                    {{ number_format($item->price, 2, ',', '.') }}
                                    @if($item->discount_amount > 0)
                                        <div class="text-danger small fw-semibold"><i class="bi bi-arrow-down-short"></i> Disc: {{ number_format($item->discount_amount, 2, ',', '.') }}</div>
                                    @endif
                                </td>

                                {{-- KOLOM 5: SUBTOTAL --}}
                                <td class="text-end pe-4 fw-bold text-dark fs-6">
                                    {{ number_format($item->subtotal, 2, ',', '.') }}
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- KOLOM KANAN: RINGKASAN & PEMBAYARAN --}}
        <div class="col-lg-4">
            {{-- RINGKASAN BIAYA --}}
            <div class="mb-4 border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-calculator me-2 text-primary"></i>Ringkasan Tagihan</h6>
                </div>
                <div class="p-4 card-body">
                    <div class="mb-2 d-flex justify-content-between small text-muted">
                        <span>Total Dasar (Gross)</span>
                        <span class="fw-bold text-dark">IDR {{ number_format($invoice->subtotal, 2, ',', '.') }}</span>
                    </div>
                    <div class="mb-2 d-flex justify-content-between small text-danger">
                        <span>Total Diskon Barang</span>
                        <span class="fw-bold">- IDR {{ number_format($invoice->item_discount_total, 2, ',', '.') }}</span>
                    </div>
                    <div class="mb-2 d-flex justify-content-between small text-danger">
                        <span>Diskon Global (PO)</span>
                        <span class="fw-bold">- IDR {{ number_format($invoice->global_discount_total, 2, ',', '.') }}</span>
                    </div>

                    @if($invoice->extra_discount_total > 0)
                    <div class="mb-2 d-flex justify-content-between small text-danger">
                        <span>Potongan Tambahan</span>
                        <span class="fw-bold">- IDR {{ number_format($invoice->extra_discount_total, 2, ',', '.') }}</span>
                    </div>
                    @endif

                    <div class="mb-2 d-flex justify-content-between small text-muted">
                        <span>Total Pajak (PPN)</span>
                        <span class="fw-bold text-dark">+ IDR {{ number_format($invoice->tax_amount, 2, ',', '.') }}</span>
                    </div>
                    <div class="mb-3 d-flex justify-content-between small text-muted">
                        <span>Biaya Tambahan (PO)</span>
                        <span class="fw-bold text-dark">+ IDR {{ number_format($invoice->charge_total, 2, ',', '.') }}</span>
                    </div>
                    <hr class="opacity-25 border-secondary">
                    <div class="mb-1 d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-uppercase" style="font-size: 0.9rem;">Grand Total</span>
                        <span class="fs-4 fw-bolder text-primary">IDR {{ number_format($invoice->grand_total, 2, ',', '.') }}</span>
                    </div>

                    @if($totalPaid > 0)
                    <div class="p-3 mt-4 border border-success-subtle bg-success-subtle bg-opacity-10 rounded-3">
                        <div class="mb-1 d-flex justify-content-between small">
                            <span class="text-success fw-bold">Telah Dibayar:</span>
                            <span class="text-success fw-bold">IDR {{ number_format($totalPaid, 2, ',', '.') }}</span>
                        </div>
                        <div class="d-flex justify-content-between small">
                            <span class="text-danger fw-bold">Sisa Tagihan:</span>
                            <span class="text-danger fw-bold">IDR {{ number_format($sisaTagihan, 2, ',', '.') }}</span>
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            {{-- RIWAYAT PEMBAYARAN --}}
            @if(!$isDraft)
            <div class="border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white border-bottom card-header">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-clock-history me-2 text-success"></i>Riwayat Pembayaran</h6>
                </div>
                <div class="p-0 card-body">
                    @if($invoice->payments->count() > 0)
                        <ul class="list-group list-group-flush rounded-bottom-4">
                            @foreach($invoice->payments as $pay)
                            @php
                                $payerCompany = $pay->paidByCompany
                                    ?? ($pay->paid_by_company_id ? \App\Models\Company::find($pay->paid_by_company_id) : null)
                                    ?? optional($invoice->purchaseOrder)->billToCompany
                                    ?? $invoice->company;
                                $isJointPayer = $payerCompany && $defaultPayerCompanyId && ($payerCompany->id != $defaultPayerCompanyId);
                            @endphp
                            <li class="p-3 list-group-item">
                                <div class="mb-1 d-flex justify-content-between align-items-start">
                                    <div class="fw-bold text-dark">{{ $pay->payment_number }}</div>
                                    <div class="badge bg-success">IDR {{ number_format($pay->amount, 0, ',', '.') }}</div>
                                </div>

                                {{-- Menampilkan Perusahaan Pembayar (Menandai jika Patungan antar PT) --}}
                                @if($payerCompany)
                                    <div class="mb-1">
                                        <span class="badge {{ $isJointPayer ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle' : 'bg-primary-subtle text-primary border-primary-subtle' }} border" style="font-size: 0.7rem;">
                                            <i class="bi bi-building me-1"></i>Dibayar oleh: {{ $payerCompany->name }}
                                            @if($isJointPayer)
                                                (Patungan)
                                            @endif
                                        </span>
                                    </div>
                                @endif

                                {{-- Menampilkan Tanggal dan Nama Metode Pembayaran --}}
                                <div class="mb-1 text-muted small">
                                    <i class="bi bi-calendar-check me-1"></i>{{ \Carbon\Carbon::parse($pay->payment_date)->format('d M Y') }} |
                                    <span class="fw-bold">{{ strtoupper(optional($pay->paymentMethod)->name ?? $pay->payment_method ?? 'METODE LAINNYA') }}</span>
                                </div>

                                @php
                                    $displayBank = optional($pay->bank)->name
                                        ? (optional($pay->bank)->name . (!empty(optional($pay->bank)->account_number) ? ' - ' . optional($pay->bank)->account_number : ''))
                                        : $pay->bank_name;
                                @endphp

                                @if($displayBank)
                                    <div class="mb-1 text-muted" style="font-size: 0.7rem;">
                                        Bank: <strong>{{ $displayBank }}</strong> (Ref: {{ $pay->reference_number ?? '-' }})
                                    </div>
                                @endif

                                @if(!empty($pay->notes))
                                    <div class="mb-2 text-muted fst-italic" style="font-size: 0.72rem;">
                                        <i class="bi bi-chat-left-text me-1"></i>{{ $pay->notes }}
                                    </div>
                                @endif

                                {{-- Menampilkan File Bukti Transfer Jika Ada --}}
                                @if($pay->attachments && $pay->attachments->count() > 0)
                                    <div class="flex-wrap gap-2 mt-2 d-flex">
                                        @foreach($pay->attachments as $file)
                                            <a href="{{ asset('storage/' . $file->file_path) }}" target="_blank" class="px-2 py-1 border badge bg-light text-primary text-decoration-none">
                                                <i class="bi bi-paperclip"></i> {{ Str::limit($file->file_name, 15) }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- ACTION BUTTONS: CETAK BPR PT PEMBAYAR, CETAK PDF, EDIT & BATALKAN --}}
                                <div class="flex-wrap gap-2 pt-2 mt-3 border-top d-flex justify-content-end align-items-center">

                                    {{-- Dropdown Cetak BPR Khusus PT Pembayar Transaksi Ini --}}
                                    <div class="dropdown">
                                        <button class="py-1 btn btn-sm btn-outline-primary rounded-3 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.7rem;">
                                            <i class="bi bi-printer me-1"></i>Cetak BPR
                                        </button>
                                        <ul class="border-0 shadow dropdown-menu dropdown-menu-end" style="font-size: 0.75rem;">
                                            <li>
                                                <a class="py-2 dropdown-item" href="{{ route('vendor-invoices.vendor-payments.print-bpr', ['id' => $pay->id, 'type' => 'digital']) }}" target="_blank">
                                                    <i class="bi bi-laptop me-2 text-primary"></i>BPR Digital ({{ $payerCompany->code ?? 'PT' }})
                                                </a>
                                            </li>
                                            <li>
                                                <a class="py-2 dropdown-item" href="{{ route('vendor-invoices.vendor-payments.print-bpr', ['id' => $pay->id, 'type' => 'manual']) }}" target="_blank">
                                                    <i class="bi bi-pen me-2 text-danger"></i>BPR Manual TTD Basah ({{ $payerCompany->code ?? 'PT' }})
                                                </a>
                                            </li>
                                        </ul>
                                    </div>

                                    {{-- Dropdown Pilihan Cetak PDF --}}
                                    <div class="dropdown">
                                        <button class="py-1 btn btn-sm btn-outline-dark rounded-3 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.7rem;">
                                            <i class="bi bi-file-earmark-pdf-fill me-1"></i>Cetak PDF
                                        </button>
                                        <ul class="border-0 shadow dropdown-menu dropdown-menu-end" style="font-size: 0.75rem;">
                                            <li>
                                                <a class="py-2 dropdown-item" href="{{ route('vendor-invoices.vendor-payments.pdf-voucher', $pay->id) }}" target="_blank">
                                                    <i class="bi bi-file-text me-2 text-primary"></i>1. Hanya Bukti Pengeluaran Kas
                                                </a>
                                            </li>
                                            @if($pay->attachments && $pay->attachments->count() > 0)
                                            <li>
                                                <a class="py-2 dropdown-item" href="{{ route('vendor-invoices.vendor-payments.pdf-complete', $pay->id) }}" target="_blank">
                                                    <i class="bi bi-file-earmark-zip me-2 text-success"></i>2. Bukti Kas + Gabung Lampiran
                                                </a>
                                            </li>
                                            @else
                                            <li>
                                                <span class="py-2 cursor-not-allowed dropdown-item text-muted bg-light">
                                                    <i class="bi bi-exclamation-circle me-2"></i>2. Gabung Lampiran (Tidak ada file)
                                                </span>
                                            </li>
                                            @endif
                                        </ul>
                                    </div>

                                    {{-- Tombol Edit Pembayaran --}}
                                    <button type="button"
                                        class="py-1 btn btn-sm btn-outline-warning text-dark rounded-3 btn-edit-payment"
                                        style="font-size: 0.7rem;"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editPaymentModal"
                                        data-id="{{ $pay->id }}"
                                        data-number="{{ $pay->payment_number }}"
                                        data-company-id="{{ $pay->paid_by_company_id ?? $defaultPayerCompanyId }}"
                                        data-date="{{ \Carbon\Carbon::parse($pay->payment_date)->format('Y-m-d') }}"
                                        data-method="{{ $pay->payment_method }}"
                                        data-bank-id="{{ $pay->bank_id ?? '' }}"
                                        data-ref="{{ $pay->reference_number ?? '' }}"
                                        data-notes="{{ e($pay->notes ?? '') }}">
                                        <i class="bi bi-pencil-square me-1"></i>Edit
                                    </button>

                                    {{-- Tombol Batalkan Pembayaran (SweetAlert UI) --}}
                                    <form action="{{ route('vendor-invoices.cancelPayment', $pay->id) }}" method="POST" class="m-0 form-cancel-payment">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="cancel_reason" class="cancel-reason-input">

                                        <button type="button" class="py-1 btn btn-sm btn-outline-danger rounded-3 btn-trigger-cancel" style="font-size: 0.7rem;">
                                            <i class="bi bi-x-circle-fill me-1"></i>Batalkan
                                        </button>
                                    </form>
                                </div>
                            </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="p-4 text-center text-muted small">
                            <i class="mb-2 opacity-50 bi bi-wallet2 fs-2 d-block"></i>
                            Belum ada pembayaran dicatat.
                        </div>
                    @endif
                </div>
            </div>
            @endif
        </div>
    </div>
</div>

{{-- MODAL BAYAR TAGIHAN --}}
@if($isPayable)
<div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="border-0 shadow-lg modal-content rounded-4">
            <div class="text-white modal-header bg-success border-bottom-0" style="border-radius: 16px 16px 0 0;">
                <h5 class="modal-title fw-bold"><i class="bi bi-cash-stack me-2"></i>Catat Pembayaran Keluar</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('vendor-invoices.storePayment', $invoice->invoice_number) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="p-4 modal-body bg-light">
                    <div class="p-3 mb-4 text-center bg-white border border-success-subtle rounded-3">
                        <div class="mb-1 small text-muted text-uppercase fw-bold">Sisa yang harus dibayar</div>
                        <h3 class="mb-0 fw-bolder text-danger">IDR {{ number_format($sisaTagihan, 2, ',', '.') }}</h3>
                    </div>

                    {{-- PILIHAN PERUSAHAAN PEMBAYAR (MENDUKUNG PATUNGAN ANTAR PT) --}}
                    <div class="mb-3">
                        <label class="mb-1 fw-bold small text-muted">Perusahaan Pembayar (PT) <span class="text-danger">*</span></label>
                        <select name="paid_by_company_id" class="form-select fw-semibold" required>
                            @foreach($companyOptions as $comp)
                                <option value="{{ $comp->id }}" {{ (int) $comp->id === (int) $defaultPayerCompanyId ? 'selected' : '' }}>
                                    {{ $comp->code ? '[' . $comp->code . '] ' : '' }}{{ $comp->name }}
                                    {{ (int) $comp->id === (int) $defaultPayerCompanyId ? '(PT Pembuat PO)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="mt-1 text-muted" style="font-size: 0.72rem;">
                            <i class="bi bi-info-circle me-1"></i>Default sesuai PT pembuat PO. Ubah jika pembayaran dilakukan patungan oleh PT lain.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="mb-1 fw-bold small text-muted">Tanggal Bayar *</label>
                        <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                    </div>
                    <div class="mb-3 row g-3">
                        <div class="mb-3 col-md-6">
                            <label class="mb-1 fw-bold small text-muted">Metode Pembayaran <span class="text-danger">*</span></label>
                            <select name="payment_method" id="payment_method_select" class="form-select" required>
                                <option value="" data-require-ref="1">-- Pilih Metode --</option>
                                @foreach ($payment_method as $paymed)
                                    <option value="{{ $paymed->name }}" data-require-ref="{{ $paymed->require_reference }}">
                                        {{ $paymed->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="mb-1 fw-bold small text-muted">Nominal Bayar (IDR) *</label>
                            <input type="number" name="amount" class="form-control fw-bold text-primary" value="{{ $sisaTagihan }}" max="{{ $sisaTagihan }}" step="0.01" required>
                        </div>
                    </div>
                    <div class="mb-3 row g-3">
                        <div class="col-md-6" id="bank_wrapper">
                            <label class="mb-1 fw-bold small text-muted">Bank Asal (Opsional)</label>
                            <select name="bank_id" id="bank_select" class="form-select">
                                <option value="">-- Pilih Bank --</option>
                                @foreach($banks as $bank)
                                    <option value="{{ $bank->id }}">
                                        {{ $bank->name }}{{ !empty($bank->account_number) ? ' - ' . $bank->account_number : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3 col-md-6" id="reference_wrapper">
                            <label class="mb-1 fw-bold small text-muted">Nomor Referensi / Bank</label>
                            <input type="text" name="reference_number" id="reference_input" class="form-control" placeholder="Cth: TRX-123456...">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="mb-2 fw-bold small text-muted">Upload Bukti Bayar / Dokumen (Opsional)</label>

                        <div id="attachment-container">
                            <div class="mb-2 input-group attachment-row">
                                <span class="input-group-text bg-light"><i class="bi bi-paperclip"></i></span>
                                <input type="file" name="attachments[]" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                                <button class="btn btn-outline-danger btn-remove-file" type="button" onclick="this.parentElement.remove()" title="Hapus baris ini">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </div>

                        <button type="button" class="mt-1 btn btn-sm btn-outline-primary rounded-pill fw-bold" onclick="addAttachmentRow()">
                            <i class="bi bi-plus-circle me-1"></i> Tambah File dari Folder Lain
                        </button>
                    </div>
                    <div>
                        <label class="mb-1 fw-bold small text-muted">Catatan Tambahan</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Catatan pembayaran..."></textarea>
                    </div>
                </div>

                <div class="pt-0 modal-footer border-top-0 bg-light" style="border-radius: 0 0 16px 16px;">
                    <button type="button" class="px-4 btn btn-secondary rounded-pill" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 btn btn-success rounded-pill fw-bold"><i class="bi bi-save me-1"></i> Simpan Pembayaran</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- MODAL EDIT DETAIL PEMBAYARAN --}}
<div class="modal fade" id="editPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="border-0 shadow-lg modal-content rounded-4">
            <div class="modal-header bg-warning border-bottom-0" style="border-radius: 16px 16px 0 0;">
                <h5 class="modal-title fw-bold text-dark">
                    <i class="bi bi-pencil-square me-2"></i>Edit Pembayaran <span id="edit_pay_number_title"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formEditPayment" method="POST">
                @csrf
                @method('PUT')
                <div class="p-4 modal-body bg-light">
                    <div class="mb-3">
                        <label class="mb-1 fw-bold small text-muted">Perusahaan Pembayar (PT) <span class="text-danger">*</span></label>
                        <select name="paid_by_company_id" id="edit_paid_by_company_id" class="form-select fw-semibold" required>
                            @foreach($companyOptions as $comp)
                                <option value="{{ $comp->id }}">
                                    {{ $comp->code ? '[' . $comp->code . '] ' : '' }}{{ $comp->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="mb-1 fw-bold small text-muted">Tanggal Bayar <span class="text-danger">*</span></label>
                        <input type="date" name="payment_date" id="edit_payment_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="mb-1 fw-bold small text-muted">Metode Pembayaran <span class="text-danger">*</span></label>
                        <select name="payment_method" id="edit_payment_method" class="form-select" required>
                            @foreach ($payment_method as $paymed)
                                <option value="{{ $paymed->name }}" data-require-ref="{{ $paymed->require_reference }}">
                                    {{ $paymed->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3 row g-3">
                        <div class="col-md-6" id="edit_bank_wrapper">
                            <label class="mb-1 fw-bold small text-muted">Bank Asal (Opsional)</label>
                            <select name="bank_id" id="edit_bank_id" class="form-select">
                                <option value="">-- Pilih Bank --</option>
                                @foreach($banks as $bank)
                                    <option value="{{ $bank->id }}">
                                        {{ $bank->name }}{{ !empty($bank->account_number) ? ' - ' . $bank->account_number : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6" id="edit_reference_wrapper">
                            <label class="mb-1 fw-bold small text-muted">Nomor Referensi / Bank</label>
                            <input type="text" name="reference_number" id="edit_reference_number" class="form-control" placeholder="Cth: TRX-123456...">
                        </div>
                    </div>
                    <div>
                        <label class="mb-1 fw-bold small text-muted">Catatan Tambahan</label>
                        <textarea name="notes" id="edit_payment_notes" class="form-control" rows="2" placeholder="Catatan pembayaran..."></textarea>
                    </div>
                </div>
                <div class="pt-0 modal-footer border-top-0 bg-light" style="border-radius: 0 0 16px 16px;">
                    <button type="button" class="px-4 btn btn-secondary rounded-pill" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 btn btn-warning fw-bold text-dark rounded-pill">
                        <i class="bi bi-save me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
    // 1. FUNGSI UNTUK MODAL PEMBAYARAN (TOMBOL HIJAU)
    function addAttachmentRow() {
        const container = document.getElementById('attachment-container');
        const row = document.createElement('div');
        row.className = 'input-group mb-2 attachment-row';
        row.innerHTML = `
            <span class="input-group-text bg-light"><i class="bi bi-paperclip"></i></span>
            <input type="file" name="attachments[]" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
            <button class="btn btn-outline-danger btn-remove-file" type="button" onclick="this.parentElement.remove()" title="Hapus baris ini">
                <i class="bi bi-trash"></i>
            </button>
        `;
        container.appendChild(row);
    }

    // 2. FUNGSI UNTUK LACI DOKUMEN INVOICE
    function addInvoiceDocRow() {
        const container = document.getElementById('invoice-attachment-container');
        const template = `
            <div class="mb-2 row g-2 align-items-end invoice-attachment-row">
                <div class="col-md-5">
                    <input list="documentTypeOptions" name="document_types[]" class="form-control form-control-sm" placeholder="Ketik atau pilih jenis..." required autocomplete="off">
                </div>
                <div class="col-md-6">
                    <input type="file" name="attachment_files[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>
                </div>
                <div class="col-md-1 text-end">
                    <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="removeInvoiceDocRow(this)" title="Hapus"><i class="bi bi-trash"></i></button>
                </div>
            </div>
        `;
        container.insertAdjacentHTML('beforeend', template);
    }

    function removeInvoiceDocRow(btn) {
        let rows = document.querySelectorAll('.invoice-attachment-row');
        if (rows.length > 1) {
            btn.closest('.invoice-attachment-row').remove();
        } else {
            let row = btn.closest('.invoice-attachment-row');
            row.querySelector('input[name="document_types[]"]').value = '';
            row.querySelector('input[name="attachment_files[]"]').value = '';
        }
    }

    // 3. POP-UP ALASAN PEMBATALAN TAGIHAN (INVOICE)
    function confirmVoidInvoice() {
        Swal.fire({
            title: 'Batalkan Tagihan Ini?',
            text: 'Tindakan ini permanen. Dokumen GR akan dikembalikan ke antrean siap tagih. Masukkan alasan pembatalan:',
            icon: 'error',
            input: 'textarea',
            inputPlaceholder: 'Cth: Salah input item, vendor salah kirim invoice fisik...',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, Batalkan Tagihan!',
            cancelButtonText: 'Tutup',
            preConfirm: (text) => {
                if (!text || text.trim() === '') {
                    Swal.showValidationMessage('Alasan pembatalan WAJIB diisi!');
                    return false;
                }
                return text;
            }
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('invoice-cancel-reason').value = result.value;
                Swal.fire({
                    title: 'Menghapus Tagihan...',
                    allowOutsideClick: false,
                    didOpen: () => Swal.showLoading()
                });
                document.getElementById('form-void-invoice').submit();
            }
        });
    }

    $(document).ready(function() {
        // AUTO-FOKUS INPUT FAKTUR JIKA DIAKSES DARI TOMBOL EDIT INDEX
        if (window.location.hash === '#edit-faktur') {
            const inputFaktur = document.getElementById('input_vendor_invoice_number');
            if (inputFaktur) {
                inputFaktur.focus();
                inputFaktur.select();
            }
        }

        // HAPUS DOKUMEN LAMPIRAN (SWEETALERT)
        $(document).on('click', '.btn-delete-doc', function() {
            let form = $(this).closest('.form-delete-doc');

            Swal.fire({
                title: 'Hapus Dokumen?',
                text: "File lampiran ini akan dihapus secara permanen dari sistem dan tidak dapat dikembalikan.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="bi bi-trash"></i> Ya, Hapus File!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Menghapus Dokumen...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });
                    form.submit();
                }
            });
        });

        // BATALKAN PEMBAYARAN (SWEETALERT + ALASAN AUDIT)
        $(document).on('click', '.btn-trigger-cancel', function() {
            let form = $(this).closest('.form-cancel-payment');
            let reasonInput = form.find('.cancel-reason-input');

            Swal.fire({
                title: 'Batalkan Pembayaran?',
                text: 'Uang akan ditarik dari sistem. Silakan masukkan alasan pembatalan ini untuk keperluan Audit.',
                icon: 'warning',
                input: 'textarea',
                inputPlaceholder: 'Cth: Salah input nominal, harusnya 10 juta...',
                inputAttributes: {
                    'aria-label': 'Alasan Pembatalan'
                },
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="bi bi-trash"></i> Ya, Batalkan!',
                cancelButtonText: 'Tutup',
                preConfirm: (text) => {
                    if (!text || text.trim() === '') {
                        Swal.showValidationMessage('Alasan pembatalan WAJIB diisi!');
                        return false;
                    }
                    return text;
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    reasonInput.val(result.value);

                    Swal.fire({
                        title: 'Membatalkan Transaksi...',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });
                    form.submit();
                }
            });
        });

        // DETEKSI PERUBAHAN METODE PEMBAYARAN PADA MODAL BAYAR BARU
        $('#payment_method_select').on('change', function() {
            let requireRef = $(this).find(':selected').data('require-ref');

            if (requireRef == 0) {
                $('#bank_wrapper').slideUp();
                $('#bank_select').val('');
                $('#reference_wrapper').slideUp();
                $('#reference_input').val('');
                $('#reference_input').removeAttr('required');
            } else {
                $('#bank_wrapper').slideDown();
                $('#reference_wrapper').slideDown();
            }
        });

        // POPULATE DATA KE MODAL EDIT PEMBAYARAN
        $(document).on('click', '.btn-edit-payment', function() {
            let id        = $(this).attr('data-id');
            let number    = $(this).attr('data-number');
            let companyId = $(this).attr('data-company-id');
            let date      = $(this).attr('data-date');
            let method    = $(this).attr('data-method');
            let bankId    = $(this).attr('data-bank-id');
            let ref       = $(this).attr('data-ref');
            let notes     = $(this).attr('data-notes');

            let updateUrl = "{{ route('vendor-invoices.updatePayment', ':id') }}".replace(':id', id);
            $('#formEditPayment').attr('action', updateUrl);
            $('#edit_pay_number_title').text(number);
            $('#edit_paid_by_company_id').val(companyId);
            $('#edit_payment_date').val(date);
            $('#edit_payment_method').val(method).trigger('change');
            $('#edit_bank_id').val(bankId);
            $('#edit_reference_number').val(ref);
            $('#edit_payment_notes').val(notes);
        });

        // SEMBUNYIKAN BANK & REFERENSI JIKA METODE TUNAI PADA MODAL EDIT
        $('#edit_payment_method').on('change', function() {
            let requireRef = $(this).find(':selected').data('require-ref');
            if (requireRef == 0) {
                $('#edit_bank_wrapper').hide();
                $('#edit_bank_id').val('');
                $('#edit_reference_wrapper').hide();
                $('#edit_reference_number').val('');
            } else {
                $('#edit_bank_wrapper').show();
                $('#edit_reference_wrapper').show();
            }
        });
    });
</script>
@endpush