<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bank Payment Request - {{ $bpr['doc_number'] }}</title>
    <style>
        @page { margin: 40px 40px 60px 40px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 10pt; color: #000; margin: 0; }
        .company-name { font-size: 16pt; font-weight: bold; margin: 0; text-transform: uppercase; }
        .doc-title { font-size: 12pt; margin: 2px 0 15px 0; }
        table { width: 100%; border-collapse: collapse; margin: 0; padding: 0; }

        table.info-table { border: 1px solid #000; border-bottom: none; }
        table.info-table td { padding: 4px 8px; vertical-align: top; border: none; }

        table.main-table { border: 1px solid #000; }
        table.main-table th, table.main-table td { border: 1px solid #000; padding: 6px 8px; vertical-align: middle; }
        table.main-table th { text-align: center; font-weight: bold; background-color: #fff; }

        table.signature-table { border: 1px solid #000; border-top: none; page-break-inside: avoid; table-layout: fixed; }
        table.signature-table td {
            border-right: 1px solid #000;
            padding: 8px 10px;
            vertical-align: top;
            text-align: left;
            height: 115px;
            position: relative;
        }
        table.signature-table td:last-child { border-right: none; }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: bold; }
        .break-text { word-wrap: break-word; word-break: break-word; }

        table.amount-box { width: 100%; border: none !important; margin: 0; padding: 0; }
        table.amount-box td { border: none !important; padding: 0 !important; margin: 0 !important; vertical-align: middle; }
        .curr-txt { text-align: left; width: 1%; padding-right: 5px !important; white-space: nowrap; }
        .num-txt { text-align: right; white-space: nowrap; }

        .row-subtotal td { background-color: #f8fafc; }
        .row-grandtotal td { background-color: #f1f5f9; }

        footer {
            position: fixed;
            bottom: -30px;
            left: 0px;
            right: 0px;
            height: 30px;
            font-size: 8pt;
            color: #555;
            font-style: italic;
        }
    </style>
</head>
<body>
    @php
        $modeLabel = match($type) {
            'manual' => 'Manual Signature',
            'hybrid' => 'Hybrid Signature',
            default  => 'Digital Signature',
        };
    @endphp

    <footer>
- Dokumen cetak ini digenerate otomatis oleh sistem pada {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y H:i:s') }} WIB - ({{ $modeLabel }} | {{ ucfirst($format) }})
    </footer>

    @php
        $companyName  = optional($bpr['company'])->name ?? 'HITAWASANA';
        $currencyCode = strtoupper($bpr['currency'] ?? 'IDR');
        $currencyData = \App\Models\Currency::where('code', $currencyCode)->first();
        $currency     = $currencyData ? $currencyData->symbol : $currencyCode;
        $decimals     = in_array($currencyCode, ['IDR', 'JPY']) ? 0 : 2;

        // Ekstrak label [Periode: ...] jika masih ada di notes/description dan bersihkan untuk Title
        $rawNotes      = (string) ($bpr['notes'] ?? $bpr['description'] ?? '');
        $displayPeriod = $bpr['period_label'] ?? null;

        if (preg_match('/\[Periode:\s*([^\]]+)\]/i', $rawNotes, $mPeriod)) {
            $displayPeriod = trim($mPeriod[1]);
        }

        $cleanNotes = trim(preg_replace('/\[Periode:\s*[^\]]+\]/i', '', $rawNotes));

        $creator      = $bpr['creator'];
        $creatorDept  = optional(optional($creator)->department)->name ?? 'Umum';

        // Gabungkan nama vendor dengan sub-nama vendor / toko (misal: TOKOPEDIA - ATK Online)
        $vendorFullName = trim((string) ($bpr['vendor_name'] ?? '-'));
        $storeName      = trim((string) ($bpr['vendor_sub_name'] ?? $bpr['store_name'] ?? ''));

        // Fallback otomatis: ambil vendor_sub_name dari purchase_orders jika belum dikirim controller
        if ($storeName === '' && !empty($bpr['doc_number']) && str_starts_with(strtoupper($bpr['doc_number']), 'PO-')) {
            $poRecord = \App\Models\PurchaseOrder::where('po_number', $bpr['doc_number'])->first();
            if ($poRecord && !empty($poRecord->vendor_sub_name)) {
                $storeName = trim((string) $poRecord->vendor_sub_name);
            }
        }

        if ($storeName !== '' && !str_contains(strtolower($vendorFullName), strtolower($storeName))) {
            $vendorFullName .= ' - ' . $storeName;
        }

        $titleDisplay = $cleanNotes !== ''
            ? $cleanNotes . ' - ' . $vendorFullName
            : str_ireplace('Tagihan Opex - ', '', $bpr['title'] ?? '-');

        $items        = $bpr['items'] ?? [];
        $isDetail     = ($format === 'detail');

        // Rincian penambah/pengurang
        $charges      = $bpr['charges'] ?? [];
        $discounts    = $bpr['discounts'] ?? [];
        $sumItemDisc  = (float) collect($items)->sum('discount_amount');
        $totalTax     = (float) ($bpr['total_tax'] ?? 0);
        $totalCharges = (float) collect($charges)->sum('amount');
        $totalDisc    = (float) collect($discounts)->sum('amount');

        // Deteksi apakah controller mengirim item['total'] yang sudah termasuk pajak (netto)
        $rawSumItemTotal = (float) collect($items)->sum(fn($i) => (float) ($i['total'] ?? 0));
        $grandTotalVal   = (float) ($bpr['grand_total'] ?? 0);
        $hasExplicitSub  = collect($items)->contains(fn($i) => isset($i['subtotal']) || isset($i['gross']));
        $itemTotalIncludesTax = (!$hasExplicitSub && $totalTax > 0 && abs(($rawSumItemTotal + $totalCharges - $totalDisc) - $grandTotalVal) < 2);

        // Normalisasi nilai gross & dpp (sebelum pajak) per item agar tidak double count dengan baris PPN
        $normalizedItems = collect($items)->map(function ($item) use ($itemTotalIncludesTax, $rawSumItemTotal, $totalTax) {
            $itemDisc = (float) ($item['discount_amount'] ?? 0);

            if (isset($item['gross'])) {
                $gross = (float) $item['gross'];
                $dpp   = $gross - $itemDisc;
            } elseif (isset($item['subtotal'])) {
                $gross = (float) $item['subtotal'];
                $dpp   = $gross - $itemDisc;
            } else {
                $netOrDpp = (float) ($item['total'] ?? 0);
                if ($itemTotalIncludesTax && $rawSumItemTotal > 0) {
                    $itemTaxShare = isset($item['tax_amount'])
                        ? (float) $item['tax_amount']
                        : ($totalTax * ($netOrDpp / $rawSumItemTotal));
                    $dpp   = max(0, $netOrDpp - $itemTaxShare);
                    $gross = $dpp + $itemDisc;
                } else {
                    $dpp   = $netOrDpp;
                    $gross = $dpp + $itemDisc;
                }
            }

            $item['_gross'] = $gross;
            $item['_dpp']   = $dpp;
            return $item;
        })->values()->all();

        $hasItemDisc  = ($sumItemDisc > 0);
        $hasExtraTax  = ($totalTax > 0);

        // Hitung subtotal item sebelum adjustment
        $itemsSubtotal = collect($normalizedItems)->sum(function ($item) use ($isDetail) {
            return $isDetail ? $item['_gross'] : $item['_dpp'];
        });

        // Cek selisih pembulatan (rounding) — hanya tampilkan jika selisihnya >= 1 satuan pada mata uang tanpa desimal (IDR/JPY)
        $dppTotalForGrand = collect($normalizedItems)->sum('_dpp');
        $rawComputedGrand = $dppTotalForGrand + $totalTax + $totalCharges - $totalDisc;
        $roundingDiff     = round($grandTotalVal - $rawComputedGrand, 2);
        $minVisibleDiff   = ($decimals === 0) ? 0.5 : 0.01;
        $hasRoundingDiff  = (abs($roundingDiff) >= $minVisibleDiff && abs($roundingDiff) <= 10000);

        $hasAdjustments = ($hasItemDisc || $hasExtraTax || count($charges) > 0 || count($discounts) > 0 || $hasRoundingDiff);

        // Tentukan jumlah baris tambahan sesuai mode cetak
        if ($isDetail) {
            $extraRowsCount = ($hasAdjustments ? 1 : 0) // Baris Subtotal
                + ($hasItemDisc ? 1 : 0)
                + ($hasExtraTax ? 1 : 0)
                + count($charges)
                + count($discounts)
                + ($hasRoundingDiff ? 1 : 0);
        } else {
            // Mode ringkas: tampilkan ringkasan Pajak / Biaya Tambahan / Potongan / Pembulatan
            $extraRowsCount = ($hasAdjustments ? 1 : 0) // Baris Subtotal
                + ($hasExtraTax ? 1 : 0)
                + ($totalCharges > 0 ? 1 : 0)
                + (($sumItemDisc + $totalDisc) > 0 ? 1 : 0)
                + ($hasRoundingDiff ? 1 : 0);
        }

        // Hitung total baris untuk rowspan Account No
        $totalDataRows = count($normalizedItems) + $extraRowsCount + 1; // +1 baris GRAND TOTAL
    @endphp

    <div class="company-name">{{ $companyName }}</div>
    <div class="doc-title">Bank Payment Request Form</div>

    {{-- KOTAK INFORMASI --}}
    <table class="info-table">
        <tr>
            <td width="14%" style="padding-top: 8px;">Requester</td>
            <td width="2%" style="padding-top: 8px;">:</td>
            <td width="34%" style="padding-top: 8px;">{{ optional($creator)->name ?? 'System' }}</td>
            <td width="13%" style="padding-left: 12px; padding-top: 8px;">Title</td>
            <td width="2%" style="padding-top: 8px;">:</td>
            <td width="35%" style="padding-top: 8px;">{{ $titleDisplay }}</td>
        </tr>
        <tr>
            <td>Department</td>
            <td>:</td>
            <td>{{ $creatorDept }}</td>
            <td style="padding-left: 12px;">Bill Ref.</td>
            <td>:</td>
            <td>{{ $bpr['doc_number'] }}</td>
        </tr>
        <tr>
            <td style="padding-bottom: 8px;">Request Date</td>
            <td style="padding-bottom: 8px;">:</td>
            <td style="padding-bottom: 8px;">
                {{ !empty($bpr['doc_date']) ? \Carbon\Carbon::parse($bpr['doc_date'])->locale('id')->translatedFormat('d M Y') : '-' }}
            </td>
            <td style="padding-left: 12px; padding-bottom: 8px;">Due Date</td>
            <td style="padding-bottom: 8px;">:</td>
            <td style="padding-bottom: 8px;">
                {{ !empty($bpr['due_date']) ? \Carbon\Carbon::parse($bpr['due_date'])->locale('id')->translatedFormat('d M Y') : '-' }}
            </td>
        </tr>
    </table>

    {{-- TABEL ITEM DETAIL --}}
    <table class="main-table">
        <thead>
            <tr>
                <th width="5%">No</th>
                <th width="15%">Invoices No.</th>
                <th width="35%">Description</th>
                <th width="10%">Reference</th>
                <th width="20%">Total Amount</th>
                <th width="15%">Account No</th>
            </tr>
        </thead>
        <tbody>
            @foreach($normalizedItems as $index => $item)
                @php
                    $rowAmount = $isDetail ? $item['_gross'] : $item['_dpp'];
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="text-center break-text">
                        @if($index === 0)
                            {{ !empty($bpr['vendor_invoice']) ? wordwrap($bpr['vendor_invoice'], 14, ' ', true) : '-' }}
                        @endif
                    </td>
                    <td>
                        {{ $item['name'] }}
                        @if(!empty($displayPeriod))
                            <br>
                            <span style="font-size: 9pt; color: #444;">
                                <em>(Periode: {{ $displayPeriod }})</em>
                            </span>
                        @endif
                        @if(!empty($item['description']))
                            <br><span style="font-size: 9pt;">{!! nl2br(e(strip_tags($item['description']))) !!}</span>
                        @endif
                    </td>
                    <td class="text-center">
                        {{ (float) $item['qty'] }} {{ $item['uom'] ?? 'LS' }}
                    </td>
                    <td style="padding: 4px 6px;">
                        <table class="amount-box">
                            <tr>
                                <td class="curr-txt">{{ $currency }}</td>
                                <td class="num-txt">{{ number_format($rowAmount, $decimals, ',', '.') }}</td>
                            </tr>
                        </table>
                    </td>
                    @if($index === 0)
                        <td rowspan="{{ $totalDataRows }}" class="text-center break-text fw-bold" style="vertical-align: top; padding-top: 15px;">
                            {{ !empty($bpr['account_number']) ? wordwrap($bpr['account_number'], 14, ' ', true) : '-' }}
                        </td>
                    @endif
                </tr>
            @endforeach

            {{-- SUBTOTAL (Tampil bila ada Pajak / Biaya / Potongan agar perhitungan jelas) --}}
            @if($hasAdjustments)
                <tr class="row-subtotal">
                    <td colspan="4" class="fw-bold" style="text-align: right; padding-right: 15px;">Subtotal</td>
                    <td style="padding: 4px 6px;">
                        <table class="amount-box fw-bold">
                            <tr>
                                <td class="curr-txt">{{ $currency }}</td>
                                <td class="num-txt">{{ number_format($itemsSubtotal, $decimals, ',', '.') }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            @endif

            @if($isDetail)
                {{-- RINCIAN LENGKAP SAAT FORMAT = DETAIL --}}
                @if($hasItemDisc)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px; color: #b91c1c;">Diskon Item</td>
                        <td style="padding: 4px 6px; color: #b91c1c;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">({{ number_format($sumItemDisc, $decimals, ',', '.') }})</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif

                @if($hasExtraTax)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px;">Total Pajak (PPN)</td>
                        <td style="padding: 4px 6px;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">{{ number_format($totalTax, $decimals, ',', '.') }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif

                @foreach($charges as $chg)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px;">
                            Biaya Tambahan: {{ $chg['name'] }} {{ !empty($chg['note']) ? "({$chg['note']})" : '' }}
                        </td>
                        <td style="padding: 4px 6px;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">{{ number_format($chg['amount'], $decimals, ',', '.') }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endforeach

                @foreach($discounts as $dsc)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px; color: #b91c1c;">
                            Potongan: {{ $dsc['name'] }} {{ !empty($dsc['note']) ? "({$dsc['note']})" : '' }}
                        </td>
                        <td style="padding: 4px 6px; color: #b91c1c;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">({{ number_format($dsc['amount'], $decimals, ',', '.') }})</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endforeach
            @else
                {{-- RINGKASAN PENAMBAH / PENGURANG SAAT FORMAT = SUMMARY / RINGKAS --}}
                @if($hasExtraTax)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px;">Total Pajak (PPN)</td>
                        <td style="padding: 4px 6px;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">{{ number_format($totalTax, $decimals, ',', '.') }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif

                @if($totalCharges > 0)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px;">Total Biaya Tambahan</td>
                        <td style="padding: 4px 6px;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">{{ number_format($totalCharges, $decimals, ',', '.') }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif

                @if(($sumItemDisc + $totalDisc) > 0)
                    <tr>
                        <td colspan="4" style="text-align: right; padding-right: 15px; color: #b91c1c;">Total Potongan / Diskon</td>
                        <td style="padding: 4px 6px; color: #b91c1c;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">({{ number_format($sumItemDisc + $totalDisc, $decimals, ',', '.') }})</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif
            @endif

            {{-- BARIS SELISIH PEMBULATAN (Tampil jika ada selisih pembulatan) --}}
            @if($hasRoundingDiff)
                <tr>
                    <td colspan="4" style="text-align: right; padding-right: 15px; color: #475569;">Pembulatan (Rounding)</td>
                    <td style="padding: 4px 6px; color: #475569;">
                        <table class="amount-box">
                            <tr>
                                <td class="curr-txt">{{ $currency }}</td>
                                <td class="num-txt">
                                    {{ $roundingDiff < 0 ? '(' . number_format(abs($roundingDiff), $decimals, ',', '.') . ')' : number_format($roundingDiff, $decimals, ',', '.') }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            @endif

            {{-- BARIS GRAND TOTAL --}}
            <tr class="row-grandtotal">
                <td colspan="4" class="fw-bold" style="text-align: right; padding-right: 15px;">GRAND TOTAL</td>
                <td style="padding: 4px 6px;">
                    <table class="amount-box fw-bold">
                        <tr>
                            <td class="curr-txt">{{ $currency }}</td>
                            <td class="num-txt">{{ number_format($bpr['grand_total'], $decimals, ',', '.') }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>

    {{-- KOTAK TANDA TANGAN (PREPARED BY / CHECKED BY / APPROVED BY) --}}
    @php
        $approvals = $bpr['approvals'] ?? collect();
        $totalCols = 1 + $approvals->count();
        $colWidth  = 100 / ($totalCols > 0 ? $totalCols : 1);

        $prepSigBase64 = null;
        if ($creator && !empty($creator->signature)) {
            $path = public_path('storage/' . ltrim($creator->signature, '/'));
            if (file_exists($path)) {
                $prepSigBase64 = 'data:image/' . pathinfo($path, PATHINFO_EXTENSION) . ';base64,' . base64_encode(file_get_contents($path));
            }
        }
    @endphp

    <table class="signature-table">
        <tr>
            {{-- KOLOM 1: PREPARED BY --}}
            <td style="width: {{ $colWidth }}%;">
                <div style="margin-bottom: 5px;">Prepared by :</div>
                <div style="height: 60px; text-align: center;">
                    @if($prepSigBase64 && $type !== 'manual_blank')
                        <img src="{{ $prepSigBase64 }}" style="max-height: 58px; max-width: 140px; object-fit: contain;">
                    @endif
                </div>

                <div style="text-align: center; position: absolute; bottom: 8px; width: 100%; left: 0;">
                    <strong><u>{{ optional($creator)->name ?? 'Requester' }}</u></strong><br>
                    <span style="font-size: 7pt; color: #555;">
                        {{ !empty($bpr['created_at']) ? \Carbon\Carbon::parse($bpr['created_at'])->locale('id')->translatedFormat('d M Y H:i') : '-' }}
                    </span>
                </div>
            </td>

            {{-- KOLOM 2..N: CHECKED BY & APPROVED BY --}}
            @foreach($approvals as $approval)
                @php
                    $isApproved = strtoupper($approval->status ?? '') === 'APPROVED';

                    // Tentukan User Approver (yang sudah approve atau yang ditugaskan)
                    $uid = $approval->approved_by ?: ($approval->user_id ?? $approval->approver_id ?? $approval->specific_user_id ?? null);
                    $userTtd = !empty($uid) ? \App\Models\User::find($uid) : null;
                    $namaTtd = $userTtd ? $userTtd->name : '';

                    $roleName = optional($approval->role)->name ?? 'Manager';
                    $deptName = '';
                    if (!empty($approval->target_department_id) && $approval->target_department_id !== 'all') {
                        $dept = \DB::table('departments')->where('id', $approval->target_department_id)->first();
                        $deptName = $dept ? $dept->name : '';
                    } else {
                        $deptName = $creatorDept;
                    }

                    $jabatanLengkap = trim($roleName . ' ' . $deptName);
                    if (empty($namaTtd)) {
                        $namaTtd = $jabatanLengkap;
                        $jabatanLengkap = '';
                    }

                    // Ambil gambar TTD jika mode digital/hybrid & sudah APPROVED
                    $approverSigBase64 = null;
                    if ($isApproved && in_array($type, ['digital', 'hybrid']) && $userTtd && !empty($userTtd->signature)) {
                        $sigPath = public_path('storage/' . ltrim($userTtd->signature, '/'));
                        if (file_exists($sigPath)) {
                            $approverSigBase64 = 'data:image/' . pathinfo($sigPath, PATHINFO_EXTENSION) . ';base64,' . base64_encode(file_get_contents($sigPath));
                        }
                    }
                @endphp

                <td style="width: {{ $colWidth }}%;">
                    <div style="margin-bottom: 5px; text-align: left;">
                        @if($loop->last)
                            Approved by :
                        @elseif($approvals->count() > 2)
                            Checked by {{ $loop->iteration }} :
                        @else
                            Checked by :
                        @endif
                    </div>

                    <div style="height: 60px; text-align: center;">
                        @if($approverSigBase64)
                            <img src="{{ $approverSigBase64 }}" style="max-height: 58px; max-width: 140px; object-fit: contain;">
                        @elseif($isApproved && $type === 'digital')
                            <div style="padding-top: 20px; font-size: 7.5pt; font-weight: bold; color: #15803d;">
                                [APPROVED DIGITALLY]
                            </div>
                        @endif
                    </div>

                    <div style="text-align: center; position: absolute; bottom: 8px; width: 100%; left: 0;">
                        <strong><u>{{ $namaTtd }}</u></strong><br>
                        @if($isApproved && !empty($approval->approved_at))
                            <span style="font-size: 7pt; color: #555;">
                                {{ \Carbon\Carbon::parse($approval->approved_at)->locale('id')->translatedFormat('d M Y H:i') }}
                            </span>
                        @else
                            <span style="font-size: 7pt; color: transparent;">-</span>
                        @endif
                    </div>
                </td>
            @endforeach
        </tr>
    </table>
</body>
</html>
