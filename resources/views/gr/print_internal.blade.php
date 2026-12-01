<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Goods Receipt Note - Internal</title>
    <style>
        @page { margin: 40px 50px 70px 50px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 10pt; line-height: 1.4; color: #000; }
        .header-table { width: 100%; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 20px; }
        .header-table td { vertical-align: top; }
        .company-name { font-size: 14pt; font-weight: bold; margin: 0 0 5px 0; }
        .doc-title { font-size: 14pt; font-weight: bold; text-align: right; margin: 0 0 5px 0; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 9pt; }
        .info-table td { vertical-align: top; padding: 4px 0; }
        .info-table .label { width: 18%; color: #555; }
        .info-table .colon { width: 2%; }
        .info-table .val { width: 30%; font-weight: bold; }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .data-table th, .data-table td { border: 1px solid #000; padding: 6px; font-size: 8.5pt; vertical-align: top; }
        .data-table th { background-color: #f0f0f0; text-align: center; }
        .signature-table { width: 100%; margin-top: 40px; text-align: center; page-break-inside: avoid; }
        .signature-table td { width: 50%; vertical-align: bottom; }
        .sign-space { height: 70px; }
        footer { position: fixed; bottom: -40px; left: 0; right: 0; height: 30px; border-top: 1px solid #888; text-align: right; font-size: 8pt; color: #555; padding-top: 5px; }
        .pagenum:before { content: "Halaman " counter(page); }

        /* PEMISAH HALAMAN (MEMECAH KERTAS PER GUDANG) */
        .page-break { page-break-after: always; }

        /* Style Khusus Serial Number PDF */
        .sn-box { margin-top: 8px; padding-top: 6px; border-top: 1px dashed #999; }
        .sn-title { font-size: 7.5pt; font-weight: bold; color: #000; margin-bottom: 4px; }
        .sn-item { display: inline-block; background-color: #f8f9fa; padding: 2px 5px; margin: 1px 2px 2px 0; border: 1px solid #ccc; border-radius: 3px; font-size: 7.5pt; color: #333; }
    </style>
</head>
<body>
    @php
        $po = $gr->purchaseOrder;
        $vendorName = $po?->vendor?->name ?? '-';
        $vendorSubName = trim((string) ($po?->vendor_sub_name ?? ''));
        $fullVendorDisplay = $vendorSubName !== '' ? "{$vendorName} - {$vendorSubName}" : $vendorName;

        $receiverDisplay = $gr->receiver_name_display
            ?? $gr->receiver?->name
            ?? ($gr->received_by ? \Illuminate\Support\Facades\DB::table('users')->where('id', $gr->received_by)->value('name') : null)
            ?? '-';

        $rawReceiptDate = $gr->received_date ?? $gr->receipt_date ?? $gr->created_at;
    @endphp

    <footer>Dokumen GR: {{ $gr->gr_number }} | Dicetak: {{ date('d-m-Y H:i') }} | <span class="pagenum"></span></footer>

    @foreach($groupedItems as $warehouseName => $items)
    <div class="page-container">
        <table class="header-table">
            <tr>
                <td width="60%">
                    <h2 class="company-name">{{ $po?->company?->name ?? 'PERUSAHAAN' }}</h2>
                    <div style="font-size: 8.5pt; color:#555;">{{ $po?->company?->address ?? '-' }}</div>
                </td>
                <td width="40%" style="text-align: right;">
                    <h2 class="doc-title">INTERNAL RECEIPT NOTE</h2>
                    <div style="font-size: 11pt; font-weight: bold;">No: {{ $gr->gr_number }}</div>
                    <div style="margin-top: 5px; font-size: 10pt; color: #d9534f; font-weight: bold;">[ DISTRIBUSI : {{ strtoupper($warehouseName) }} ]</div>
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
                <td class="label">Diterima Oleh</td><td class="colon">:</td><td class="val">{{ $receiverDisplay }}</td>
            </tr>
            <tr>
                <td class="label">Tanggal Terima</td><td class="colon">:</td><td class="val">{{ \Carbon\Carbon::parse($rawReceiptDate)->translatedFormat('d F Y') }}</td>
                <td class="label">Gudang Tujuan</td><td class="colon">:</td><td class="val" style="color: #0056b3;">{{ $warehouseName }}</td>
            </tr>
        </table>

        <table class="data-table">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="40%">Nama Barang & Kode</th>
                    <th width="15%">Qty & Satuan</th>
                    <th width="40%">Kondisi / Catatan & Serial Number</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $idx => $item)
                @php
                    $poItem = $item->purchaseOrderItem;
                    $masterItem = $item->item;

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

                    $cleanPoDesc = trim(strip_tags((string) ($poItem?->description ?? '')));
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $fullItemTitle }}</strong><br>
                        <span style="font-size: 7.5pt; color: #444;">Kode: {{ $masterItem?->code ?? '-' }}</span>

                        @if($cleanPoDesc !== '' && $cleanPoDesc !== '-' && strcasecmp($cleanPoDesc, $masterName) !== 0)
                            <div style="margin-top: 3px; font-size: 7.5pt; color: #333;">
                                <em>Spesifikasi:</em> {!! nl2br(e($cleanPoDesc)) !!}
                            </div>
                        @endif

                        @if($remarkName !== '' && $remarkName !== '-' && strcasecmp($remarkName, $altName) !== 0)
                            <div style="margin-top: 2px; font-size: 7.5pt; color: #333;">
                                <strong>Remark:</strong> {{ $remarkName }}
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        <strong style="font-size: 11pt;">{{ (float)$item->qty_received }}</strong><br>
                        <span style="font-size: 7.5pt; font-weight: bold; color: #0d6efd;">{{ $item->clean_uom_name ?? $item->uom }}</span>
                    </td>
                    <td>
                        <div style="font-weight: bold;">{{ $item->condition?->name ?? '-' }}</div>
                        @if(!empty($item->notes))
                            <i style="font-size: 7.5pt; color: #555;">{{ $item->notes }}</i>
                        @endif

                        {{-- BLOK TAMPILAN SERIAL NUMBER --}}
                        @if(!empty($item->sn_list) && count($item->sn_list) > 0)
                            <div class="sn-box">
                                <div class="sn-title">SERIAL NUMBER ({{ count($item->sn_list) }} Unit):</div>
                                <div>
                                    @foreach($item->sn_list as $sn)
                                        <span class="sn-item">{{ $sn }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <table class="signature-table">
            <tr>
                <td><div>Kepala Gudang,</div><div class="sign-space"></div><div>_______________________</div></td>
                <td><div>Penerima Area ({{ $warehouseName }}),</div><div class="sign-space"></div><div>_______________________</div></td>
            </tr>
        </table>
    </div>

    {{-- KODE PEMISAH HALAMAN (PAGE BREAK) --}}
    @if(!$loop->last)
        <div class="page-break"></div>
    @endif
    @endforeach

</body>
</html>
