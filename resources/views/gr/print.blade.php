<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Goods Receipt Note - {{ $gr->gr_number }}</title>
    <style>
        /* Pengaturan Margin Kertas & Footer */
        @page { margin: 40px 50px 70px 50px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 10pt; line-height: 1.4; color: #000; }

        .header-table { width: 100%; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 20px; }
        .header-table td { vertical-align: top; }
        .company-name { font-size: 14pt; font-weight: bold; text-transform: uppercase; margin: 0 0 5px 0; }
        .company-address { font-size: 8.5pt; color: #555; }
        .doc-title { font-size: 14pt; font-weight: bold; text-align: right; text-transform: uppercase; color: #000; margin: 0 0 5px 0; letter-spacing: 1px; }
        .doc-number { font-size: 11pt; font-weight: bold; text-align: right; }

        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 9pt; }
        .info-table td { vertical-align: top; padding: 4px 0; }
        .info-table .label { width: 18%; color: #555; }
        .info-table .colon { width: 2%; }
        .info-table .val { width: 30%; font-weight: bold; }

        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .data-table th, .data-table td { border: 1px solid #000; padding: 6px; font-size: 8.5pt; vertical-align: top; }
        .data-table th { background-color: #f0f0f0; text-align: center; text-transform: uppercase; }

        .signature-table { width: 100%; margin-top: 40px; text-align: center; page-break-inside: avoid; }
        .signature-table td { width: 33.33%; vertical-align: bottom; }
        .sign-space { height: 70px; }
        .sign-name { font-weight: bold; text-decoration: underline; text-transform: uppercase; }
        .sign-title { font-size: 8.5pt; color: #555; }

        /* Footer Abadi */
        footer {
            position: fixed; bottom: -40px; left: 0px; right: 0px; height: 30px;
            border-top: 1px solid #888; text-align: right; font-size: 8pt; color: #555;
            padding-top: 5px; font-style: italic;
        }
        .pagenum:before { content: "Halaman " counter(page); }

        .sn-list { margin: 4px 0 0 15px; padding: 0; font-family: monospace; font-size: 7.5pt; }
        .sn-list li { margin-bottom: 2px; }

        /* FITUR PEMISAH HALAMAN (PAGE BREAK) */
        .page-break { page-break-after: always; }
    </style>
</head>
<body>
    @php
        $po = $gr->purchaseOrder;
        $vendorName = $po?->vendor?->name ?? '-';
        $vendorSubName = trim((string) ($po?->vendor_sub_name ?? ''));
        $fullVendorDisplay = $vendorSubName !== '' ? "{$vendorName} - {$vendorSubName}" : $vendorName;

        $namaPenerima = $gr->receiver_name_display
            ?? $gr->receiver?->name
            ?? ($gr->received_by ? \Illuminate\Support\Facades\DB::table('users')->where('id', $gr->received_by)->value('name') : null)
            ?? '-';

        $rawReceiptDate = $gr->received_date ?? $gr->receipt_date ?? $gr->created_at;
    @endphp

    <footer>
        Dokumen GR: {{ $gr->gr_number }} &nbsp; | &nbsp; Dicetak pada: {{ date('d-m-Y H:i') }} &nbsp; | &nbsp; <span class="pagenum"></span>
    </footer>

    {{-- LOOPING PER GUDANG --}}
    @foreach($groupedItems as $warehouseName => $items)

    <div class="page-container">
        <table class="header-table">
            <tr>
                <td width="60%">
                    <h2 class="company-name">{{ $po?->company?->name ?? 'PERUSAHAAN' }}</h2>
                    <div class="company-address">{{ $po?->company?->address ?? 'Alamat perusahaan belum diatur' }}</div>
                </td>
                <td width="40%" style="text-align: right;">
                    <h2 class="doc-title">GOODS RECEIPT NOTE</h2>
                    <div class="doc-number">No: {{ $gr->gr_number }}</div>
                    @if(count($groupedItems) > 1)
                    <div style="margin-top: 5px; font-size: 9pt; color: #d9534f; font-weight: bold;">[ DISTRIBUSI : {{ strtoupper($warehouseName) }} ]</div>
                    @endif
                </td>
            </tr>
        </table>

        <table class="info-table">
            <tr>
                <td class="label">No. Surat Jalan</td><td class="colon">:</td><td class="val">{{ $gr->delivery_note_number ?? '-' }}</td>
                <td class="label">Vendor Pengirim</td><td class="colon">:</td><td class="val">{{ $fullVendorDisplay }}</td>
            </tr>
            <tr>
                <td class="label">Referensi PO</td><td class="colon">:</td><td class="val">{{ $po?->po_number ?? '-' }}</td>
                <td class="label">Diterima Oleh</td><td class="colon">:</td><td class="val">{{ $namaPenerima }}</td>
            </tr>
            <tr>
                <td class="label">Tanggal Terima</td><td class="colon">:</td><td class="val">{{ \Carbon\Carbon::parse($rawReceiptDate)->translatedFormat('d F Y') }}</td>
                <td class="label">Gudang Penerima</td><td class="colon">:</td><td class="val" style="color: #0056b3;">{{ $warehouseName }}</td>
            </tr>
            <tr>
                <td class="label">Catatan</td><td class="colon">:</td>
                <td colspan="4" style="font-weight: normal; font-style: italic;">{{ $gr->notes ?? '-' }}</td>
            </tr>
        </table>

        <table class="data-table">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="30%">Nama Barang & Kode</th>
                    <th width="8%">Pesan</th>
                    <th width="10%">Datang</th>
                    <th width="8%">Retur</th>
                    <th width="12%">Kondisi</th>
                    <th width="27%">Keterangan / S/N</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $idx => $item)
                @php
                    $isAsset = optional($item->item)->is_asset;
                    $qtyReturned = (float) ($item->qty_returned ?? 0);

                    $poItem = $item->purchaseOrderItem;
                    $masterItem = $item->item;

                    // Format 1 Baris: Nama Master - Nama Alternatif
                    $masterName = trim((string) ($masterItem?->name ?? ''));
                    $customName = trim((string) ($poItem?->item_name ?? ''));
                    $remarkName = trim((string) ($poItem?->remark ?? ''));

                    $altName = '';
                    if ($customName !== '' && strcasecmp($customName, $masterName) !== 0) {
                        $altName = $customName;
                    } elseif ($remarkName !== '' && $remarkName !== '-' && strcasecmp($remarkName, $masterName) !== 0) {
                        $altName = $remarkName;
                    }

                    if ($masterName !== '' && $altName !== '') {
                        $fullItemTitle = $masterName . ' - ' . $altName;
                    } elseif ($masterName !== '') {
                        $fullItemTitle = $masterName;
                    } else {
                        $fullItemTitle = $altName !== '' ? $altName : '-';
                    }

                    $baseUomName = optional($masterItem->uom)->name ?? 'PCS';
                    $poUomName = $item->clean_po_uom_name ?? $baseUomName;
                    $uomDatang = $item->clean_uom_name ?? $item->uom ?? $poUomName;

                    $rawDesc = $poItem?->description ?? '';
                    $cleanDesc = strip_tags(str_replace(['</li>', '</p>', '<br>', '<br/>'], [', ', ' ', ' ', ' '], $rawDesc));
                    $cleanDesc = str_replace('&nbsp;', ' ', $cleanDesc);
                    $cleanDesc = rtrim(trim($cleanDesc), ',');

                    $snList = $item->sn_list ?? $item->registered_sns ?? [];
                @endphp
                <tr style="{{ $qtyReturned > 0 ? 'background-color: #fafafa;' : '' }}">
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>
                        <strong style="text-transform: uppercase;">{{ $fullItemTitle }}</strong><br>
                        <span style="font-size: 7.5pt; color: #444;">{{ $masterItem?->code ?? '-' }}</span>
                        @if($isAsset) <span style="font-size: 7.5pt; font-weight: bold; color: #000;">[ASET]</span> @endif
                        @if($cleanDesc && $cleanDesc !== '-' && strcasecmp($cleanDesc, $masterName) !== 0)
                            <div style="font-size: 7.5pt; color: #555; margin-top: 3px;">Spec: {{ \Illuminate\Support\Str::limit($cleanDesc, 100) }}</div>
                        @endif
                        @if($remarkName !== '' && $remarkName !== '-' && strcasecmp($remarkName, $altName) !== 0)
                            <div style="font-size: 7.5pt; color: #333; margin-top: 2px;">Remark: {{ $remarkName }}</div>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        <strong>{{ (float)($item->purchaseOrderItem?->qty_ordered ?? 0) }}</strong><br>
                        <span style="font-size: 7pt; color: #555;">{{ strtoupper($poUomName) }}</span>
                    </td>
                    <td style="text-align: center;">
                        <strong>{{ (float)$item->qty_received }}</strong><br>
                        <span style="font-size: 7pt; color: #555;">{{ strtoupper($uomDatang) }}</span>
                    </td>
                    <td style="text-align: center;">
                        @if($qtyReturned > 0)
                            <strong style="color: red;">{{ $qtyReturned }}</strong>
                        @else
                            -
                        @endif
                    </td>
                    <td style="text-align: center;">{{ $item->condition?->name ?? '-' }}</td>
                    <td>
                        @if(trim(strip_tags($item->notes)))
                            <div style="font-style: italic; margin-bottom: 4px;">{{ trim(strip_tags($item->notes)) }}</div>
                        @endif

                        @if(!empty($snList) && count($snList) > 0)
                            <div style="background-color: #f9f9f9; padding: 4px; border: 1px solid #eee;">
                                <strong>SN Terdaftar ({{ count($snList) }} Unit):</strong>
                                <ul class="sn-list">
                                    @foreach($snList as $sn)
                                        <li>{{ $sn }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <table class="signature-table">
            <tr>
                <td>
                    <div class="sign-title">Diserahkan Oleh (Vendor/Kurir),</div>
                    <div class="sign-space"></div>
                    <div class="sign-name">___________________________</div>
                </td>
                <td>
                    <div class="sign-title">Diketahui Oleh (Purchasing/QC),</div>
                    <div class="sign-space"></div>
                    <div class="sign-name">___________________________</div>
                </td>
                <td>
                    <div class="sign-title">Diterima Oleh (Gudang),</div>
                    <div class="sign-space"></div>
                    <div class="sign-name">{{ $namaPenerima }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- JIKA BUKAN GUDANG TERAKHIR, POTONG HALAMAN DI SINI --}}
    @if(!$loop->last)
        <div class="page-break"></div>
    @endif

    @endforeach

</body>
</html>
