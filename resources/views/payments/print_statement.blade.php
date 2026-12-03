<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Statement of Account - {{ $bill->bill_number }}</title>
    <style>
        @page {
            margin: 28px 32px;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 9pt;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }

        /* Header Dokumen */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #0d6efd;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .header-table td {
            vertical-align: top;
            padding-bottom: 12px;
        }
        .company-name {
            font-size: 15pt;
            font-weight: 800;
            color: #0d6efd;
            text-transform: uppercase;
            margin: 0;
            letter-spacing: 0.3px;
        }
        .company-dept {
            margin: 3px 0 0 0;
            color: #64748b;
            font-size: 8.5pt;
        }
        .doc-title {
            font-size: 15pt;
            font-weight: 800;
            text-align: right;
            color: #0f172a;
            text-transform: uppercase;
            margin: 0;
            letter-spacing: 0.8px;
        }
        .doc-subtitle {
            text-align: right;
            font-size: 8pt;
            color: #64748b;
            margin-top: 3px;
        }
        .period-pill {
            display: inline-block;
            margin-top: 5px;
            padding: 2px 8px;
            background-color: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            font-size: 7.5pt;
            font-weight: bold;
        }

        /* Kartu Informasi 2 Kolom (Tanpa Border Bertumpuk) */
        .info-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 20px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }
        .info-grid > tbody > tr > td {
            vertical-align: top;
            padding: 12px 14px;
        }
        .info-left {
            width: 50%;
            background-color: #f8fafc;
            border-right: 1px solid #cbd5e1;
        }
        .info-right {
            width: 50%;
            background-color: #ffffff;
        }
        .section-label {
            font-size: 7.5pt;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            margin-bottom: 6px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
        }
        .vendor-name {
            font-size: 11.5pt;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 3px;
        }
        .vendor-sub {
            font-size: 8.5pt;
            color: #475569;
        }

        /* Tabel Bersarang Tanpa Border */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
        }
        .meta-table td {
            border: none !important;
            padding: 2.5px 0;
            font-size: 8.5pt;
            vertical-align: middle;
        }
        .meta-key {
            width: 36%;
            color: #64748b;
        }
        .meta-val {
            width: 64%;
            color: #0f172a;
        }
        .nowrap {
            white-space: nowrap;
        }

        /* Badge Status */
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #ffffff;
        }
        .badge-paid { background-color: #16a34a; }
        .badge-partial { background-color: #d97706; }
        .badge-other { background-color: #475569; }

        /* Tabel Transaksi Pembayaran */
        .main-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .main-table th {
            background-color: #0d6efd;
            color: #ffffff;
            padding: 9px 8px;
            text-align: left;
            font-size: 7.8pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border: 1px solid #0d6efd;
        }
        .main-table td {
            padding: 9px 8px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 8.5pt;
            vertical-align: top;
        }
        .main-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }

        .ref-sub {
            display: block;
            font-size: 7.5pt;
            color: #64748b;
            margin-top: 2px;
        }
        .bank-tag {
            display: inline-block;
            margin-top: 3px;
            padding: 1px 6px;
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            font-size: 7.2pt;
            color: #334155;
        }

        /* Kotak Ringkasan Kalkulasi */
        .summary-section {
            width: 100%;
            margin-top: 10px;
            clear: both;
        }
        .summary-note {
            float: left;
            width: 48%;
            font-size: 7.8pt;
            color: #64748b;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
        }
        .summary-box {
            float: right;
            width: 47%;
            border-collapse: collapse;
            border: 1px solid #cbd5e1;
        }
        .summary-box td {
            padding: 7px 10px;
            font-size: 9pt;
        }
        .summary-box .row-border {
            border-bottom: 1px solid #e2e8f0;
        }
        .summary-box .total-row {
            background-color: #eff6ff;
            font-weight: bold;
            font-size: 9.5pt;
            color: #1e3a8a;
            border-top: 1.5px solid #0d6efd;
            border-bottom: 1.5px solid #0d6efd;
        }
        .summary-box .balance-due {
            font-weight: bold;
            font-size: 10.5pt;
            color: #dc2626;
            background-color: #fef2f2;
        }
        .summary-box .balance-zero {
            font-weight: bold;
            font-size: 10.5pt;
            color: #15803d;
            background-color: #f0fdf4;
        }

        /* Area Tanda Tangan */
        .signature-table {
            width: 100%;
            margin-top: 55px;
            text-align: center;
            table-layout: fixed;
            clear: both;
        }
        .signature-table td {
            width: 33.33%;
            vertical-align: bottom;
            padding: 0 10px;
        }
        .sign-title {
            margin: 0;
            font-weight: bold;
            font-size: 8.5pt;
            color: #475569;
        }
        .sign-line {
            border-top: 1px solid #334155;
            width: 75%;
            margin: 65px auto 0 auto;
            padding-top: 5px;
            font-weight: bold;
            font-size: 9pt;
            color: #0f172a;
        }
        .sign-role {
            font-size: 7.8pt;
            color: #64748b;
            margin-top: 2px;
        }

        /* Footer Halaman */
        .footer-info {
            margin-top: 30px;
            padding-top: 8px;
            border-top: 1px dashed #cbd5e1;
            font-size: 7.5pt;
            color: #94a3b8;
            text-align: center;
        }
    </style>
</head>
<body>

    @php
        $statusSlug        = strtolower(optional($bill->status)->slug ?? 'unknown');
        $totalBilled       = (float) $bill->amount;
        $totalPaidAll      = (float) $bill->payments->sum('amount_paid');
        $totalPaidFiltered = (float) $payments->sum('amount_paid');
        $balance           = max(0, $totalBilled - $totalPaidAll);
        $isFiltered        = !empty($start_date) || !empty($end_date);
    @endphp

    {{-- HEADER --}}
    <table class="header-table">
        <tr>
            <td width="55%">
                <h1 class="company-name">{{ $bill->company->name ?? 'Perusahaan Internal' }}</h1>
                <p class="company-dept">Finance &amp; Accounting Department</p>
            </td>
            <td width="45%" style="text-align: right;">
                <h2 class="doc-title">STATEMENT OF ACCOUNT</h2>
                <div class="doc-subtitle">Dicetak pada: {{ now()->format('d M Y H:i') }} WIB</div>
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
                <div class="vendor-name">{{ $bill->vendor_name }}</div>
                <div class="vendor-sub">Perihal: {{ $bill->title ?? '-' }}</div>
                @if(!empty($bill->vendor_invoice_number))
                    <div class="vendor-sub" style="margin-top: 2px;">No. Invoice Vendor: <strong>{{ $bill->vendor_invoice_number }}</strong></div>
                @endif
            </td>
            <td class="info-right">
                <div class="section-label">Detail Dokumen Tagihan</div>
                <table class="meta-table">
                    <tr>
                        <td class="meta-key">No. Tagihan</td>
                        <td class="meta-val nowrap">: <strong>{{ $bill->bill_number }}</strong></td>
                    </tr>
                    <tr>
                        <td class="meta-key">Tgl. Tagihan</td>
                        <td class="meta-val">: {{ \Carbon\Carbon::parse($bill->invoice_date)->format('d M Y') }}</td>
                    </tr>
                    <tr>
                        <td class="meta-key">Jatuh Tempo</td>
                        <td class="meta-val">: {{ $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->format('d M Y') : '-' }}</td>
                    </tr>
                    <tr>
                        <td class="meta-key">Status Dokumen</td>
                        <td class="meta-val">:
                            @if($statusSlug === 'paid')
                                <span class="badge badge-paid">LUNAS</span>
                            @elseif($statusSlug === 'partial')
                                <span class="badge badge-partial">CICILAN</span>
                            @else
                                <span class="badge badge-other">{{ strtoupper(optional($bill->status)->name ?? 'PROSES') }}</span>
                            @endif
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
                <th width="18%" class="text-right">Nominal ({{ $bill->currency }})</th>
            </tr>
        </thead>
        <tbody>
            @forelse($payments as $index => $pay)
            @php
                $rawNote  = trim((string) ($pay->note ?? ''));
                $bankInfo = $pay->bank_name ?? null;
                $cleanNote = $rawNote;

                // Ekstrak "Bank: ..." jika tersimpan di kolom note
                if (!$bankInfo && str_contains($rawNote, 'Bank:')) {
                    $parts = explode('|', $rawNote);
                    $remainingNotes = [];
                    foreach ($parts as $p) {
                        $pTrim = trim($p);
                        if (str_starts_with($pTrim, 'Bank:')) {
                            $bankInfo = trim(substr($pTrim, 5));
                        } elseif ($pTrim !== '') {
                            $remainingNotes[] = $pTrim;
                        }
                    }
                    $cleanNote = implode(' | ', $remainingNotes);
                }
            @endphp
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td class="nowrap">{{ \Carbon\Carbon::parse($pay->payment_date)->format('d M Y') }}</td>
                <td>
                    <strong class="nowrap">{{ $pay->payment_number }}</strong>
                    @if(!empty($pay->transaction_reference))
                        <span class="ref-sub">Ref: {{ $pay->transaction_reference }}</span>
                    @endif
                </td>
                <td>
                    <div>{{ $pay->paymentMethod->name ?? '-' }}</div>
                    @if(!empty($bankInfo))
                        <span class="bank-tag">{{ $bankInfo }}</span>
                    @endif
                </td>
                <td style="font-size: 8pt; color: #475569; font-style: italic;">
                    {{ $cleanNote !== '' ? $cleanNote : '-' }}
                </td>
                <td class="text-right fw-bold nowrap">{{ number_format($pay->amount_paid, 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="text-center" style="padding: 22px; color: #94a3b8; font-style: italic;">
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
            Rekapitulasi ini merupakan bukti rincian pembayaran resmi yang tercatat pada sistem untuk nomor tagihan <strong>{{ $bill->bill_number }}</strong>.
        </div>

        <table class="summary-box">
            <tr class="row-border">
                <td style="color: #64748b;">Total Tagihan Awal</td>
                <td class="text-right fw-bold nowrap">{{ $bill->currency }} {{ number_format($totalBilled, 0, ',', '.') }}</td>
            </tr>
            @if($isFiltered)
            <tr class="row-border">
                <td style="color: #64748b;">Dibayar (Periode Terpilih)</td>
                <td class="text-right nowrap">{{ $bill->currency }} {{ number_format($totalPaidFiltered, 0, ',', '.') }}</td>
            </tr>
            @endif
            <tr class="total-row">
                <td>Total Telah Dibayar</td>
                <td class="text-right nowrap">{{ $bill->currency }} {{ number_format($totalPaidAll, 0, ',', '.') }}</td>
            </tr>
            <tr class="{{ $balance > 0 ? 'balance-due' : 'balance-zero' }}">
                <td>SISA HUTANG</td>
                <td class="text-right nowrap">{{ $bill->currency }} {{ number_format($balance, 0, ',', '.') }}</td>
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
        Dokumen ini dicetak secara otomatis oleh Sistem Procurement &amp; Finance &bull; {{ $bill->company->name ?? '' }}
    </div>

</body>
</html>