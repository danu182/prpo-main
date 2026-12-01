<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BPR - {{ $po->po_number }}</title>
    <style>
        @page { margin: 40px 40px 60px 40px; }
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 10pt; color: #000; margin: 0; padding: 0; }
        .company-name { font-size: 16pt; font-weight: bold; margin: 0; text-transform: uppercase; }
        .doc-title { font-size: 12pt; margin: 5px 0 15px 0; }

        .wrapper { width: 100%; }

        /* CSS BORDER SUPER CLEAN */
        table.info-table { width: 100%; border-collapse: collapse; border: 1px solid #000; border-bottom: none; }
        table.info-table .inner-table td { padding: 6px 8px; border: none; vertical-align: top; }

        table.grid { width: 100%; border-collapse: collapse; border: 1px solid #000; }
        table.grid th, table.grid td { border: 1px solid #000; padding: 6px 4px; vertical-align: top; }
        table.grid th { text-align: center; font-weight: bold; background-color: #fff; vertical-align: middle; }

        table.sign-table { width: 100%; border-collapse: collapse; border: 1px solid #000; border-top: none; page-break-inside: avoid; table-layout: fixed; }
        table.sign-table td { border: none; padding: 10px; vertical-align: top; text-align: center; }

        .stamp { display: inline-block; padding: 4px 10px; font-weight: bold; font-size: 10pt; letter-spacing: 1px; text-transform: uppercase; border: 2px solid; margin-top: 10px; }
        .stamp-issued { color: #198754; border-color: #198754; }

        .break-text { word-wrap: break-word; word-break: break-all; }

        table.amount-box { width: 100%; border: none !important; border-collapse: collapse; margin: 0; padding: 0; }
        table.amount-box td { border: none !important; padding: 0 !important; margin: 0 !important; vertical-align: top; white-space: nowrap; }
        .curr-txt { text-align: left; width: 1%; padding-right: 5px; color: #555; }
        .num-txt { text-align: right; letter-spacing: -0.3px; }

        footer { position: fixed; bottom: -30px; left: 0px; right: 0px; height: 30px; font-size: 8pt; color: #555; font-style: italic; }
    </style>
</head>
<body>

    @php
        $isDigital = (!isset($type) || $type === 'digital' || $type === 'hybrid');
        $printType = $type ?? 'digital';

        $currencyCode = $po->currency ?? 'IDR';
        $currencyData = \App\Models\Currency::where('code', $currencyCode)->first();
        $currency = $currencyData ? $currencyData->symbol : $currencyCode;

        $companyName = optional($po->company)->name ?? optional(optional($po->purchaseRequest)->company)->name ?? 'PT. KANTOR PUSAT';

        $charges = \Illuminate\Support\Facades\DB::table('purchase_order_charges')->where('purchase_order_id', $po->id)->get();
        $extraDiscounts = \Illuminate\Support\Facades\DB::table('purchase_order_discounts')->where('purchase_order_id', $po->id)->get();
    @endphp

    <footer>Dokumen {{ $isDigital ? 'elektronik' : 'fisik' }} ini diterbitkan oleh sistem pada {{ \Carbon\Carbon::now()->translatedFormat('d M Y H:i:s') }} WIB</footer>

    <div class="company-name">{{ $companyName }}</div>
    <div class="doc-title">Bank Payment Request Form @if($isDigital) <span style="font-size: 9pt; color:#666;">(Digital Signature)</span> @else <span style="font-size: 9pt; color:#666;">(Manual Signature)</span> @endif</div>

    <div class="wrapper">
        {{-- KOTAK INFORMASI --}}
        <table class="info-table">
            <tr>
                <td width="50%" style="padding: 0; vertical-align: top;">
                    <table class="inner-table" style="width: 100%; border-collapse: collapse;">
                        <tr><td style="width: 100px;">Requester</td><td>: {{ $po->user->name ?? 'Sistem' }}</td></tr>
                        <tr><td>Department</td><td>: {{ optional($po->user->department)->name ?? 'Purchasing' }}</td></tr>
                        <tr><td>Request Date</td><td>: {{ date('d-M-y', strtotime($po->po_date ?? $po->created_at)) }}</td></tr>
                    </table>
                </td>
                <td width="50%" style="padding: 0; vertical-align: top;">
                    <table class="inner-table" style="width: 100%; border-collapse: collapse;">
                        <tr><td style="width: 120px;">Title</td><td>: Pembayaran PO</td></tr>
                        <tr><td>Bill Ref.</td><td style="font-weight: bold;">: {{ $po->po_number }}</td></tr>
                        <tr>
                            <td>Supplier</td>
                            <td>
                                : {{ optional($po->vendor)->name ?? $po->vendor_name }}@if(!empty($po->vendor_sub_name)) - {{ $po->vendor_sub_name }}@endif
                            </td>
                        </tr>
                        <tr><td>Due Date</td><td>: {{ $po->due_date ? date('d-M-y', strtotime($po->due_date)) : ($po->delivery_date ? date('d-M-y', strtotime($po->delivery_date)) : '-') }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        @php
            $rowspanCount = $po->items->count() + 1;

            foreach($po->items as $item) {
                if((float)($item->discount_amount ?? 0) > 0) $rowspanCount++;
                if((float)($item->tax_amount ?? 0) > 0) $rowspanCount++;
            }

            $rowspanCount += count($charges);
            $rowspanCount += count($extraDiscounts);

            $sumItemDisc = $po->items->sum('discount_amount');
            $actualGlobalDisc = (float)($po->discount_total ?? 0) - $sumItemDisc;
            if($actualGlobalDisc > 0) $rowspanCount++;

            $sumItemTax = $po->items->sum('tax_amount');
            $actualGlobalTax = (float)($po->tax_total ?? 0) - $sumItemTax;
            if($actualGlobalTax > 0) $rowspanCount++;
        @endphp

        {{-- TABEL GRID ITEM --}}
        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 4%;">No</th>
                    <th style="width: 13%;">Invoices No.</th>
                    <th style="width: 29%;">Description</th>
                    <th style="width: 10%;">Qty & Satuan</th>
                    <th style="width: 16%;">Unit Price</th>
                    <th style="width: 16%;">Total Amount</th>
                    <th style="width: 12%;">Account No</th>
                </tr>
            </thead>
            <tbody>
                @foreach($po->items as $index => $item)
                    @php
                        $qty = (float) ($item->qty ?? $item->qty_ordered ?? 1);
                        $price = (float) ($item->unit_price ?? $item->price ?? 0);
                        $gross = $qty * $price;

                        $discAmt = (float) ($item->discount_amount ?? 0);
                        $taxAmt = (float) ($item->tax_amount ?? 0);

                        $masterItem = $item->item;
                        $baseUomName = strtoupper(optional(optional($masterItem)->uom)->name ?? 'PCS');

                        $rawUom = $item->getRawOriginal('uom');

                        if (empty($rawUom) && !empty($item->uom_id) && $masterItem) {
                            $altDb = \Illuminate\Support\Facades\DB::table('item_uoms')->where('id', $item->uom_id)->first();
                            if ($altDb) {
                                $rawUom = strtoupper($altDb->uom_name) . " (Isi: " . (float)$altDb->conversion_qty . " " . $baseUomName . ")";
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
                        $cleanDescription = trim(strip_tags($item->description ?? ''));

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
                    @endphp
                    <tr>
                        <td style="text-align: center;">{{ $index + 1 }}</td>
                        <td style="text-align: center; color: #0d6efd;" class="break-text">@if($index === 0) {{ !empty($po->invoice_number) ? wordwrap($po->invoice_number, 14, " ", true) : '-' }} @endif</td>
                        <td>
                            @if(!empty($po->vendor_sub_name))
                                <u>{{ optional($po->vendor)->name }} - {{ $po->vendor_sub_name }}</u><br>
                            @endif
                            <strong style="font-size: 13px;">{{ $fullItemTitle }}</strong>

                            @if(!empty($cleanDescription) && $cleanDescription !== '-')
                                <br>
                                <span style="font-size: 8.5pt; color: #444;">
                                    <em>Spesifikasi / Rincian :</em><br>
                                    {!! $item->description !!}
                                </span>
                            @endif

                            {{-- Tampilkan Remark terpisah hanya jika remark berbeda dengan nama alternatif yang sudah digabung di judul --}}
                            @if($remarkName !== '' && $remarkName !== '-' && strcasecmp($remarkName, $altName) !== 0)
                                <br>
                                <span style="font-size: 8.5pt; color: #333;">
                                    <strong>Remark :</strong> {{ $remarkName }}
                                </span>
                            @endif
                        </td>
                        <td style="text-align: center;">
                            <strong>{{ $qty }}</strong><br>
                            <span style="font-size: 7.5pt; color: #0d6efd; font-weight: bold;">{{ $cleanUomDisplay }}</span>
                        </td>

                        <td style="padding: 6px 4px;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">{{ number_format($price, 0, ',', '.') }}</td>
                                </tr>
                            </table>
                        </td>
                        <td style="padding: 6px 4px;">
                            <table class="amount-box">
                                <tr>
                                    <td class="curr-txt">{{ $currency }}</td>
                                    <td class="num-txt">{{ number_format($gross, 0, ',', '.') }}</td>
                                </tr>
                            </table>
                        </td>

                        @if($index === 0)
                        <td rowspan="{{ $rowspanCount }}" style="text-align: center; font-weight: bold; color: #198754;" class="break-text">
                            {{ !empty($po->account_number) ? wordwrap($po->account_number, 12, " ", true) : '-' }}
                        </td>
                        @endif
                    </tr>

                    @if($discAmt > 0)
                    <tr>
                        <td colspan="2" style="border-right: none;"></td>
                        <td style="color: red; border-left: none;">Diskon Item: {{ $fullItemTitle }}</td>
                        <td style="text-align: center;">1</td><td style="text-align: center;">-</td>
                        <td>
                            <table class="amount-box">
                                <tr><td class="curr-txt" style="color: red;">{{ $currency }}</td><td class="num-txt" style="color: red;">-{{ number_format($discAmt, 0, ',', '.') }}</td></tr>
                            </table>
                        </td>
                    </tr>
                    @endif
                    @if($taxAmt > 0)
                    <tr>
                        <td colspan="2" style="border-right: none;"></td>
                        <td style="border-left: none;">Pajak Item (VAT/PPN)</td>
                        <td style="text-align: center;">1</td><td style="text-align: center;">-</td>
                        <td>
                            <table class="amount-box">
                                <tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($taxAmt, 0, ',', '.') }}</td></tr>
                            </table>
                        </td>
                    </tr>
                    @endif
                @endforeach

                {{-- BIAYA TAMBAHAN --}}
                @foreach($charges as $charge)
                <tr>
                    <td colspan="2" style="border-right: none;"></td>
                    <td style="border-left: none;">{{ $charge->name ?? 'Biaya Tambahan' }}</td>
                    <td style="text-align: center;">1</td><td style="text-align: center;">-</td>
                    <td>
                        <table class="amount-box">
                            <tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($charge->amount, 0, ',', '.') }}</td></tr>
                        </table>
                    </td>
                </tr>
                @endforeach

                {{-- POTONGAN TAMBAHAN (VOUCHER/CASHBACK) --}}
                @foreach($extraDiscounts as $disc)
                <tr>
                    <td colspan="2" style="border-right: none;"></td>
                    <td style="color: red; border-left: none;">{{ $disc->name ?? 'Potongan Tambahan' }}</td>
                    <td style="text-align: center;">1</td><td style="text-align: center;">-</td>
                    <td>
                        <table class="amount-box">
                            <tr><td class="curr-txt" style="color: red;">{{ $currency }}</td><td class="num-txt" style="color: red;">-{{ number_format($disc->amount, 0, ',', '.') }}</td></tr>
                        </table>
                    </td>
                </tr>
                @endforeach

                {{-- DISKON GLOBAL --}}
                @if($actualGlobalDisc > 0)
                <tr>
                    <td colspan="2" style="border-right: none;"></td>
                    <td style="color: red; border-left: none;">Diskon Header (Global)</td>
                    <td style="text-align: center;">1</td><td style="text-align: center;">-</td>
                    <td>
                        <table class="amount-box">
                            <tr><td class="curr-txt" style="color: red;">{{ $currency }}</td><td class="num-txt" style="color: red;">-{{ number_format($actualGlobalDisc, 0, ',', '.') }}</td></tr>
                        </table>
                    </td>
                </tr>
                @endif

                {{-- PAJAK GLOBAL --}}
                @if($actualGlobalTax > 0)
                <tr>
                    <td colspan="2" style="border-right: none;"></td>
                    <td style="border-left: none;">Pajak Header (VAT/PPN)</td>
                    <td style="text-align: center;">1</td><td style="text-align: center;">-</td>
                    <td>
                        <table class="amount-box">
                            <tr><td class="curr-txt">{{ $currency }}</td><td class="num-txt">{{ number_format($actualGlobalTax, 0, ',', '.') }}</td></tr>
                        </table>
                    </td>
                </tr>
                @endif

                {{-- GRAND TOTAL --}}
                <tr>
                    <td colspan="5" style="padding: 10px; text-align: right; font-weight: bold; vertical-align: middle;">GRAND TOTAL</td>
                    <td style="padding: 10px 4px; vertical-align: middle;">
                        <table class="amount-box">
                            <tr>
                                <td class="curr-txt" style="font-size: 10pt; vertical-align: middle;">{{ $currency }}</td>
                                <td class="num-txt" style="font-weight: bold; font-size: 11pt; vertical-align: middle;">{{ number_format($po->grand_total, 0, ',', '.') }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- KOTAK TANDA TANGAN (SMART LOOKUP) --}}
        @php
            $approvals = \App\Models\DocumentApproval::with(['role'])
                ->where('document_id', $po->id)
                ->whereIn('document_type', ['App\Models\PurchaseOrder', 'PO', 'PurchaseOrder', get_class($po)])
                ->orderBy('step_order', 'asc')
                ->get();

            $totalCols = 1 + $approvals->count();

            $getSignatureBase64 = function($signatureDbPath) {
                if (empty($signatureDbPath)) return null;
                $cleanPath = ltrim(str_replace(['public/', 'storage/'], '', $signatureDbPath), '/');
                $paths = [
                    storage_path('app/public/' . $cleanPath),
                    public_path('storage/' . $cleanPath),
                    storage_path('app/' . $cleanPath),
                ];
                foreach ($paths as $path) {
                    if (file_exists($path) && is_file($path)) {
                        $type = pathinfo($path, PATHINFO_EXTENSION);
                        return 'data:image/' . $type . ';base64,' . base64_encode(file_get_contents($path));
                    }
                }
                return null;
            };

            $prepSigBase64 = null;
            if ($po->user && !empty($po->user->signature)) {
                $prepSigBase64 = $getSignatureBase64($po->user->signature);
            }
        @endphp

        <table class="sign-table">
            <tr>
                <td style="border-bottom: none; text-align: left; padding: 10px 10px 0 10px; width: {{ 100 / ($totalCols > 0 ? $totalCols : 1) }}%;">Prepared by :</td>
                @foreach($approvals as $approval)
                    <td style="border-bottom: none; text-align: left; padding: 10px 10px 0 10px; width: {{ 100 / ($totalCols > 0 ? $totalCols : 1) }}%;">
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

    </div>

</body>
</html>
