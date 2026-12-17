<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Pengeluaran Kas - {{ $payment->payment_number }}</title>
    <style>
        @page { margin: 28px 32px; }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 10.5px;
            color: #111111;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }

        .voucher-box {
            border: 1.5px solid #111111;
            padding: 20px 24px;
            position: relative;
        }

        /* Watermark Abu-abu Halus */
        .watermark {
            position: absolute;
            top: 38%;
            left: 28%;
            font-size: 64px;
            color: rgba(0, 0, 0, 0.04);
            font-weight: bold;
            transform: rotate(-28deg);
            text-transform: uppercase;
            letter-spacing: 6px;
            z-index: -1;
        }

        /* Header / Kop Perusahaan */
        .header-table {
            width: 100%;
            border-bottom: 2px solid #111111;
            padding-bottom: 10px;
            margin-bottom: 14px;
            border-collapse: collapse;
        }
        .company-name {
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
            color: #111111;
        }
        .company-sub {
            font-size: 9.5px;
            color: #444444;
            margin: 2px 0 0 0;
        }
        .doc-title {
            font-size: 15px;
            font-weight: bold;
            text-align: right;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0;
        }
        .doc-subtitle {
            font-size: 9px;
            text-align: right;
            color: #444444;
            margin: 2px 0 0 0;
            text-transform: uppercase;
        }

        /* Metadata 2 Kolom */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 10px;
        }
        .meta-table td {
            vertical-align: top;
            padding: 2px 0;
        }

        /* Tabel Rincian */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .info-table td {
            padding: 6px 4px;
            vertical-align: top;
            border-bottom: 1px dashed #999999;
        }
        .info-table td.label {
            width: 28%;
            font-weight: bold;
            color: #111111;
        }
        .info-table td.colon {
            width: 3%;
            text-align: center;
        }

        /* Kotak Nominal Monokrom */
        .amount-box {
            border: 1.5px solid #111111;
            background-color: #f3f4f6;
            padding: 12px 16px;
            margin: 18px 0 24px 0;
            width: 100%;
            box-sizing: border-box;
        }
        .amount-label {
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #333333;
            margin-bottom: 2px;
        }
        .amount-value {
            font-size: 18px;
            font-weight: bold;
            color: #000000;
        }

        /* Blok Tanda Tangan */
        .signatures {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }
        .signatures td {
            text-align: center;
            width: 33.33%;
            font-size: 10px;
            vertical-align: top;
            padding: 0 8px;
        }
        .sign-line {
            border-bottom: 1px solid #111111;
            margin: 52px auto 4px auto;
            width: 82%;
        }
        .sign-role {
            font-size: 8.5px;
            color: #444444;
        }

        .footer-note {
            margin-top: 16px;
            font-size: 8px;
            color: #666666;
            text-align: right;
        }

        /* Lampiran */
        .page-break { page-break-before: always; }
        .attachment-header {
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            border-bottom: 1.5px solid #111111;
            padding-bottom: 6px;
            margin-bottom: 14px;
        }
        .attachment-item {
            margin-bottom: 20px;
            page-break-inside: avoid;
        }
        .attachment-meta {
            font-size: 9.5px;
            font-weight: bold;
            margin-bottom: 6px;
            color: #222222;
        }
        .attachment-img {
            max-width: 100%;
            max-height: 680px;
            border: 1px solid #666666;
            padding: 4px;
        }
        .attachment-box {
            border: 1px solid #666666;
            background-color: #f9fafb;
            padding: 10px 12px;
            font-size: 9px;
            color: #111111;
        }
    </style>
</head>
<body>

    <div class="voucher-box">
        <div class="watermark">PAID</div>

        {{-- HEADER PERUSAHAAN --}}
        <table class="header-table">
            <tr>
                <td style="width: 58%;">
                    <div class="company-name">{{ $companyName ?? 'PERUSAHAAN INTERNAL' }}</div>
                    <div class="company-sub">{{ $companyAddress ?? 'Finance & Accounting Department' }}</div>
                </td>
                <td style="width: 42%;">
                    <div class="doc-title">BUKTI PENGELUARAN KAS</div>
                    <div class="doc-subtitle">Payment Voucher &bull; {{ $docType ?? 'PO' }}</div>
                </td>
            </tr>
        </table>

        {{-- META 2 KOLOM --}}
        <table class="meta-table">
            <tr>
                <td style="width: 55%;">
                    <strong>Dibayarkan Kepada:</strong><br>
                    <span style="font-size: 11.5px; font-weight: bold;">{{ $payeeName ?? '-' }}</span>
                </td>
                <td style="width: 45%; text-align: right;">
                    <strong>No. Voucher:</strong> {{ $payment->payment_number }}<br>
                    <strong>Tanggal Bayar:</strong> {{ \Carbon\Carbon::parse($payment->payment_date)->format('d F Y') }}<br>
                    <strong>Ref. Tagihan:</strong> {{ $refNumber ?? '-' }}
                </td>
            </tr>
        </table>

        {{-- RINCIAN PEMBAYARAN --}}
        <table class="info-table">
            <tr>
                <td class="label">Metode Pembayaran</td>
                <td class="colon">:</td>
                <td>{{ strtoupper($paymentMethodName ?? '-') }}</td>
            </tr>
            @if(!empty($bankName) || !empty($referenceNumber))
            <tr>
                <td class="label">Bank / No. Referensi</td>
                <td class="colon">:</td>
                <td>{{ $bankName ?? '-' }} @if(!empty($referenceNumber)) (Ref: {{ $referenceNumber }}) @endif</td>
            </tr>
            @endif
            <tr>
                <td class="label">Guna Pembayaran</td>
                <td class="colon">:</td>
                <td>{{ $description ?? '-' }}</td>
            </tr>
            @if(!empty($notes))
            <tr>
                <td class="label">Catatan Finance</td>
                <td class="colon">:</td>
                <td>{{ $notes }}</td>
            </tr>
            @endif
            @if(isset($remainingBalance))
            <tr>
                <td class="label">Sisa Hutang Tagihan</td>
                <td class="colon">:</td>
                <td>
                    <strong>{{ $currency }} {{ number_format($remainingBalance, 0, ',', '.') }}</strong>
                    ({{ $remainingBalance > 0 ? 'BELUM LUNAS' : 'LUNAS' }})
                </td>
            </tr>
            @endif
        </table>

        {{-- NOMINAL --}}
        <div class="amount-box">
            <div class="amount-label">Sejumlah Uang</div>
            <div class="amount-value"># {{ $currency }} {{ number_format($amount, 0, ',', '.') }} #</div>
        </div>

        {{-- TANDA TANGAN 3 KOLOM --}}
        <table class="signatures">
            <tr>
                <td>
                    Disiapkan Oleh,
                    <div class="sign-line"></div>
                    <div class="sign-role">Finance / Treasury</div>
                </td>
                <td>
                    Diperiksa &amp; Disetujui Oleh,
                    <div class="sign-line"></div>
                    <div class="sign-role">Finance Manager</div>
                </td>
                <td>
                    Diterima Oleh,
                    <div class="sign-line"></div>
                    <div class="sign-role">{{ $payeeName ?? 'Penerima / Vendor' }}</div>
                </td>
            </tr>
        </table>

        <div class="footer-note">
            Dicetak oleh: {{ auth()->user()->name ?? 'System' }} | {{ now()->format('d/m/Y H:i') }} WIB
        </div>
    </div>

    {{-- LAMPIRAN (JIKA ADA) --}}
    @if(!empty($withAttachments) && isset($payment->attachments) && $payment->attachments->count() > 0)
        <div class="page-break">
            <div class="attachment-header">
                Lampiran Bukti Pembayaran &mdash; {{ $payment->payment_number }}
            </div>

            @foreach($payment->attachments as $index => $attachment)
                @php
                    $ext        = strtolower(pathinfo($attachment->file_path, PATHINFO_EXTENSION));
                    $statusInfo = $attachmentStatus[$attachment->id] ?? null;
                @endphp

                @if(in_array($ext, ['jpg', 'jpeg', 'png']))
                    @php
                        $imagePath = storage_path('app/public/' . ltrim($attachment->file_path, '/'));
                        if (!file_exists($imagePath)) {
                            $imagePath = public_path('storage/' . ltrim($attachment->file_path, '/'));
                        }
                        $imageData = file_exists($imagePath)
                            ? 'data:' . (mime_content_type($imagePath) ?: 'image/' . $ext) . ';base64,' . base64_encode(file_get_contents($imagePath))
                            : '';
                    @endphp
                    <div class="attachment-item" style="text-align: center;">
                        <div class="attachment-meta" style="text-align: left;">#{{ $index + 1 }} &mdash; {{ $attachment->file_name ?? basename($attachment->file_path) }}</div>
                        @if($imageData)
                            <img src="{{ $imageData }}" class="attachment-img" alt="Lampiran">
                        @else
                            <div class="attachment-box" style="text-align: left;">[Berkas gambar tidak ditemukan di server]</div>
                        @endif
                    </div>
                @else
                    <div class="attachment-item">
                        <div class="attachment-box">
                            <strong>#{{ $index + 1 }} &mdash; {{ $attachment->file_name ?? basename($attachment->file_path) }}</strong><br>
                            <em>{{ $statusInfo['message'] ?? 'Dokumen PDF digabungkan pada halaman berikutnya.' }}</em>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif


    {{-- NOMOR HALAMAN OTOMATIS (DOMPDF) --}}
    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("Helvetica", "normal");
            $size = 7.5;
            $text = "Halaman {PAGE_NUM} dari {PAGE_COUNT}";
            $width = $fontMetrics->getTextWidth("Halaman 00 dari 00", $font, $size);
            $x = $pdf->get_width() - $width - 36;
            $y = $pdf->get_height() - 28;
            $pdf->page_text($x, $y, $text, $font, $size, [0.33, 0.33, 0.33]);
        }
    </script>

</body>
</html>