<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Statement of Account - {{ $docNumber }}</title>
    <style>
        @page { margin: 28px 32px; }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 9pt;
            color: #111111;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }

        /* Header Dokumen */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #111111;
            margin-bottom: 16px;
        }
        .header-table td {
            vertical-align: top;
            padding-bottom: 10px;
        }
        .company-name {
            font-size: 14pt;
            font-weight: bold;
            color: #111111;
            text-transform: uppercase;
            margin: 0;
        }
        .company-dept {
            margin: 2px 0 0 0;
            color: #444444;
            font-size: 8.5pt;
        }
        .doc-title {
            font-size: 14pt;
            font-weight: bold;
            text-align: right;
            color: #111111;
            text-transform: uppercase;
            margin: 0;
            letter-spacing: 0.8px;
        }
        .doc-subtitle {
            text-align: right;
            font-size: 8pt;
            color: #444444;
            margin-top: 2px;
        }
        .period-pill {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            background-color: #f3f4f6;
            color: #111111;
            border: 1px solid #666666;
            font-size: 7.5pt;
            font-weight: bold;
        }

        /* Kartu Informasi 2 Kolom */
        .info-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
            border: 1px solid #111111;
        }
        .info-grid > tbody > tr > td {
            vertical-align: top;
            padding: 10px 12px;
        }
        .info-left {
            width: 50%;
            background-color: #f9fafb;
            border-right: 1px solid #111111;
        }
        .info-right {
            width: 50%;
            background-color: #ffffff;
        }
        .section-label {
            font-size: 7.5pt;
            font-weight: bold;
            color: #333333;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
            border-bottom: 1px solid #999999;
            padding-bottom: 3px;
        }
        .vendor-name {
            font-size: 11pt;
            font-weight: bold;
            color: #000000;
            margin-bottom: 2px;
        }
        .vendor-sub {
            font-size: 8.5pt;
            color: #333333;
        }

        /* Tabel Meta */
        .meta-table { width: 100%; border-collapse: collapse; }
        .meta-table td { border: none !important; padding: 2px 0; font-size: 8.5pt; vertical-align: middle; }
        .meta-key { width: 38%; color: #444444; }
        .meta-val { width: 62%; color: #000000; }
        .nowrap { white-space: nowrap; }

        /* Badge Monokrom */
        .badge {
            display: inline-block;
            padding: 1px 7px;
            border: 1px solid #111111;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            background-color: #f3f4f6;
            color: #111111;
        }

        /* Tabel Transaksi Pembayaran */
        .main-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .main-table th {
            background-color: #e5e7eb;
            color: #111111;
            padding: 8px 7px;
            text-align: left;
            font-size: 7.8pt;
            font-weight: bold;
            text-transform: uppercase;
            border: 1px solid #111111;
        }
        .main-table td {
            padding: 7px;
            border: 1px solid #999999;
            font-size: 8.5pt;
            vertical-align: top;
        }
        .main-table tbody tr:nth-child(even) {
            background-color: #f9fafb;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }

        .ref-sub {
            display: block;
            font-size: 7.5pt;
            color: #444444;
            margin-top: 2px;
        }
        .bank-tag {
            display: inline-block;
            margin-top: 2px;
            padding: 1px 5px;
            border: 1px solid #666666;
            font-size: 7pt;
            color: #111111;
        }

        /* Ringkasan Kalkulasi */
        .summary-section { width: 100%; margin-top: 8px; clear: both; }
        .summary-note {
            float: left;
            width: 48%;
            font-size: 7.8pt;
            color: #333333;
            background-color: #f9fafb;
            border: 1px solid #999999;
            padding: 9px 11px;
        }
        .summary-box {
            float: right;
            width: 47%;
            border-collapse: collapse;
            border: 1.5px solid #111111;
        }
        .summary-box td { padding: 6px 10px; font-size: 9pt; }
        .summary-box .row-border { border-bottom: 1px solid #cccccc; }
        .summary-box .total-row {
            background-color: #f3f4f6;
            font-weight: bold;
            border-top: 1px solid #111111;
            border-bottom: 1px solid #111111;
        }
        .summary-box .balance-row {
            font-weight: bold;
            font-size: 10pt;
            background-color: #e5e7eb;
            color: #000000;
        }

        /* Tanda Tangan */
        .signature-table {
            width: 100%;
            margin-top: 50px;
            text-align: center;
            table-layout: fixed;
            clear: both;
        }
        .signature-table td { width: 33.33%; vertical-align: bottom; padding: 0 10px; }
        .sign-title { margin: 0; font-weight: bold; font-size: 8.5pt; color: #222222; }
        .sign-line {
            border-top: 1px solid #111111;
            width: 75%;
            margin: 60px auto 0 auto;
            padding-top: 4px;
            font-weight: bold;
            font-size: 9pt;
            color: #000000;
        }
        .sign-role { font-size: 7.8pt; color: #444444; margin-top: 2px; }

        @page {
            margin: 28px 32px 52px 32px;
        }

        footer {
            position: fixed;
            bottom: -36px;
            left: 0;
            right: 0;
            height: 24px;
            padding-top: 6px;
            padding-right: 95px; /* Ruang aman untuk teks Halaman X dari Y */
            border-top: 1px dashed #666666;
            font-size: 7pt;
            color: #555555;
            font-style: italic;
            line-height: 1.2;
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <footer>
        Dokumen Statement of Account ini digenerate otomatis oleh sistem pada {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y H:i:s') }} WIB
        | Dicetak oleh: {{ auth()->user()->name ?? 'System' }}
    </footer>

    @php
        $balance    = max(0, (float) $totalBilled - (float) $totalPaidAll);
        $isFiltered = !empty($start_date) || !empty($end_date);
    @endphp

    {{-- HEADER --}}
    <table class="header-table">
        <tr>
            <td width="55%">
                <h1 class="company-name">{{ $companyName ?? 'PERUSAHAAN INTERNAL' }}</h1>
                <p class="company-dept">Finance &amp; Accounting Department</p>
            </td>
            <td width="45%" style="text-align: right;">
                <h2 class="doc-title">STATEMENT OF ACCOUNT</h2>
                <div class="doc-subtitle">Rekapitulasi Pembayaran ({{ $docType ?? 'OPEX' }}) &bull; {{ now()->format('d M Y H:i') }} WIB</div>
                @if($isFiltered)
                    <div class="period-pill">
                        Periode: {{ $start_date ? \Carbon\Carbon::parse($start_date)->format('d M Y') : 'Awal' }}
                        s/d {{ $end_date ? \Carbon\Carbon::parse($end_date)->format('d M Y') : 'Sekarang' }}
                    </div>
                @endif
            </td>
        </tr>
    </table>

    {{-- INFORMASI VENDOR & DETAIL DOKUMEN --}}
    <table class="info-grid">
        <tr>
            <td class="info-left">
                <div class="section-label">Informasi Vendor / Penerima</div>
                <div class="vendor-name">{{ $vendorName ?? '-' }}</div>
                <div class="vendor-sub">Perihal: {{ $subject ?? '-' }}</div>
                @if(!empty($vendorInvoiceNumber))
                    <div class="vendor-sub" style="margin-top: 2px;">No. Invoice Vendor: <strong>{{ $vendorInvoiceNumber }}</strong></div>
                @endif
            </td>
            <td class="info-right">
                <div class="section-label">Detail Dokumen Tagihan</div>
                <table class="meta-table">
                    <tr>
                        <td class="meta-key">No. Tagihan</td>
                        <td class="meta-val nowrap">: <strong>{{ $docNumber }}</strong></td>
                    </tr>
                    <tr>
                        <td class="meta-key">Tgl. Tagihan</td>
                        <td class="meta-val">: {{ $invoiceDate ? \Carbon\Carbon::parse($invoiceDate)->format('d M Y') : '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-key">Jatuh Tempo</td>
                        <td class="meta-val">: {{ $dueDate ? \Carbon\Carbon::parse($dueDate)->format('d M Y') : '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-key">Status Dokumen</td>
                        <td class="meta-val">:
                            <span class="badge">{{ $balance <= 0 ? 'LUNAS' : ($totalPaidAll > 0 ? 'CICILAN' : ($statusName ?? 'PROSES')) }}</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- TABEL RIWAYAT PEMBAYARAN --}}
    <table class="main-table">
        <thead>
            <tr>
                <th width="5%" class="text-center">No</th>
                <th width="13%">Tgl Bayar</th>
                <th width="25%">No. Voucher &amp; Referensi</th>
                <th width="22%">Metode &amp; Bank</th>
                <th width="17%">Keterangan</th>
                <th width="18%" class="text-right">Nominal ({{ $currency }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td class="nowrap">{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                <td>
                    <strong class="nowrap">{{ $row['number'] }}</strong>
                    @if(!empty($row['reference']))
                        <span class="ref-sub">Ref: {{ $row['reference'] }}</span>
                    @endif
                </td>
                <td>
                    <div>{{ $row['method'] }}</div>
                    @if(!empty($row['bank']))
                        <span class="bank-tag">{{ $row['bank'] }}</span>
                    @endif
                </td>
                <td style="font-size: 8pt; font-style: italic;">
                    {{ !empty($row['note']) ? $row['note'] : '-' }}
                </td>
                <td class="text-right fw-bold nowrap">{{ number_format($row['amount'], 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="text-center" style="padding: 20px; font-style: italic;">
                    Tidak ada riwayat pembayaran pada periode yang dipilih.
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    {{-- RINGKASAN KALKULASI --}}
    <div class="summary-section">
        <div class="summary-note">
            <strong>Catatan Dokumen:</strong><br>
            Rekapitulasi ini merupakan bukti rincian pembayaran resmi yang tercatat pada sistem untuk nomor tagihan <strong>{{ $docNumber }}</strong>.
        </div>

        <table class="summary-box">
            <tr class="row-border">
                <td>Total Tagihan Awal</td>
                <td class="text-right fw-bold nowrap">{{ $currency }} {{ number_format($totalBilled, 0, ',', '.') }}</td>
            </tr>
            @if($isFiltered)
            <tr class="row-border">
                <td>Dibayar (Periode Terpilih)</td>
                <td class="text-right nowrap">{{ $currency }} {{ number_format($totalPaidFiltered, 0, ',', '.') }}</td>
            </tr>
            @endif
            <tr class="total-row">
                <td>Total Telah Dibayar</td>
                <td class="text-right nowrap">{{ $currency }} {{ number_format($totalPaidAll, 0, ',', '.') }}</td>
            </tr>
            <tr class="balance-row">
                <td>SISA HUTANG</td>
                <td class="text-right nowrap">{{ $currency }} {{ number_format($balance, 0, ',', '.') }}</td>
            </tr>
        </table>
    </div>

    {{-- BLOK TANDA TANGAN --}}
    <table class="signature-table">
        <tr>
            <td>
                <p class="sign-title">Dibuat Oleh,</p>
                <div class="sign-line">{{ auth()->user()->name ?? 'Admin Finance' }}</div>
                <div class="sign-role">Finance Staff</div>
            </td>
            <td></td>
            <td>
                <p class="sign-title">Diperiksa &amp; Disetujui Oleh,</p>
                <div class="sign-line">Manajer Keuangan</div>
                <div class="sign-role">Finance &amp; Accounting Manager</div>
            </td>
        </tr>
    </table>

    <div class="footer-info">
        {{-- Dokumen ini dicetak secara otomatis oleh Sistem Procurement &amp; Finance &bull; {{ $companyName ?? '' }} --}}
    </div>


    {{-- NOMOR HALAMAN OTOMATIS (DOMPDF) --}}
    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("Helvetica", "italic");
            $size = 7;
            $text = "Halaman {PAGE_NUM} dari {PAGE_COUNT}";
            $width = $fontMetrics->getTextWidth("Halaman 00 dari 00", $font, $size);
            $x = $pdf->get_width() - $width - 32;
            $y = $pdf->get_height() - 30;
            $pdf->page_text($x, $y, $text, $font, $size, [0.33, 0.33, 0.33]);
        }
    </script>


</body>
</html>