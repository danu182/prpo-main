<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Hasil Import Aset Tetap - {{ $batch->batch_number ?? $batch->batch_id }}</title>
    <style>
        @page { margin: 26px 32px 44px 32px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 8.8pt; line-height: 1.38; color: #111; }
        .header { text-align: center; border-bottom: 1.5px solid #000; padding-bottom: 6px; margin-bottom: 10px; }
        .header h2 { margin: 0; font-size: 13pt; text-transform: uppercase; text-decoration: underline; letter-spacing: 0.5px; font-weight: bold; }
        .header p { margin: 3px 0 0 0; font-size: 9pt; color: #333; }

        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta-table td { vertical-align: top; padding: 2px 4px; font-size: 8.8pt; }

        .table-asset { width: 100%; border-collapse: collapse; margin-top: 6px; margin-bottom: 10px; page-break-inside: auto; }
        .table-asset th, .table-asset td { border: 1px solid #333; padding: 4px 6px; vertical-align: top; font-size: 8pt; }
        .table-asset th { background-color: #f1f5f9; font-weight: bold; text-align: center; color: #0f172a; }
        .table-asset tr { page-break-inside: avoid; page-break-after: auto; }

        .item-spec { font-size: 7.2pt; color: #475569; margin-top: 2px; line-height: 1.25; }
        .summary-box { width: 42%; margin-left: auto; border-collapse: collapse; margin-bottom: 12px; page-break-inside: avoid; }
        .summary-box th, .summary-box td { border: 1px solid #333; padding: 4px 8px; font-size: 8.2pt; }
        .summary-box th { background-color: #f1f5f9; text-align: left; }

        .signature-section { margin-top: 12px; page-break-inside: avoid; }
        .signature-box { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .signature-box td { text-align: center; vertical-align: top; padding: 4px 6px; font-size: 8.5pt; }
        .signature-space { height: 48px; position: relative; text-align: center; }
        .signature-img { max-height: 44px; max-width: 125px; object-fit: contain; margin-top: 2px; }
        .signature-name { text-decoration: underline; font-weight: bold; }

        footer {
            position: fixed;
            bottom: -28px;
            left: 0px;
            right: 0px;
            height: 22px;
            border-top: 1px solid #94a3b8;
            font-size: 7.3pt;
            color: #475569;
            padding-top: 5px;
            font-style: italic;
        }
    </style>
</head>
<body>

    @php
        $batchCode   = $batch->batch_number ?? $batch->batch_id ?? '-';
        $statusLabel = strtoupper($batch->status ?? 'APPROVED');
        if ($statusLabel === 'APPROVED') $statusLabel = 'DISETUJUI (APPROVED)';
        elseif ($statusLabel === 'WAITING_APPROVAL') $statusLabel = 'MENUNGGU APPROVAL';
        elseif ($statusLabel === 'REJECTED') $statusLabel = 'DITOLAK';

        // Kumpulkan semua penanda tangan dengan peran masing-masing
        $signerEntries = collect();

        if (!empty($creator)) {
            $signerEntries->push([
                'header' => 'DIBUAT / DIUPLOAD OLEH,',
                'role'   => 'PEMBUAT LAPORAN',
                'user'   => $creator,
            ]);
        }

        if (!empty($verifier)) {
            $signerEntries->push([
                'header' => 'DIPERIKSA / DIVERIFIKASI,',
                'role'   => 'PEMERIKSA',
                'user'   => $verifier,
            ]);
        }

        foreach (($approvers ?? collect()) as $appUser) {
            $signerEntries->push([
                'header' => 'MENGETAHUI / MENYETUJUI,',
                'role'   => 'MENGETAHUI',
                'user'   => $appUser,
            ]);
        }

        // Hitung rekap total per mata uang
        $totalsByCurrency = [];
        foreach ($assets as $a) {
            $cCode = strtoupper(optional($a->currency)->code ?? 'IDR');
            $cSym  = optional($a->currency)->symbol ?? ($cCode === 'IDR' ? 'Rp' : $cCode);
            if (!isset($totalsByCurrency[$cCode])) {
                $totalsByCurrency[$cCode] = [
                    'symbol'   => $cSym,
                    'dec'      => ($cCode === 'IDR') ? 0 : 2,
                    'count'    => 0,
                    'purchase' => 0,
                    'nbv'      => 0,
                ];
            }
            $totalsByCurrency[$cCode]['count']    += 1;
            $totalsByCurrency[$cCode]['purchase'] += (float) ($a->purchase_price ?? 0);
            $totalsByCurrency[$cCode]['nbv']      += (float) ($a->net_book_value ?? $a->purchase_price ?? 0);
        }
    @endphp

    <footer>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="text-align: left; padding: 0; vertical-align: top;">
                    Dicetak otomatis oleh sistem pada {{ \Carbon\Carbon::now()->translatedFormat('d F Y H:i:s') }} WIB
                </td>
                <td style="text-align: right; padding: 0; padding-right: 92px; vertical-align: top;">
                    Laporan Import Aset: {{ $batchCode }} &nbsp;|&nbsp;
                </td>
            </tr>
        </table>
    </footer>

    <div class="header">
        <h2>BERITA ACARA &amp; LAPORAN HASIL IMPORT ASET TETAP</h2>
        <p>Nomor Batch Referensi: <strong>{{ $batchCode }}</strong></p>
    </div>

    <table class="meta-table">
        <tr>
            <td width="16%"><strong>Waktu Upload</strong></td>
            <td width="2%">:</td>
            <td width="34%">{{ $batch->created_at ? $batch->created_at->translatedFormat('d F Y, H:i') . ' WIB' : '-' }}</td>
            <td width="16%"><strong>Status Batch</strong></td>
            <td width="2%">:</td>
            <td width="30%"><strong>{{ $statusLabel }}</strong></td>
        </tr>
        <tr>
            <td><strong>Diupload Oleh</strong></td>
            <td>:</td>
            <td>{{ optional($batch->user)->name ?? 'Sistem' }}</td>
            <td><strong>Total Unit Aset</strong></td>
            <td>:</td>
            <td><strong>{{ $assets->count() }} Unit Aset</strong></td>
        </tr>
    </table>

    <table class="table-asset">
        <thead>
            <tr>
                <th width="4%">No</th>
                <th width="14%">No. Aset &amp; Label FA</th>
                <th width="24%">Nama Barang, Varian &amp; Spesifikasi</th>
                <th width="11%">Serial Number</th>
                <th width="15%">Perusahaan (PT)</th>
                <th width="13%">Lokasi / Pemegang</th>
                <th width="8%">Tgl Perolehan</th>
                <th width="11%">Harga &amp; Nilai Buku</th>
            </tr>
        </thead>
        <tbody>
            @foreach($assets as $idx => $itemAsset)
                @php
                    $rawSpek        = $itemAsset->spesifikasi_detail ?: optional($itemAsset->item)->specification;
                    $cleanSpek      = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) $rawSpek))));
                    $masterItemCode = optional($itemAsset->item)->code;
                    $masterItemName = optional($itemAsset->item)->name;

                    $currCode   = strtoupper(optional($itemAsset->currency)->code ?? 'IDR');
                    $currSymbol = optional($itemAsset->currency)->symbol ?? ($currCode === 'IDR' ? 'Rp' : $currCode);
                    $currDec    = ($currCode === 'IDR') ? 0 : 2;
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $itemAsset->asset_number ?? '-' }}</strong>
                        @if(!empty($itemAsset->accounting_asset_number))
                            <br><span style="font-size: 7.3pt; color: #334155;">FA: {{ $itemAsset->accounting_asset_number }}</span>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $itemAsset->name ?? $masterItemName ?? '-' }}</strong>
                        @if(!empty($itemAsset->item_alias_name))
                            <div style="font-size: 7.3pt; color: #0369a1; margin-top: 1px;">
                                Varian: {{ $itemAsset->item_alias_name }}
                            </div>
                        @endif
                        @if($masterItemCode || $masterItemName)
                            <div style="font-size: 7.2pt; color: #475569; margin-top: 1px;">
                                Master: {{ $masterItemCode ? '[' . $masterItemCode . '] ' : '' }}{{ $masterItemName }}
                            </div>
                        @endif
                        @if(!empty($cleanSpek) && strtolower($cleanSpek) !== 'item dibuat otomatis dari import aset')
                            <div class="item-spec">Spek: {{ \Illuminate\Support\Str::limit($cleanSpek, 110) }}</div>
                        @endif
                    </td>
                    <td style="text-align: center;">{{ $itemAsset->serial_number ?: '-' }}</td>
                    <td>{{ optional($itemAsset->company)->name ?? '-' }}</td>
                    <td>
                        @if($itemAsset->assigned_to && $itemAsset->assignee)
                            <strong>{{ $itemAsset->assignee->name }}</strong>
                            <div style="font-size: 7.2pt; color: #475569;">{{ optional($itemAsset->assignee->department)->name ?? 'In Use' }}</div>
                        @else
                            <strong>{{ optional($itemAsset->warehouse)->name ?? 'Gudang' }}</strong>
                            <div style="font-size: 7.2pt; color: #15803d;">Available (Gudang)</div>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        {{ $itemAsset->acquisition_date ? \Carbon\Carbon::parse($itemAsset->acquisition_date)->format('d/m/Y') : '-' }}
                    </td>
                    <td style="text-align: right;">
                        <div style="font-size: 7.2pt; color: #475569;">Beli:</div>
                        <strong>{{ $currSymbol }} {{ number_format($itemAsset->purchase_price ?? 0, $currDec, ',', '.') }}</strong>
                        <div style="font-size: 7.2pt; color: #b91c1c; margin-top: 2px;">Buku:</div>
                        <span style="color: #b91c1c; font-weight: bold;">{{ $currSymbol }} {{ number_format($itemAsset->net_book_value ?? $itemAsset->purchase_price ?? 0, $currDec, ',', '.') }}</span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- REKAPITULASI TOTAL NILAI PER MATA UANG --}}
    <table class="summary-box">
        <thead>
            <tr>
                <th>Mata Uang</th>
                <th style="text-align: center;">Jumlah Unit</th>
                <th style="text-align: right;">Total Harga Perolehan</th>
                <th style="text-align: right;">Total Nilai Buku</th>
            </tr>
        </thead>
        <tbody>
            @foreach($totalsByCurrency as $cCode => $sum)
                <tr>
                    <td><strong>{{ $cCode }}</strong></td>
                    <td style="text-align: center;">{{ $sum['count'] }} Unit</td>
                    <td style="text-align: right;"><strong>{{ $sum['symbol'] }} {{ number_format($sum['purchase'], $sum['dec'], ',', '.') }}</strong></td>
                    <td style="text-align: right; color: #b91c1c;"><strong>{{ $sum['symbol'] }} {{ number_format($sum['nbv'], $sum['dec'], ',', '.') }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="font-size: 8.3pt; margin: 4px 0 10px 0;">
        Demikian Berita Acara &amp; Laporan Hasil Import Aset Tetap ini dibuat dengan sebenar-benarnya sesuai data yang diunggah ke sistem untuk digunakan sebagai arsip pertanggungjawaban dan audit aset perusahaan.
    </p>

    {{-- BLOK TANDA TANGAN DINAMIS (4 KOLOM PER BARIS DI LANDSCAPE AGAR MUAT BANYAK PENANDA TANGAN) --}}
    @if($signerEntries->count() > 0)
        <div class="signature-section">
            @foreach($signerEntries->chunk(4) as $rowIndex => $signerRow)
                <table class="signature-box" style="margin-top: {{ $rowIndex > 0 ? '12px' : '0' }};">
                    <tr>
                        @foreach($signerRow as $entry)
                            @php
                                $signer     = $entry['user'];
                                $rawSigPath = $signer->signature_path
                                    ?? $signer->signature
                                    ?? $signer->digital_signature
                                    ?? $signer->ttd
                                    ?? null;

                                $sigBase64 = null;

                                if (($signatureMode ?? 'digital') === 'digital' && !empty($rawSigPath)) {
                                    if (str_starts_with($rawSigPath, 'data:image')) {
                                        $sigBase64 = $rawSigPath;
                                    } else {
                                        $cleanPath = ltrim(str_replace(['storage/', 'public/'], '', $rawSigPath), '/');
                                        foreach ([
                                            storage_path('app/public/' . $cleanPath),
                                            public_path('storage/' . $cleanPath),
                                            public_path(ltrim($rawSigPath, '/')),
                                            storage_path('app/' . ltrim($rawSigPath, '/')),
                                        ] as $path) {
                                            if (file_exists($path) && is_file($path)) {
                                                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
                                                if ($ext === 'jpg') $ext = 'jpeg';
                                                $sigBase64 = 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($path));
                                                break;
                                            }
                                        }
                                    }
                                }
                            @endphp
                            <td style="width: {{ 100 / $signerRow->count() }}%;">
                                <div style="min-height: 24px;">
                                    {{ $entry['header'] }}<br>
                                    <span style="font-size: 7.6pt; color: #334155;">{{ $entry['role'] }}</span>
                                </div>
                                <div class="signature-space">
                                    @if($sigBase64)
                                        <img src="{{ $sigBase64 }}" alt="TTD {{ $signer->name }}" class="signature-img">
                                    @endif
                                </div>
                                <div class="signature-name">{{ $signer->name }}</div>
                                <div style="font-size: 7.6pt; color: #334155;">
                                    {{ $signer->job_title ?? 'Karyawan' }}
                                    @if(isset($signer->department) && optional($signer->department)->name)
                                        - {{ $signer->department->name }}
                                    @endif
                                </div>
                            </td>
                        @endforeach
                    </tr>
                </table>
            @endforeach
        </div>
    @endif

    <script type="text/php">
        if (isset($pdf)) {
            $text  = "Halaman {PAGE_NUM} dari {PAGE_COUNT}";
            $font  = $fontMetrics->get_font("Helvetica", "italic");
            $size  = 7.3;
            $color = array(0.28, 0.33, 0.41);
            $width = $fontMetrics->get_text_width("Halaman 1 dari 8", $font, $size);

            $x = $pdf->get_width() - $width - 32;
            $y = $pdf->get_height() - 27;

            $pdf->page_text($x, $y, $text, $font, $size, $color);
        }
    </script>

</body>
</html>