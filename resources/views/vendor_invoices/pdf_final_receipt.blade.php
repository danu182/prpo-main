<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kwitansi Pelunasan - {{ $invoice->invoice_number }}</title>
    <style>
        @page {
            margin: 32px 36px 54px 36px;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 9pt;
            color: #000000;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }

        /* Watermark Lunas Monokrom Halus */
        .watermark {
            position: fixed;
            top: 38%;
            left: 18%;
            font-size: 62pt;
            color: rgba(0, 0, 0, 0.045);
            transform: rotate(-28deg);
            z-index: -1;
            text-transform: uppercase;
            letter-spacing: 8px;
            font-weight: bold;
        }

        /* Header Dokumen */
        .header-table {
            border-bottom: 2px solid #000000;
            margin-bottom: 14px;
        }
        .header-table td {
            vertical-align: top;
            padding-bottom: 10px;
        }
        .company-name {
            font-size: 13.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
            color: #000000;
        }
        .company-address {
            font-size: 8pt;
            color: #333333;
            margin-top: 2px;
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
            font-size: 8pt;
            text-align: right;
            color: #333333;
            margin-top: 2px;
            text-transform: uppercase;
        }

        /* Kotak Info 2 Kolom */
        .info-box {
            border: 1px solid #000000;
            margin-bottom: 16px;
        }
        .info-box td {
            padding: 5px 9px;
            vertical-align: top;
            font-size: 8.8pt;
        }
        .info-left {
            width: 52%;
            border-right: 1px solid #000000;
            background-color: #f9fafb;
        }
        .info-right {
            width: 48%;
        }
        .info-label {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #333333;
            margin-bottom: 3px;
            letter-spacing: 0.3px;
        }
        .meta-table td {
            border: none;
            padding: 2px 0;
            font-size: 8.5pt;
        }

        /* Judul Bagian */
        .section-title {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 14px 0 6px 0;
        }

        /* Tabel Rincian Pembayaran */
        .main-table {
            border: 1px solid #000000;
            margin-bottom: 14px;
        }
        .main-table th,
        .main-table td {
            border: 1px solid #000000;
            padding: 6px 8px;
            font-size: 8.5pt;
            vertical-align: top;
        }
        .main-table th {
            background-color: #f3f4f6;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 7.8pt;
            text-align: center;
        }
        .main-table tfoot td {
            background-color: #f3f4f6;
            font-weight: bold;
            font-size: 9pt;
        }

        /* Kotak Nominal Total Pelunasan */
        .grand-total-box {
            border: 1.5px solid #000000;
            background-color: #f3f4f6;
            padding: 10px 14px;
            margin: 12px 0 22px 0;
            text-align: center;
        }
        .grand-total-label {
            font-size: 7.8pt;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #333333;
        }
        .grand-total-value {
            font-size: 13pt;
            font-weight: bold;
            color: #000000;
            margin-top: 2px;
        }

        /* Tanda Tangan */
        .signatures {
            width: 100%;
            margin-top: 28px;
            page-break-inside: avoid;
        }
        .signatures td {
            text-align: center;
            width: 50%;
            vertical-align: top;
            font-size: 8.8pt;
        }
        .sign-line {
            border-top: 1px solid #000000;
            width: 58%;
            margin: 56px auto 0 auto;
            padding-top: 4px;
            font-weight: bold;
            font-size: 8.8pt;
        }
        .sign-role {
            font-size: 7.8pt;
            color: #444444;
            margin-top: 2px;
        }

        /* Footer */
        footer {
            position: fixed;
            bottom: -36px;
            left: 0;
            right: 0;
            height: 24px;
            padding-top: 6px;
            padding-right: 95px;
            border-top: 1px dashed #666666;
            font-size: 7pt;
            color: #555555;
            font-style: italic;
            white-space: nowrap;
        }

        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .nowrap { white-space: nowrap; }
    </style>
</head>
<body>

    @php
        $currencyCode = strtoupper(optional($invoice->purchaseOrder)->currency ?? 'IDR');
        $decimals     = in_array($currencyCode, ['IDR', 'JPY']) ? 0 : 2;
        $lastPayment  = $invoice->payments->sortBy('payment_date')->last();
        $paidDate     = $lastPayment && $lastPayment->payment_date
            ? \Carbon\Carbon::parse($lastPayment->payment_date)->locale('id')->translatedFormat('d M Y')
            : \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y');
        $defaultCompanyName = optional($invoice->company)->name ?? 'PERUSAHAAN INTERNAL';
    @endphp

    <footer>
        Kwitansi Pelunasan Final ini digenerate otomatis pada {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y H:i:s') }} WIB
        | Dicetak oleh: {{ auth()->user()->name ?? 'System' }}
    </footer>

    <div class="watermark">LUNAS / PAID</div>

    {{-- HEADER --}}
    <table class="header-table">
        <tr>
            <td width="56%">
                <div class="company-name">{{ $defaultCompanyName }}</div>
                <div class="company-address">{{ optional($invoice->company)->address ?? 'Finance & Accounting Department' }}</div>
            </td>
            <td width="44%">
                <div class="doc-title">KWITANSI PELUNASAN</div>
                <div class="doc-subtitle">Official Receipt of Full Payment &bull; LUNAS</div>
            </td>
        </tr>
    </table>

    {{-- INFORMASI PENERIMA & DOKUMEN --}}
    <table class="info-box">
        <tr>
            <td class="info-left">
                <div class="info-label">Dibayarkan Kepada (Vendor / Penerima)</div>
                <div style="font-size: 10pt; font-weight: bold;">{{ optional($invoice->vendor)->name ?? 'Vendor Internal' }}</div>
                <div style="font-size: 8.2pt; color: #333333; margin-top: 2px;">{{ optional($invoice->vendor)->address ?? '-' }}</div>
            </td>
            <td class="info-right">
                <table class="meta-table">
                    <tr>
                        <td width="42%">No. Kwitansi</td>
                        <td width="4%">:</td>
                        <td><strong>RECEIPT/{{ str_replace('/', '-', $invoice->invoice_number) }}</strong></td>
                    </tr>
                    <tr>
                        <td>Tanggal Pelunasan</td>
                        <td>:</td>
                        <td><strong>{{ $paidDate }}</strong></td>
                    </tr>
                    <tr>
                        <td>No. Invoice Induk</td>
                        <td>:</td>
                        <td>{{ $invoice->invoice_number }}</td>
                    </tr>
                    <tr>
                        <td>No. Faktur Vendor</td>
                        <td>:</td>
                        <td>{{ $invoice->vendor_invoice_number ?? '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <p style="margin: 0 0 8px 0; font-size: 8.8pt;">
        Rincian seluruh tahapan pembayaran yang telah diselesaikan untuk faktur vendor
        <strong>{{ $invoice->vendor_invoice_number ?? '-' }}</strong>
        (Referensi PO: <strong>{{ optional($invoice->purchaseOrder)->po_number ?? '-' }}</strong>) adalah sebagai berikut:
    </p>

    {{-- TABEL RIWAYAT PEMBAYARAN --}}
    <div class="section-title">Rincian Pembayaran</div>
    <table class="main-table">
        <thead>
            <tr>
                <th width="5%">No</th>
                <th width="19%" class="text-left">No. Transaksi</th>
                <th width="12%">Tgl Bayar</th>
                <th width="20%" class="text-left">PT Pembayar</th>
                <th width="24%" class="text-left">Bank &amp; No. Referensi</th>
                <th width="20%" class="text-right">Nominal ({{ $currencyCode }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->payments as $index => $pay)
                @php
                    $bankLabel = $pay->bank_name ?? optional($pay->bank)->name ?? '-';
                    $payerCompany = optional($pay->paidByCompany)->name ?? $defaultCompanyName;
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="nowrap fw-bold" style="font-size: 8pt;">{{ $pay->payment_number ?? '-' }}</td>
                    <td class="text-center nowrap">{{ \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') }}</td>
                    <td>{{ $payerCompany }}</td>
                    <td>
                        {{ $bankLabel }} ({{ strtoupper($pay->payment_method ?? '-') }})<br>
                        <span style="font-size: 7.5pt; color: #444444;">Ref: {{ $pay->reference_number ?? '-' }}</span>
                    </td>
                    <td class="text-right fw-bold nowrap">{{ number_format($pay->amount, $decimals, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5" class="text-right">TOTAL PELUNASAN BERSIH :</td>
                <td class="text-right nowrap">{{ $currencyCode }} {{ number_format($invoice->grand_total, $decimals, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- KOTAK NOMINAL LUNAS --}}
    <div class="grand-total-box">
        <div class="grand-total-label">Total Telah Dibayar Lunas</div>
        <div class="grand-total-value">{{ $currencyCode }} {{ number_format($invoice->grand_total, $decimals, ',', '.') }}</div>
    </div>

    {{-- BLOK TANDA TANGAN --}}
    <table class="signatures">
        <tr>
            <td>
                Akuntan / Kasir Perusahaan,
                <div class="sign-line">{{ optional($invoice->creator)->name ?? 'Admin Finance' }}</div>
                <div class="sign-role">Finance Department</div>
            </td>
            <td>
                Mengetahui / Menyetujui,
                <div class="sign-line">Finance &amp; Admin Manager</div>
                <div class="sign-role">Authorized Signature</div>
            </td>
        </tr>
    </table>

    {{-- NOMOR HALAMAN OTOMATIS (DOMPDF) --}}
    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("Helvetica", "italic");
            $size = 7;
            $text = "Halaman {PAGE_NUM} dari {PAGE_COUNT}";
            $width = $fontMetrics->getTextWidth("Halaman 00 dari 00", $font, $size);
            $x = $pdf->get_width() - $width - 36;
            $y = $pdf->get_height() - 30;
            $pdf->page_text($x, $y, $text, $font, $size, [0.33, 0.33, 0.33]);
        }
    </script>

</body>
</html>