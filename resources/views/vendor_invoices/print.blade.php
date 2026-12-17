<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Account Payable - {{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 36px 36px 56px 36px; }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 9.5pt;
            color: #000;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }

        .company-name {
            font-size: 14pt;
            font-weight: bold;
            margin: 0;
            text-transform: uppercase;
            color: #000;
        }
        .company-address {
            font-size: 8.5pt;
            color: #333;
            margin: 2px 0 0 0;
        }
        .doc-title {
            font-size: 14pt;
            font-weight: bold;
            text-align: right;
            text-transform: uppercase;
            margin: 0;
            letter-spacing: 0.5px;
        }
        .doc-subtitle {
            font-size: 8.5pt;
            text-align: right;
            color: #333;
            margin-top: 2px;
            text-transform: uppercase;
        }

        /* Kotak Info Header */
        table.info-box {
            border: 1px solid #000;
            margin-top: 12px;
            margin-bottom: 14px;
        }
        table.info-box td {
            padding: 4px 8px;
            vertical-align: top;
            font-size: 9pt;
        }

        /* Kotak Vendor */
        .section-title {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-top: 14px;
            margin-bottom: 5px;
            color: #000;
        }
        .vendor-box {
            border: 1px solid #000;
            padding: 8px 10px;
            background-color: #f9fafb;
        }

        /* Tabel Utama Monokrom */
        table.main-table {
            border: 1px solid #000;
        }
        table.main-table th,
        table.main-table td {
            border: 1px solid #000;
            padding: 6px 8px;
            vertical-align: top;
            font-size: 8.8pt;
        }
        table.main-table th {
            text-align: center;
            font-weight: bold;
            background-color: #f3f4f6;
            text-transform: uppercase;
            font-size: 8pt;
        }
        table.main-table tfoot td {
            background-color: #f3f4f6;
            font-weight: bold;
        }

        /* Tabel Total */
        table.total-table td {
            padding: 4px 6px;
            font-size: 9pt;
        }
        .grand-total td {
            font-weight: bold;
            font-size: 9.5pt;
            border-top: 1.5px solid #000;
            border-bottom: 1.5px solid #000;
            background-color: #f3f4f6;
        }

        /* Watermark Abu-abu Halus */
        .watermark {
            position: fixed;
            top: 38%;
            left: 20%;
            font-size: 62pt;
            color: rgba(0, 0, 0, 0.04);
            transform: rotate(-28deg);
            z-index: -1;
            text-transform: uppercase;
            letter-spacing: 8px;
            font-weight: bold;
        }

        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .nowrap { white-space: nowrap; }

        footer {
            position: fixed;
            bottom: -32px;
            left: 0;
            right: 0;
            height: 24px;
            font-size: 7.5pt;
            color: #555;
            font-style: italic;
            border-top: 1px dashed #999;
            padding-top: 4px;
        }
    </style>
</head>
<body>

    @php
        $currencyCode = strtoupper(optional($invoice->purchaseOrder)->currency ?? 'IDR');
        $decimals     = in_array($currencyCode, ['IDR', 'JPY']) ? 0 : 2;

        $totalPaid    = (float) $invoice->payments->sum('amount');
        $sisaTagihan  = max(0, (float) $invoice->grand_total - $totalPaid);
        $statusSlug   = strtolower(optional($invoice->status)->slug ?? 'draft');
        $isPaid       = $sisaTagihan <= 0 || $statusSlug === 'paid';

        // Kolektor Data Dokumen GR Pendukung dari Item
        $compiledGoodsReceipts = $invoice->items->map(function ($item) {
            return optional($item->goodsReceiptItem)->goodsReceipt
                ?? optional($item->goodsReceiptItem)->goods_receipt;
        })->filter()->unique('id');

        // Rekap Pembayaran per PT (Untuk Kasus Patungan / Lebih dari 1 PT)
        $companyCache = \App\Models\Company::pluck('name', 'id')->toArray();
        $defaultCompName = optional($invoice->company)->name ?? '-';

        $paymentsByCompany = [];
        foreach ($invoice->payments as $pay) {
            $compId   = $pay->paid_by_company_id ?? $pay->company_id ?? null;
            $compName = ($compId && isset($companyCache[$compId]))
                ? $companyCache[$compId]
                : (optional($pay->paidByCompany ?? $pay->company ?? null)->name ?? $defaultCompName);

            if (!isset($paymentsByCompany[$compName])) {
                $paymentsByCompany[$compName] = 0;
            }
            $paymentsByCompany[$compName] += (float) $pay->amount;
        }
        $isMultiCompany = count($paymentsByCompany) > 1;
    @endphp

    <footer>
        - Dokumen Account Payable ini digenerate otomatis oleh sistem pada {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y H:i:s') }} WIB
        | Dicetak oleh: {{ optional($invoice->creator)->name ?? (auth()->user()->name ?? 'System') }}
    </footer>

    @if($isPaid)
        <div class="watermark">PAID / LUNAS</div>
    @endif

    {{-- HEADER --}}
    <table>
        <tr>
            <td width="58%" style="vertical-align: top;">
                <div class="company-name">{{ optional($invoice->company)->name ?? 'PERUSAHAAN INTERNAL' }}</div>
                <div class="company-address">{{ optional($invoice->company)->address ?? 'Finance & Accounting Department' }}</div>
            </td>
            <td width="42%" style="vertical-align: top;">
                <div class="doc-title">ACCOUNT PAYABLE</div>
                <div class="doc-subtitle">Dokumen Internal Finance &bull; {{ $isPaid ? 'LUNAS' : strtoupper(optional($invoice->status)->name ?? 'PROSES') }}</div>
            </td>
        </tr>
    </table>

    {{-- KOTAK INFO DOKUMEN --}}
    <table class="info-box">
        <tr>
            <td width="16%">No. Internal (A/P)</td>
            <td width="2%">:</td>
            <td width="32%"><strong>{{ $invoice->invoice_number }}</strong></td>
            <td width="16%" style="padding-left: 12px;">Referensi PO</td>
            <td width="2%">:</td>
            <td width="32%"><strong>{{ optional($invoice->purchaseOrder)->po_number ?? '-' }}</strong></td>
        </tr>
        <tr>
            <td>No. Faktur Vendor</td>
            <td>:</td>
            <td>{{ $invoice->vendor_invoice_number ?? '-' }}</td>
            <td style="padding-left: 12px;">Referensi GR</td>
            <td>:</td>
            <td><strong>{{ $compiledGoodsReceipts->count() > 1 ? 'GABUNGAN (BULK)' : (optional($invoice->goodsReceipt)->gr_number ?? 'GABUNGAN (BULK)') }}</strong></td>
        </tr>
        <tr>
            <td>Tgl. Jatuh Tempo</td>
            <td>:</td>
            <td><strong>{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->locale('id')->translatedFormat('d M Y') : '-' }}</strong></td>
            <td style="padding-left: 12px;">Mata Uang</td>
            <td>:</td>
            <td>{{ $currencyCode }}</td>
        </tr>
    </table>

    {{-- INFORMASI VENDOR --}}
    <div class="section-title">Informasi Vendor (Penagih)</div>
    <div class="vendor-box">
        <strong style="font-size: 10pt;">{{ optional($invoice->vendor)->name ?? 'Vendor Tidak Terdaftar' }}</strong><br>
        <span style="font-size: 8.5pt; color: #333;">{{ optional($invoice->vendor)->address ?? '-' }}</span>
    </div>

    {{-- RINCIAN BARANG DITAGIH --}}
    <div class="section-title">Rincian Barang / Jasa Ditagih</div>
    <table class="main-table">
        <thead>
            <tr>
                <th width="5%">No</th>
                <th width="45%" class="text-left">Nama Barang / Jasa</th>
                <th width="14%">Qty</th>
                <th width="16%" class="text-right">Harga Satuan</th>
                <th width="20%" class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>

            @php
                // Cache Master UoM sekali saja agar tidak query berulang di dalam loop
                $uomMap = \Illuminate\Support\Facades\Schema::hasTable('uoms')
                    ? \Illuminate\Support\Facades\DB::table('uoms')->pluck('name', 'id')->toArray()
                    : [];
            @endphp
            @foreach($invoice->items as $index => $item)
                @php
                    $grItem       = \App\Models\GoodsReceiptItem::find($item->goods_receipt_item_id);
                    $poItem       = $grItem ? \App\Models\PurchaseOrderItem::find($grItem->purchase_order_item_id) : null;
                    $masterItem   = $item->item;
                    $masterName   = optional($masterItem)->name ?? '-';
                    $specificName = optional($grItem)->item_name ?? optional($poItem)->item_name ?? $masterName;

                    // Ambil satuan secara berantai: PO Item -> GR Item -> Master Item (via tabel uoms)
                    $uomName = optional($poItem)->uom
                        ?? optional($grItem)->uom
                        ?? optional($item)->uom
                        ?? null;

                    if (empty($uomName)) {
                        $uomId = optional($poItem)->uom_id
                            ?? optional($grItem)->uom_id
                            ?? optional($masterItem)->uom_id
                            ?? null;

                        if ($uomId && isset($uomMap[$uomId])) {
                            $uomName = $uomMap[$uomId];
                        }
                    }
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td>
                        <strong style="text-transform: uppercase;">{{ $specificName }}</strong>
                        @if(strtolower(trim($specificName)) !== strtolower(trim($masterName)))
                            <br><span style="font-size: 7.5pt; color: #444;">(Master: {{ $masterName }})</span>
                        @endif
                        <br><span style="font-size: 7.5pt; color: #555;">{{ optional($masterItem)->code ?? '-' }}</span>
                    </td>
                    <td class="text-center nowrap">
                        <strong>{{ (float) $item->qty_invoiced }}</strong>
                        <span style="font-size: 8pt; text-transform: uppercase;">{{ $uomName ?? '-' }}</span>
                    </td>
                    <td class="text-right nowrap">{{ number_format($item->price, $decimals, ',', '.') }}</td>
                    <td class="text-right fw-bold nowrap">{{ number_format($item->subtotal, $decimals, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- RINGKASAN TOTAL --}}
    <table style="margin-top: 8px; page-break-inside: avoid;">
        <tr>
            <td width="46%"></td>
            <td width="54%">
                <table class="total-table">
                    <tr>
                        <td width="62%" class="text-right">Subtotal Dasar :</td>
                        <td width="38%" class="text-right nowrap">{{ $currencyCode }} {{ number_format($invoice->subtotal, $decimals, ',', '.') }}</td>
                    </tr>
                    @if($invoice->item_discount_total > 0)
                    <tr>
                        <td class="text-right">Total Diskon Barang (-) :</td>
                        <td class="text-right nowrap">({{ $currencyCode }} {{ number_format($invoice->item_discount_total, $decimals, ',', '.') }})</td>
                    </tr>
                    @endif
                    @if($invoice->global_discount_total > 0)
                    <tr>
                        <td class="text-right">Diskon Global PO (-) :</td>
                        <td class="text-right nowrap">({{ $currencyCode }} {{ number_format($invoice->global_discount_total, $decimals, ',', '.') }})</td>
                    </tr>
                    @endif
                    @if($invoice->extra_discount_total > 0)
                    <tr>
                        <td class="text-right">Potongan Tambahan (-) :</td>
                        <td class="text-right nowrap">({{ $currencyCode }} {{ number_format($invoice->extra_discount_total, $decimals, ',', '.') }})</td>
                    </tr>
                    @endif
                    @if($invoice->tax_amount > 0)
                    <tr>
                        <td class="text-right">Pajak (+) :</td>
                        <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($invoice->tax_amount, $decimals, ',', '.') }}</td>
                    </tr>
                    @endif
                    @if($invoice->charge_total > 0)
                    <tr>
                        <td class="text-right">Biaya Tambahan PO (+) :</td>
                        <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($invoice->charge_total, $decimals, ',', '.') }}</td>
                    </tr>
                    @endif
                    <tr class="grand-total">
                        <td class="text-right">GRAND TOTAL TAGIHAN :</td>
                        <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($invoice->grand_total, $decimals, ',', '.') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- DAFTAR SURAT JALAN (GR) --}}
    @if($compiledGoodsReceipts->count() > 0)
    <div style="page-break-inside: avoid;">
        <div class="section-title">Daftar Referensi Surat Jalan (Goods Receipt)</div>
        <table class="main-table">
            <thead>
                <tr>
                    <th width="8%">No</th>
                    <th width="47%" class="text-left">No. Surat Jalan (GR)</th>
                    <th width="28%">Tanggal Diterima</th>
                    <th width="17%">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($compiledGoodsReceipts as $index => $gr)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="fw-bold">{{ $gr->gr_number }}</td>
                    <td class="text-center">
                        {{ $gr->received_date ? \Carbon\Carbon::parse($gr->received_date)->locale('id')->translatedFormat('d M Y') : \Carbon\Carbon::parse($gr->created_at)->locale('id')->translatedFormat('d M Y') }}
                    </td>
                    <td class="text-center fw-bold">VERIFIED</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- RIWAYAT PEMBAYARAN KELUAR (TERMIN / LUNAS / MULTI-PT) --}}
    @if($totalPaid > 0)
    <div style="page-break-inside: avoid;">
        <div class="section-title">Riwayat Pembayaran Keluar (Termin / Lunas)</div>
        <table class="main-table">
            <thead>
                <tr>
                    <th width="14%">Tgl Bayar</th>
                    <th width="24%" class="text-left">PT Pembayar</th>
                    <th width="26%" class="text-left">Bank &amp; No. Referensi</th>
                    <th width="14%">Metode</th>
                    <th width="22%" class="text-right">Nominal Bayar</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->payments as $pay)
                    @php
                        $pCompId   = $pay->paid_by_company_id ?? $pay->company_id ?? null;
                        $pCompName = ($pCompId && isset($companyCache[$pCompId]))
                            ? $companyCache[$pCompId]
                            : (optional($pay->paidByCompany ?? $pay->company ?? null)->name ?? $defaultCompName);
                    @endphp
                    <tr>
                        <td class="text-center nowrap">{{ \Carbon\Carbon::parse($pay->payment_date)->locale('id')->translatedFormat('d M Y') }}</td>
                        <td>{{ $pCompName }}</td>
                        <td>
                            {{ $pay->bank_name ?? '-' }}<br>
                            <span style="font-size: 7.5pt; color: #444;">Ref: {{ $pay->reference_number ?? '-' }}</span>
                        </td>
                        <td class="text-center">{{ strtoupper($pay->payment_method) }}</td>
                        <td class="text-right fw-bold nowrap">{{ $currencyCode }} {{ number_format($pay->amount, $decimals, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-right">TOTAL DIBAYARKAN :</td>
                    <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($totalPaid, $decimals, ',', '.') }}</td>
                </tr>
                @if(!$isPaid)
                <tr>
                    <td colspan="4" class="text-right">SISA KEKURANGAN :</td>
                    <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($sisaTagihan, $decimals, ',', '.') }}</td>
                </tr>
                @endif
            </tfoot>
        </table>
    </div>
    @endif

    {{-- RINGKASAN PEMBEBANAN PER PT (OTOMATIS MUNCUL JIKA > 1 PT) --}}
    @if($isMultiCompany)
    <div style="page-break-inside: avoid;">
        <div class="section-title">Ringkasan Pembebanan per Perusahaan (Multi-PT)</div>
        <table class="main-table" style="width: 65%;">
            <thead>
                <tr>
                    <th width="10%">No</th>
                    <th width="58%" class="text-left">Nama Perusahaan (PT)</th>
                    <th width="32%" class="text-right">Total Dibayar</th>
                </tr>
            </thead>
            <tbody>
                @php $compNo = 1; @endphp
                @foreach($paymentsByCompany as $cName => $cAmount)
                    <tr>
                        <td class="text-center">{{ $compNo++ }}</td>
                        <td>{{ $cName }}</td>
                        <td class="text-right fw-bold nowrap">{{ $currencyCode }} {{ number_format($cAmount, $decimals, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="text-right">TOTAL KESELURUHAN :</td>
                    <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($totalPaid, $decimals, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif


    <table style="width: 100%; margin-top: 24px; border-collapse: collapse; page-break-inside: avoid;">
        <tr>
            <td width="50%" style="text-align: center; vertical-align: top;">
                <div style="font-size: 8.5pt; color: #333;">Dibuat Oleh (Staff AP),</div>
                <div style="height: 45px;"></div>
                <div style="border-top: 1px solid #000; width: 55%; margin: 0 auto; padding-top: 3px; font-size: 8.5pt; font-weight: bold;">
                    {{ optional($invoice->creator)->name ?? 'Admin Finance' }}
                </div>
            </td>
            <td width="50%" style="text-align: center; vertical-align: top;">
                <div style="font-size: 8.5pt; color: #333;">Diverifikasi Oleh (Finance),</div>
                <div style="height: 45px;"></div>
                <div style="border-top: 1px solid #000; width: 55%; margin: 0 auto; padding-top: 3px; font-size: 8.5pt; font-weight: bold;">
                    Finance Manager
                </div>
            </td>
        </tr>
    </table>

    {{-- VERIFIKASI SISTEM --}}
    {{-- <table style="width: 100%; margin-top: 28px; border-top: 1px dashed #000; padding-top: 8px; page-break-inside: avoid;">
        <tr>
            <td style="font-size: 8.5pt; text-align: center; line-height: 1.5; color: #222;">
                <strong>VERIFIKASI SISTEM OTOMATIS (DISETUJUI SECARA ELEKTRONIK)</strong><br>
                Dokumen kewajiban Account Payable ini sah dan tercatat pada basis data sistem.<br>
                Seluruh riwayat pembuatan dan otorisasi tersimpan permanen tanpa memerlukan tanda tangan basah.
            </td>
        </tr>
    </table> --}}

    {{-- NOMOR HALAMAN OTOMATIS (DOMPDF) --}}
    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("Helvetica", "italic");
            $size = 7.5;
            $text = "Halaman {PAGE_NUM} dari {PAGE_COUNT}";
            $width = $fontMetrics->getTextWidth("Halaman 00 dari 00", $font, $size);
            $x = $pdf->get_width() - $width - 36;
            $y = $pdf->get_height() - 34;
            $pdf->page_text($x, $y, $text, $font, $size, [0.33, 0.33, 0.33]);
        }
    </script>

</body>
</html>