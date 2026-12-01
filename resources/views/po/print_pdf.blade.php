<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Purchase Order - {{ $po->po_number }}</title>
    <style>
        @page { margin: 30px 40px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 10pt; color: #000; margin: 0; padding: 0; }

        h1 { text-align: center; font-size: 28pt; font-weight: bold; margin: 0 0 20px 0; letter-spacing: 1px; }

        table.grid { width: 100%; border-collapse: collapse; border: 1px solid #000; table-layout: fixed; }
        table.grid th, table.grid td { border: 1px solid #000; padding: 5px 6px; vertical-align: top; word-wrap: break-word; }

        table.grid th { text-align: center; font-weight: bold; background-color: #d9d9d9; vertical-align: middle; text-transform: uppercase; font-size: 9.5pt; }

        table.sign-table { width: 100%; border-collapse: collapse; border: 1px solid #000; border-top: none; page-break-inside: avoid; table-layout: fixed; }
        table.sign-table td { border: 1px solid #000; vertical-align: top; padding: 0; word-wrap: break-word; }

        table.amount-box { width: 100%; border: none !important; border-collapse: collapse; margin: 0; padding: 0; table-layout: fixed; }
        table.amount-box td { border: none !important; padding: 0 !important; margin: 0 !important; vertical-align: middle; white-space: nowrap; }

        .curr-txt { text-align: left; width: 25px; color: #333; font-size: 9.5pt; }
        .num-txt { text-align: right; letter-spacing: -0.3px; }

        .stamp { display: inline-block; padding: 4px 10px; font-weight: bold; font-size: 10pt; letter-spacing: 1px; text-transform: uppercase; border: 2px solid; margin: auto; }
        .stamp-issued { color: #198754; border-color: #198754; }
        footer { position: fixed; bottom: -30px; left: 0px; right: 0px; height: 30px; font-size: 8pt; color: #555; font-style: italic; }

    </style>
</head>
<body>

    @php
        $isDigital = (!isset($type) || $type === 'digital' || $type === 'hybrid');

        $currencyCode = $po->currency ?? 'IDR';
        $currencyData = \App\Models\Currency::where('code', $currencyCode)->first();
        $currency = $currencyData ? $currencyData->symbol : $currencyCode;

        $companyName = optional($po->company)->name ?? optional(optional($po->purchaseRequest)->company)->name ?? 'PT. PANDU DEWANATA';
        $companyAddress = optional($po->company)->address ?? 'Menara Batavia, 11th Floor, Jl. K.H. Mas Mansyur, Kav. 126, Jakarta 10220, INDONESIA, tel. 62-21 573 7070, fax. 574 7733';

        $companyNpwp = optional($po->company)->tax_id;
    @endphp

    <footer>Dokumen {{ $isDigital ? 'elektronik' : 'fisik' }} ini diterbitkan oleh sistem pada {{ \Carbon\Carbon::now()->translatedFormat('d M Y H:i:s') }} WIB</footer>

    <h1>Purchase <span style="font-weight: normal;">Order</span></h1>

    <!-- HEADER: DIBELAH PERSIS 50% KIRI & 50% KANAN -->
    <table class="grid" style="border-bottom: none;">
        <tr>
            <td style="width: 50%; border-right: 1px solid #000; border-bottom: none; padding-bottom: 10px;">
                <div style="float: left; width: 12%;">To :</div>
                <div style="float: left; width: 88%; line-height: 1.4;">
                    <strong style="font-size: 11pt;">
                        {{ optional($po->vendor)->name ?? $po->vendor_name }}@if(!empty($po->vendor_sub_name)) - {{ $po->vendor_sub_name }}@endif
                    </strong><br><br>
                    {{ optional($po->vendor)->address ?? '-' }}<br>
                    Telp. {{ optional($po->vendor)->phone ?? '-' }}
                </div>
                <div style="clear: both;"></div>
            </td>
            <td style="width: 50%; padding: 0; vertical-align: top; border-bottom: none;">
                <table style="width: 100%; border-collapse: collapse; border: none; margin: 0; table-layout: fixed;">
                    <tr>
                        <td style="border: none; padding: 6px 0 6px 10px; width: 40%; white-space: nowrap;">Purchase Order No.</td>
                        <td style="border: none; padding: 6px 5px; width: 5%;">:</td>
                        <td style="border: none; padding: 6px 10px; text-align: right; font-weight: bold; width: 55%; white-space: nowrap; overflow: hidden;">{{ $po->po_number }}</td>
                    </tr>
                    <tr>
                        <td style="border: none; padding: 6px 0 6px 10px; white-space: nowrap;">Purchase Order Date</td>
                        <td style="border: none; padding: 6px 5px; width: 5%;">:</td>
                        <td style="border: none; padding: 6px 10px; text-align: right; white-space: nowrap;">{{ date('d-M-y', strtotime($po->po_date ?? $po->created_at)) }}</td>
                    </tr>
                    <tr>
                        <td colspan="3" style="border: none; padding: 6px 10px;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="border: none; padding: 6px 0 6px 10px; white-space: nowrap;">Purchase Req. No.</td>
                        <td style="border: none; padding: 6px 5px; width: 5%;">:</td>
                        <td style="border: none; padding: 6px 10px; text-align: right; white-space: nowrap; overflow: hidden;">{{ $po->purchase_request_id ? optional($po->purchaseRequest)->pr_number : '-' }}</td>
                    </tr>
                    <tr>
                        <td style="border: none; padding: 6px 0 6px 10px; white-space: nowrap;">Purchase Req. Date</td>
                        <td style="border: none; padding: 6px 5px; width: 5%;">:</td>
                        <td style="border: none; padding: 6px 10px; text-align: right; white-space: nowrap;">{{ $po->purchase_request_id ? date('d-M-y', strtotime($po->purchaseRequest->pr_date ?? $po->purchaseRequest->created_at)) : '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2" style="width: 5%;">NO.</th>
                <th rowspan="2" style="width: 32%;">DESCRIPTION</th>
                <th rowspan="2" style="width: 5%;">QTY</th>
                <th rowspan="2" style="width: 8%;">SAT</th>
                <th colspan="2" style="width: 32%;">PRICE</th>
                <th rowspan="2" style="width: 18%;">R E M A R K</th>
            </tr>
            <tr>
                <th style="width: 14%;">UNIT</th>
                <th style="width: 18%;">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach($po->items as $index => $item)
                @php
                    $qty = (float) ($item->qty ?? $item->qty_ordered ?? 1);
                    $price = (float) ($item->unit_price ?? $item->price ?? 0);
                    $gross = $qty * $price;

                    $masterItem = $item->item;
                    $baseUomName = strtoupper(optional(optional($masterItem)->uom)->name ?? 'PCS');
                    $rawUom = $item->getRawOriginal('uom');
                    $convQty = 1;

                    if (empty($rawUom) && !empty($item->uom_id) && $masterItem) {
                        $altDb = \Illuminate\Support\Facades\DB::table('item_uoms')->where('id', $item->uom_id)->first();
                        if ($altDb) {
                            $rawUom = strtoupper($altDb->uom_name);
                        }
                    }
                    if (empty($rawUom)) $rawUom = $baseUomName;

                    if (is_string($rawUom) && str_starts_with(trim($rawUom), '{')) {
                        $uomObj = json_decode($rawUom, true);
                        if ($uomObj) {
                            $uomObjLower = array_change_key_case($uomObj, CASE_LOWER);
                            $rawUom = $uomObjLower['uom_name'] ?? $uomObjLower['name'] ?? $uomObjLower['code'] ?? $baseUomName;
                        }
                    }

                    $cleanUomDisplay = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', $rawUom));

                    if (!empty($item->uom_id)) {
                        $checkDb = \Illuminate\Support\Facades\DB::table('item_uoms')->where('id', $item->uom_id)->first();
                        if ($checkDb) $convQty = (float) $checkDb->conversion_qty;
                    }

                    $uomHtml = strtoupper($cleanUomDisplay);

                    if ($convQty > 1 && stripos($uomHtml, 'ISI') === false) {
                        $uomHtml .= "<br><span style='font-size: 7pt; color: #555; white-space: nowrap;'>(Isi: " . $convQty . " " . $baseUomName . ")</span>";
                    }

                    // Format 1 Baris: Nama Master - Nama Alternatif
                    $masterName = trim((string) (optional($masterItem)->name ?? ''));
                    $customName = trim((string) ($item->item_name ?? ''));
                    $remarkName = trim((string) ($item->remark ?? ''));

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

                    $cleanDescription = trim(strip_tags($item->description ?? ''));
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $index + 1 }}</td>
                    <td>
                        <strong>{{ $fullItemTitle }}</strong>
                        @if(!empty($cleanDescription) && $cleanDescription !== '-')
                            <br>
                            <span style="font-size: 8.5pt; color: #444;">
                                <em>Spesifikasi / Rincian :</em><br>
                                {!! $item->description !!}
                            </span>
                        @endif
                    </td>
                    <td style="text-align: center;">{{ $qty }}</td>
                    <td style="text-align: center;">{!! $uomHtml !!}</td>
                    <td style="padding: 6px 4px;">
                        <table class="amount-box">
                            <tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($price, 0, ',', '.') }}</td></tr>
                        </table>
                    </td>
                    <td style="padding: 6px 4px;">
                        <table class="amount-box">
                            <tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($gross, 0, ',', '.') }}</td></tr>
                        </table>
                    </td>
                    <td style="padding: 6px 4px;">{{ $item->remark ?? '' }}</td>
                </tr>

                @if((float)$item->discount_amount > 0)
                <tr>
                    <td colspan="4" style="text-align: right; color: red;">Diskon Item (-)</td>
                    <td style="background-color: #f9f9f9;"></td>
                    <td style="padding: 6px 4px;">
                        <table class="amount-box"><tr><td class="curr-txt" style="color: red;">{{ $currency }}</td><td class="num-txt" style="color: red;">-{{ number_format($item->discount_amount, 0, ',', '.') }}</td></tr></table>
                    </td>
                    <td></td>
                </tr>
                @endif
                @if((float)$item->tax_amount > 0)
                <tr>
                    <td colspan="4" style="text-align: right;">Pajak Item (+)</td>
                    <td style="background-color: #f9f9f9;"></td>
                    <td style="padding: 6px 4px;">
                        <table class="amount-box"><tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($item->tax_amount, 0, ',', '.') }}</td></tr></table>
                    </td>
                    <td></td>
                </tr>
                @endif
            @endforeach

            @if(isset($charges)) @foreach($charges as $charge)
            <tr>
                <td colspan="4" style="text-align: right;">{{ $charge->name ?? 'Biaya Tambahan' }} (+)</td>
                <td style="background-color: #f9f9f9;"></td>
                <td style="padding: 6px 4px;">
                    <table class="amount-box"><tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($charge->amount, 0, ',', '.') }}</td></tr></table>
                </td>
                <td></td>
            </tr>
            @endforeach @endif

            @if(isset($extraDiscounts)) @foreach($extraDiscounts as $disc)
            <tr>
                <td colspan="4" style="text-align: right; color: red;">{{ $disc->name ?? 'Potongan Tambahan' }} (-)</td>
                <td style="background-color: #f9f9f9;"></td>
                <td style="padding: 6px 4px;">
                    <table class="amount-box"><tr><td class="curr-txt" style="color: red;">{{ $currency }}</td><td class="num-txt" style="color: red;">-{{ number_format($disc->amount, 0, ',', '.') }}</td></tr></table>
                </td>
                <td></td>
            </tr>
            @endforeach @endif

            @php
                $sumItemDisc = $po->items->sum('discount_amount');
                $actualGlobalDisc = (float)($po->discount_total ?? 0) - $sumItemDisc;
            @endphp
            @if($actualGlobalDisc > 0)
            <tr>
                <td colspan="4" style="text-align: right; color: red;">Diskon Global (-)</td>
                <td style="background-color: #f9f9f9;"></td>
                <td style="padding: 6px 4px;">
                    <table class="amount-box"><tr><td class="curr-txt" style="color: red;">{{ $currency }}</td><td class="num-txt" style="color: red;">-{{ number_format($actualGlobalDisc, 0, ',', '.') }}</td></tr></table>
                </td>
                <td></td>
            </tr>
            @endif

            @php
                $sumItemTax = $po->items->sum('tax_amount');
                $actualGlobalTax = (float)($po->tax_total ?? 0) - $sumItemTax;
            @endphp
            @if($actualGlobalTax > 0)
            <tr>
                <td colspan="4" style="text-align: right;">Pajak Global (+)</td>
                <td style="background-color: #f9f9f9;"></td>
                <td style="padding: 6px 4px;">
                    <table class="amount-box"><tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($actualGlobalTax, 0, ',', '.') }}</td></tr></table>
                </td>
                <td></td>
            </tr>
            @endif

            <tr>
                <td colspan="4" style="border-right: none;"></td>
                <td style="text-align: right; font-weight: normal; border-left: none; padding-right: 10px;">Grand Total</td>
                <td style="padding: 6px 4px; vertical-align: middle;">
                    <table class="amount-box">
                        <tr>
                            <td class="curr-txt" style="vertical-align: middle;">{{ $currency }}</td>
                            <td class="num-txt" style="vertical-align: middle; font-weight: bold;">{{ number_format($po->grand_total, 0, ',', '.') }}</td>
                        </tr>
                    </table>
                </td>
                <td></td>
            </tr>
        </tbody>
    </table>

    @php
        $approvals = \App\Models\DocumentApproval::with(['role'])
            ->where('document_id', $po->id)
            ->whereIn('document_type', ['App\Models\PurchaseOrder', 'PO', 'PurchaseOrder', get_class($po)])
            ->orderBy('step_order', 'asc')
            ->get();

        $totalCols = 1 + $approvals->count();
        // Membagi lebar kotak secara merata berdasarkan jumlah total kotak (Prepared + Approver)
        $equalWidth = 100 / ($totalCols > 0 ? $totalCols : 1);

        // HELPER: PENCARI FILE GAMBAR TTD
        $getSignatureBase64 = function($signatureDbPath) {
            if (empty($signatureDbPath)) return null;

            // Bersihkan path dari awalan public/ atau storage/
            $cleanPath = ltrim(str_replace(['public/', 'storage/'], '', $signatureDbPath), '/');

            // Daftar kemungkinan lokasi file TTD
            $paths = [
                storage_path('app/public/' . $cleanPath),
                public_path('storage/' . $cleanPath),
                storage_path('app/' . $cleanPath),
            ];

            foreach($paths as $path) {
                if (file_exists($path) && is_file($path)) {
                    $type = pathinfo($path, PATHINFO_EXTENSION);
                    $data = file_get_contents($path);
                    return 'data:image/' . $type . ';base64,' . base64_encode($data);
                }
            }
            return null;
        };

        // Siapkan TTD Pembuat (Requester)
        $prepSigBase64 = null;
        if ($po->user && !empty($po->user->signature)) {
            $prepSigBase64 = $getSignatureBase64($po->user->signature);
        }
    @endphp

    <table class="sign-table">
        <tr>
            <td style="border-bottom: none; text-align: left; padding: 10px 10px 0 10px; width: {{ $equalWidth }}%;">Prepared by :</td>
            @foreach($approvals as $approval)
                <td style="border-bottom: none; text-align: left; padding: 10px 10px 0 10px; width: {{ $equalWidth }}%;">
                    @if($loop->last)
                        Approved by :
                    @else
                        @if($approvals->count() > 2)
                            Checked by {{ $loop->iteration }} :
                        @else
                            Checked by :
                        @endif
                    @endif
                </td>
            @endforeach
        </tr>

        <tr>
            <td style="border-top: none; border-bottom: none; height: 70px; text-align: center; vertical-align: bottom;">
                @if($prepSigBase64)
                    <img src="{{ $prepSigBase64 }}" style="max-height: 60px; max-width: 140px; object-fit: contain; margin-bottom: 5px;">
                @elseif(isset($isDigital) && $isDigital)
                    <div class="stamp stamp-issued" style="margin-bottom: 15px;">DIAJUKAN</div>
                @endif
            </td>
            @foreach($approvals as $approval)
                <td style="border-top: none; border-bottom: none; height: 70px; text-align: center; vertical-align: bottom;">
                    @php
                        $apprSigBase64 = null;
                        if ($approval->status == 'APPROVED' && $approval->approved_by) {
                            $apprUser = \App\Models\User::find($approval->approved_by);
                            if ($apprUser && !empty($apprUser->signature)) {
                                $apprSigBase64 = $getSignatureBase64($apprUser->signature);
                            }
                        }
                    @endphp

                    @if(!isset($isDigital) || $isDigital)
                        @if($apprSigBase64)
                            <img src="{{ $apprSigBase64 }}" style="max-height: 60px; max-width: 140px; object-fit: contain; margin-bottom: 5px;">
                        @elseif($approval->status == 'APPROVED')
                            <div style="color: green; font-size: 10px; margin-bottom: 15px;">[ APPROVED ]</div>
                        @elseif($approval->status == 'REJECTED')
                            <div style="color: red; font-size: 10px; margin-bottom: 15px;">[ REJECTED ]</div>
                        @else
                            <div style="height: 15px; margin-bottom: 15px;"></div>
                        @endif
                    @endif
                </td>
            @endforeach
        </tr>

        <tr>
            <td style="border-top: none; padding: 0 10px 15px 10px; text-align: center;">
                <strong><u>{{ $po->user->name ?? 'Requester' }}</u></strong><br>
                <span style="font-size: 7pt; color: #666;">{{ $po->created_at ? $po->created_at->format('d/m/y H:i') : '' }}</span>
            </td>
            @foreach($approvals as $approval)
                @php
                    $namaTtd = "";
                    $uid = $approval->user_id ?? $approval->approver_id ?? $approval->specific_user_id ?? null;

                    if (!empty($uid)) {
                        $userTtd = \App\Models\User::find($uid);
                        $namaTtd = $userTtd ? $userTtd->name : '';
                    }

                    $roleName = optional($approval->role)->name ?? 'Manager';
                    $deptName = '';
                    if (!empty($approval->target_department_id) && $approval->target_department_id !== 'all') {
                        $dept = \DB::table('departments')->where('id', $approval->target_department_id)->first();
                        $deptName = $dept ? $dept->name : '';
                    } else {
                        $deptName = optional(optional($po->user)->department)->name ?? '';
                    }

                    $jabatanLengkap = trim($roleName . ' ' . $deptName);

                    if (empty($namaTtd) && !empty($roleName)) {
                        $potentialUsers = \App\Models\User::role($roleName);

                        if (!empty($approval->target_department_id) && $approval->target_department_id !== 'all') {
                            $potentialUsers->where('department_id', $approval->target_department_id);
                        } elseif (empty($approval->target_department_id)) {
                            $potentialUsers->where('department_id', optional($po->user)->department_id);
                        }

                        $firstUser = $potentialUsers->first();
                        if ($firstUser) {
                            $namaTtd = $firstUser->name;
                        }
                    }

                    if (empty($namaTtd)) {
                        $namaTtd = $jabatanLengkap;
                        $jabatanLengkap = '';
                    }
                @endphp
                <td style="border-top: none; padding: 0 10px 15px 10px; text-align: center;">
                    <strong><u>{{ $namaTtd }}</u></strong>
                    @if(!empty($jabatanLengkap))
                        <br>
                    @else
                        <br>
                        <span style="font-size: 8pt; color: transparent;">-</span>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    <table style="width: 100%; border-collapse: collapse; border: none; margin-top: 20px;">
        <tr>
            <td style="padding: 15px 5px; border: none;">
                <div style="font-weight: bold; margin-bottom: 12px; font-size: 10.5pt;">{{ $companyName }}</div>
                <div style="font-size: 9.5pt; line-height: 1.4;">{{ $companyAddress }}</div>

                @if(!empty($companyNpwp))
                    <div style="font-size: 9.5pt; margin-top: 12px;">NPWP : {{ $companyNpwp }}</div>
                @endif
            </td>
        </tr>
    </table>

</body>
</html>
