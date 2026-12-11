<?php

namespace App\Http\Controllers;

use App\Models\BillRequest;
use App\Models\BillRounding;
use App\Models\History;
use App\Models\Company;
use App\Models\Currency;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Services\RoundingService;

class BillRequestController extends Controller
{
    /**
     * Helper untuk mencari status_id OPEX berdasarkan slug
     */
    private function getStatusId($slug)
    {
        $status = \App\Models\Status::where('type', 'OPEX')->where('slug', $slug)->first();
        return $status ? $status->id : null;
    }

    public function getTaxRate($billDate)
    {
        return \App\Models\Tax::where('name', 'PPN')
            ->where('is_active', true)
            ->where('effective_date', '<=', $billDate)
            ->orderBy('effective_date', 'desc')
            ->first();
    }

    // =========================================================================
    // 1. INDEX (LIST & TAB LANGGANAN DENGAN STRICT PRIVACY & FILTER LENGKAP)
    // =========================================================================
    public function index(Request $request)
    {
        $companies = \App\Models\Company::orderBy('name')->get();

        $user = auth()->user();
        $userRoleIds = $user->roles->pluck('id')->toArray();
        $isSuperAdmin = $user->hasAnyRole(['Super Admin', 'Super Administrator', 'super-admin']) || $user->id === 1;

        $query = \App\Models\BillRequest::with(['company', 'user', 'status'])->latest('invoice_date')->latest('id');

        // ========================================================
        // KUNCI VISIBILITAS (STRICT PRIVACY - MANUAL JOIN)
        // ========================================================
        if (!$isSuperAdmin) {
            $query->where(function ($q) use ($user, $userRoleIds) {
                $q->where('bill_requests.user_id', $user->id);

                $q->orWhereExists(function ($subQuery) use ($user, $userRoleIds) {
                    $subQuery->select(\DB::raw(1))
                             ->from('document_approvals')
                             ->leftJoin('users as pembuat', 'pembuat.id', '=', 'bill_requests.user_id')
                             ->whereColumn('document_approvals.document_id', 'bill_requests.id')
                             ->whereIn('document_approvals.document_type', [\App\Models\BillRequest::class, 'OPEX', 'BillRequest'])
                             ->whereIn('document_approvals.status', ['PENDING', 'APPROVED', 'REJECTED'])
                             ->where(function ($apprQ) use ($user, $userRoleIds) {
                                 $apprQ->where('document_approvals.user_id', $user->id)
                                       ->orWhere('document_approvals.approved_by', $user->id);

                                 if (!empty($userRoleIds)) {
                                     $apprQ->orWhere(function($roleQ) use ($user, $userRoleIds) {
                                         $roleQ->whereNull('document_approvals.user_id')
                                               ->whereIn('document_approvals.role_id', $userRoleIds)
                                               ->where(function($qDept) use ($user) {
                                                   $qDept->where('document_approvals.target_department_id', $user->department_id)
                                                         ->orWhere('document_approvals.target_department_id', 'all')
                                                         ->orWhereNull('document_approvals.target_department_id')
                                                         ->orWhere('document_approvals.target_department_id', '');
                                               });
                                     });
                                 }
                             });
                });
            });
        }

        // ========================================================
        // FILTER PARAMETER
        // ========================================================
        if ($request->get('tab') == 'recurring') {
            $query->where('is_recurring', true);
        }

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }

        if ($request->filled('currency')) {
            $query->where('currency', strtoupper($request->currency));
        }

        if ($request->filled('vendor')) {
            $query->where('vendor_name', 'like', '%' . $request->vendor . '%');
        }

        if ($request->filled('status')) {
            $slug = strtolower($request->status);
            $statusId = $this->getStatusId($slug);
            if ($statusId) {
                $query->where('status_id', $statusId);
            }
        }

        // Filter Overdue
        if ($request->get('overdue') == '1') {
            $query->whereDate('due_date', '<', now()->toDateString())
                  ->whereHas('status', function($q) {
                      $q->whereNotIn('slug', ['paid', 'rejected', 'cancelled']);
                  });
        }

        // Filter Jenis Tagihan (Induk / Auto-Recurring / Manual)
        if ($request->filled('bill_type')) {
            if ($request->bill_type === 'parent') {
                $query->where('is_recurring', true);
            } elseif ($request->bill_type === 'auto') {
                $query->where('is_recurring', false)
                      ->where(function($q) {
                          $q->whereNotNull('parent_id')
                            ->orWhere('notes', 'like', '%otomatis%')
                            ->orWhere('notes', 'like', '%recurring%')
                            ->orWhere('description', 'like', '%otomatis%');
                      });
            } elseif ($request->bill_type === 'manual') {
                $query->where('is_recurring', false)
                      ->whereNull('parent_id')
                      ->where(function($q) {
                          $q->whereNull('notes')
                            ->orWhere(function($sub) {
                                $sub->where('notes', 'not like', '%otomatis%')
                                    ->where('notes', 'not like', '%recurring%');
                            });
                      });
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('bill_number', 'like', "%$search%")
                  ->orWhere('description', 'like', "%$search%")
                  ->orWhere('title', 'like', "%$search%")
                  ->orWhere('vendor_name', 'like', "%$search%");
            });
        }

        // ========================================================
        // FILTER WAKTU (BULAN, TAHUN, & RENTANG TANGGAL)
        // ========================================================
        $dateColumn = in_array($request->input('date_type'), ['invoice_date', 'due_date'])
            ? $request->input('date_type')
            : 'invoice_date';

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween($dateColumn, [$request->start_date, $request->end_date]);
        } elseif ($request->filled('start_date')) {
            $query->whereDate($dateColumn, '>=', $request->start_date);
        } elseif ($request->filled('end_date')) {
            $query->whereDate($dateColumn, '<=', $request->end_date);
        } else {
            if ($request->filled('month')) {
                $query->whereMonth($dateColumn, $request->month);
            }
            if ($request->filled('year')) {
                $query->whereYear($dateColumn, $request->year);
            }
        }

        // ========================================================
        // KALKULASI KPI SUMMARY TERPISAH PER MATA UANG
        // ========================================================
        $currencySymbols = [
            'IDR' => 'Rp',
            'USD' => '$',
            'SGD' => 'S$',
            'EUR' => '€',
            'JPY' => '¥',
            'CNY' => '¥',
            'MYR' => 'RM',
        ];
        $masterSymbols = Currency::pluck('symbol', 'code')->toArray();
        $currencySymbols = array_merge($currencySymbols, $masterSymbols);

        $summaryQuery = clone $query;
        $allFilteredBills = $summaryQuery->with('status')->get();

        // Helper untuk mengelompokkan nominal per mata uang (IDR di urutan pertama)
        $groupByCurrency = function ($collection) {
            return $collection->groupBy(fn($b) => strtoupper($b->currency ?: 'IDR'))
                ->map(fn($items) => (float) $items->sum('amount'))
                ->sortBy(fn($val, $code) => $code === 'IDR' ? '0_IDR' : '1_' . $code)
                ->toArray();
        };

        $validBills = $allFilteredBills->filter(function ($b) {
            return !in_array(optional($b->status)->slug, ['rejected', 'cancelled']);
        });

        $unpaidBills = $allFilteredBills->filter(function ($b) {
            return in_array(optional($b->status)->slug, ['approved', 'partial', 'pending']);
        });

        $todayStart = now()->startOfDay();
        $overdueBills = $allFilteredBills->filter(function ($b) use ($todayStart) {
            $slug = optional($b->status)->slug;
            return $b->due_date
                && \Carbon\Carbon::parse($b->due_date)->startOfDay()->lt($todayStart)
                && !in_array($slug, ['paid', 'rejected', 'cancelled']);
        });

        $summary = [
            'total_by_curr'   => $groupByCurrency($validBills),
            'total_count'     => $allFilteredBills->count(),
            'unpaid_by_curr'  => $groupByCurrency($unpaidBills),
            'count_unpaid'    => $unpaidBills->count(),
            'overdue_by_curr' => $groupByCurrency($overdueBills),
            'count_overdue'   => $overdueBills->count(),
        ];

        $availableCurrencies = \App\Models\BillRequest::selectRaw("DISTINCT COALESCE(NULLIF(currency, ''), 'IDR') as curr")
            ->pluck('curr')
            ->map(fn($c) => strtoupper(trim($c)))
            ->unique()
            ->sortBy(fn($c) => $c === 'IDR' ? '0_IDR' : '1_' . $c)
            ->values();

        $availableYears = \App\Models\BillRequest::selectRaw('YEAR(invoice_date) as year')
            ->whereNotNull('invoice_date')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year');

        if ($availableYears->isEmpty()) {
            $availableYears = collect([date('Y')]);
        }

        $recurringSignatures = \App\Models\BillRequest::where('is_recurring', true)
            ->get(['title', 'vendor_name', 'company_id'])
            ->map(function($item) {
                return strtolower(trim($item->title . '|' . $item->vendor_name . '|' . $item->company_id));
            })->toArray();

        $bills = $query->paginate(15)->withQueryString();

        return view('bills.index', compact(
            'bills',
            'companies',
            'summary',
            'availableYears',
            'availableCurrencies',
            'currencySymbols',
            'recurringSignatures'
        ));
    }

    // =========================================================================
    // 2. CREATE (FORM BUAT TAGIHAN BARU)
    // =========================================================================
    public function create()
    {
        $companies      = \App\Models\Company::all();
        $taxes          = \App\Models\Tax::where('is_active', true)->orderBy('name')->get();
        $currencies     = \App\Models\Currency::where('is_active', true)->orderBy('name')->get();
        $vendors        = \App\Models\Vendor::orderBy('name')->get();
        $opexItems      = \App\Models\Item::where('item_type_code', 'JSA')->orWhereNull('item_type_code')->orderBy('name')->get();
        $chargeTypes    = \App\Models\ChargeType::where('is_active', true)->orderBy('name')->get();
        $discountTypes  = \App\Models\DiscountType::where('is_active', true)->orderBy('name')->get();
        $roundingConfig = RoundingService::getConfig();

        $customWorkflows = [];
        if (class_exists('\App\Models\ApprovalWorkflow')) {
            $customWorkflows = \App\Models\ApprovalWorkflow::where('document_type', 'App\Models\BillRequest')
                                ->orWhere('document_type', 'OPEX')
                                ->where('is_active', true)
                                ->get();
        }

        return view('bills.create', compact(
            'companies',
            'taxes',
            'currencies',
            'vendors',
            'opexItems',
            'chargeTypes',
            'discountTypes',
            'customWorkflows',
            'roundingConfig'
        ));
    }

    // =========================================================================
    // 3. STORE (SIMPAN DATA BARU + TABEL BILL_ROUNDINGS & SEQUENTIAL APPROVAL)
    // =========================================================================
    public function store(Request $request)
    {
        $request->validate([
            'paid_by_company_id'    => 'required|exists:companies,id',
            'currency_id'           => 'required|exists:currencies,id',
            'bill_date'             => 'required|date',
            'due_date'              => 'required|date|after_or_equal:bill_date',
            'vendor_name'           => 'required|string|max:255',
            'vendor_invoice_number' => 'nullable|string|max:255',
            'account_number'        => 'nullable|string|max:255',
            'rounding_mode'         => 'nullable|in:none,up,down,nearest',
            'items'                 => 'required|array|min:1',
            'items.*.qty'           => 'required|numeric|min:0.01',
            'items.*.price'         => 'required|numeric|min:0',
        ]);

        \DB::beginTransaction();
        try {
            $company     = \App\Models\Company::find($request->paid_by_company_id);
            $companyName = $company ? $company->name : '-';

            // Tangkap Period Mode, Offset & label periode (Bulanan, Tahunan, atau Rentang)
            $periodOffset = (int) $request->input('period_offset', 0);
            $periodMode   = $request->input('period_mode', 'month');

            if ($periodMode === 'year' && $request->filled('period_year')) {
                $periodeTagihan = 'Tahun ' . $request->input('period_year');
            } elseif ($periodMode === 'range' && $request->filled('period_start') && $request->filled('period_end')) {
                $startLabel     = \Carbon\Carbon::parse($request->input('period_start') . '-01')->translatedFormat('M Y');
                $endLabel       = \Carbon\Carbon::parse($request->input('period_end') . '-01')->translatedFormat('M Y');
                $periodeTagihan = "{$startLabel} s/d {$endLabel}";
            } elseif ($periodMode === 'month' && $request->filled('period_month')) {
                $periodeTagihan = \Carbon\Carbon::parse($request->input('period_month') . '-01')->translatedFormat('F Y');
            } else {
                $periodeTagihan = \Carbon\Carbon::parse($request->bill_date)->addMonths($periodOffset)->translatedFormat('F Y');
            }

            // Simpan penanda periode di description agar terbaca kembali saat halaman Edit dibuka
            $rawNote          = trim((string) $request->note);
            $cleanNote        = trim(preg_replace('/\[Periode:\s*[^\]]+\]/i', '', $rawNote));
            $savedDescription = $cleanNote !== ''
                ? "{$cleanNote} [Periode: {$periodeTagihan}]"
                : "[Periode: {$periodeTagihan}]";

            // Generate nomor tagihan OPEX via DocumentNumberService
            $billNumber = \App\Services\DocumentNumberService::billOpex(
                $request->paid_by_company_id,
                $request->bill_date
            );
            $currency       = \App\Models\Currency::find($request->currency_id)->code ?? 'IDR';
            $roundingConfig = RoundingService::getConfig();
            $roundingMode   = $request->input('rounding_mode') ?: $roundingConfig['default_mode'];

            $totalSubtotal = 0;
            $totalItemDisc = 0;
            $totalTax      = 0;
            $totalCharge   = 0;
            $totalExtDisc  = 0;

            // Hitung next_generation_date berdasarkan bill_date
            $isRecurring = $request->is_recurring == '1';
            $recInterval = $isRecurring ? max(1, (int) $request->recurring_interval) : null;
            $recPeriod   = $isRecurring ? $request->recurring_period : null;
            $nextGenDate = $isRecurring
                ? \Carbon\Carbon::parse($request->bill_date)->add($recInterval, $recPeriod)->toDateString()
                : null;

            $bill = \App\Models\BillRequest::create([
                'bill_number'           => $billNumber,
                'title'                 => 'Tagihan Opex - ' . $request->vendor_name,
                'user_id'               => auth()->id(),
                'company_id'            => $request->paid_by_company_id,
                'type'                  => 'OPEX',
                'vendor_name'           => $request->vendor_name,
                'vendor_invoice_number' => $request->vendor_invoice_number,
                'account_number'        => $request->account_number,
                'description'           => $savedDescription,
                'invoice_date'          => $request->bill_date,
                'period_offset'         => $periodOffset,
                'due_date'              => $request->due_date,
                'currency'              => $currency,
                'rounding_mode'         => $roundingMode,
                'status_id'             => $this->getStatusId('pending') ?? 1,
                'subtotal'              => 0,
                'total_discount'        => 0,
                'total_tax'             => 0,
                'total_charge'          => 0,
                'amount'                => 0,
                'is_recurring'          => $isRecurring,
                'recurring_interval'    => $recInterval,
                'recurring_period'      => $recPeriod,
                'next_generation_date'  => $nextGenDate,
            ]);

            $childRows  = [];
            $itemsInput = array_values($request->items);

            // 1. PROSES ITEM UTAMA (PEMBULATAN HANYA PADA BARIS PERTAMA INDEX === 0)
            foreach ($itemsInput as $index => $item) {
                $qty   = (float) $item['qty'];
                $price = (float) $item['price'];
                $gross = $qty * $price;

                $discVal    = (float) ($item['discount_value'] ?? 0);
                $discType   = $item['discount_type'] ?? 'fixed';
                $discAmount = (strtoupper($discType) === 'PERCENT') ? ($gross * $discVal / 100) : $discVal;
                $dpp        = $gross - $discAmount;

                $taxVal  = (float) ($item['tax_value'] ?? 0);
                $taxType = $item['tax_type'] ?? 'percent';
                $taxId   = $item['tax_id'] ?? null;

                if ($taxId && is_numeric($taxId)) {
                    $taxMaster = \App\Models\Tax::find($taxId);
                    if ($taxMaster) {
                        $taxVal  = $taxMaster->percent;
                        $taxType = 'percent';
                    }
                } elseif ($taxId === 'MANUAL_PERCENT') {
                    $taxType = 'percent';
                }

                $taxAmount    = (strtoupper($taxType) === 'PERCENT') ? ($dpp * $taxVal / 100) : $taxVal;
                $rawItemTotal = round($dpp + $taxAmount, 2);

                // Terapkan pembulatan HANYA untuk item pertama ($index === 0) via RoundingService
                $roundDetail    = RoundingService::calculateForLine($index, $rawItemTotal, $roundingMode);
                $finalItemTotal = $roundDetail ? $roundDetail['final_amount'] : $rawItemTotal;

                $namaLayananCustom = $item['name_override'] ?? $item['item_name'] ?? $item['name'] ?? 'Layanan Tanpa Nama';

                $masterItemId = null;
                $categoryName = 'Lainnya';

                if (!empty($item['item_id'])) {
                    $masterItemId = $item['item_id'];
                } elseif (!empty($item['code'])) {
                    $masterItem = \App\Models\Item::where('code', $item['code'])->first();
                    if ($masterItem) {
                        $masterItemId = $masterItem->id;
                    }
                }

                if ($masterItemId) {
                    $masterItemData = \App\Models\Item::find($masterItemId);
                    if ($masterItemData && $masterItemData->category_id) {
                        $kategori = \DB::table('categories')->where('id', $masterItemData->category_id)->first();
                        if ($kategori) {
                            $categoryName = $kategori->name;
                        }
                    }
                }

                $savedItem = $bill->items()->create([
                    'item_id'         => $masterItemId,
                    'name'            => $namaLayananCustom,
                    'description'     => $item['description'] ?? null,
                    'qty'             => $qty,
                    'price'           => $price,
                    'amount'          => $finalItemTotal,
                    'discount_type'   => $discType,
                    'discount_value'  => $discVal,
                    'discount_amount' => $discAmount,
                    'tax_id'          => is_numeric($taxId) ? $taxId : null,
                    'tax_type'        => $taxType,
                    'tax_value'       => $taxVal,
                    'tax_amount'      => $taxAmount,
                    'subtotal'        => $gross,
                ]);

                // Simpan rincian pembulatan ke tabel terpisah `bill_roundings`
                if ($roundDetail && $roundDetail['rounding_mode'] !== 'none') {
                    BillRounding::create([
                        'bill_request_id' => $bill->id,
                        'bill_item_id'    => $savedItem->id,
                        'rounding_mode'   => $roundDetail['rounding_mode'],
                        'step_value'      => $roundDetail['step_value'],
                        'raw_amount'      => $roundDetail['raw_amount'],
                        'rounding_amount' => $roundDetail['rounding_amount'],
                        'rounded_amount'  => $roundDetail['final_amount'],
                    ]);
                }

                $totalSubtotal += $savedItem->subtotal;
                $totalItemDisc += $savedItem->discount_amount;
                $totalTax      += $savedItem->tax_amount;

                $infoTambahan = "";
                if ($savedItem->discount_amount > 0) {
                    $infoTambahan .= (strtoupper($savedItem->discount_type) === 'PERCENT')
                        ? " (-Disc {$savedItem->discount_value}%)"
                        : " (-Diskon Rp" . number_format($savedItem->discount_amount, 0, ',', '.') . ")";
                }
                if ($savedItem->tax_amount > 0) {
                    $infoTambahan .= (strtoupper($savedItem->tax_type) === 'PERCENT')
                        ? " (+PPN {$savedItem->tax_value}%)"
                        : " (+Pajak Rp" . number_format($savedItem->tax_amount, 0, ',', '.') . ")";
                }

                $dppSheet = $savedItem->subtotal - $savedItem->discount_amount;

                $childRows[] = [
                    \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                    $companyName,
                    $request->vendor_name,
                    "  ↳ [Item] " . $namaLayananCustom . " (Periode: " . $periodeTagihan . ")" . $infoTambahan,
                    $categoryName,
                    $dppSheet,
                    $savedItem->tax_amount,
                    $savedItem->amount,
                    $request->vendor_invoice_number ?? '-',
                    $request->account_number ?? '-',
                    $billNumber,
                    auth()->user()->name ?? 'System',
                    '-',
                    $item['description'] ?? '-',
                ];
            }

            // 2. PROSES BIAYA TAMBAHAN (CHARGES)
            if ($request->has('charges')) {
                foreach ($request->charges as $charge) {
                    if (!empty($charge['charge_type_id']) && $charge['amount'] > 0) {
                        $savedCharge = $bill->charges()->create([
                            'charge_type_id' => $charge['charge_type_id'],
                            'amount'         => $charge['amount'],
                            'note'           => $charge['note'] ?? null,
                        ]);
                        $totalCharge += $savedCharge->amount;

                        $chargeType = \DB::table('charge_types')->where('id', $savedCharge->charge_type_id)->first();
                        $chargeName = $chargeType ? $chargeType->name : 'Biaya Tambahan';
                        $note       = !empty($savedCharge->note) ? ' (' . $savedCharge->note . ')' : '';

                        $childRows[] = [
                            \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                            $companyName,
                            $request->vendor_name,
                            "  ↳ [+] " . $chargeName . $note,
                            'Biaya Tambahan',
                            $savedCharge->amount,
                            0,
                            $savedCharge->amount,
                            $request->vendor_invoice_number ?? '-',
                            $request->account_number ?? '-',
                            $billNumber,
                            auth()->user()->name ?? 'System',
                            '-',
                            $savedCharge->note ?? '-',
                        ];
                    }
                }
            }

            // 3. PROSES POTONGAN EKSTRA (DISCOUNTS)
            if ($request->has('discounts')) {
                foreach ($request->discounts as $discount) {
                    if (!empty($discount['discount_type_id']) && $discount['amount'] > 0) {
                        $savedDisc = $bill->discounts()->create([
                            'discount_type_id' => $discount['discount_type_id'],
                            'amount'           => $discount['amount'],
                            'note'             => $discount['note'] ?? null,
                        ]);
                        $totalExtDisc += $savedDisc->amount;

                        $discType = \DB::table('discount_types')->where('id', $savedDisc->discount_type_id)->first();
                        $discName = $discType ? $discType->name : 'Potongan';
                        $note     = !empty($savedDisc->note) ? ' (' . $savedDisc->note . ')' : '';

                        $childRows[] = [
                            \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                            $companyName,
                            $request->vendor_name,
                            "  ↳ [-] " . $discName . $note,
                            'Potongan / Diskon',
                            -abs($savedDisc->amount),
                            0,
                            -abs($savedDisc->amount),
                            $request->vendor_invoice_number ?? '-',
                            $request->account_number ?? '-',
                            $billNumber,
                            auth()->user()->name ?? 'System',
                            '-',
                            $savedDisc->note ?? '-',
                        ];
                    }
                }
            }

            // 4. KALKULASI GRAND TOTAL (Jumlah seluruh item + biaya - potongan tanpa double rounding)
            $sumItemsAmount = (float) $bill->items()->sum('amount');
            $grandTotal     = max(0, $sumItemsAmount + $totalCharge - $totalExtDisc);

            // 5. PAJAK GLOBAL
            $globalTaxValue  = (float) $request->input('global_tax_value', 0);
            $globalTaxType   = $request->input('global_tax_type', 'PERCENT');
            $globalTaxLabel  = "";
            $globalTaxAmount = 0;

            if ($globalTaxValue > 0) {
                if (strtoupper($globalTaxType) === 'PERCENT') {
                    $dppAwal         = $totalSubtotal - $totalItemDisc;
                    $globalTaxAmount = ($dppAwal * $globalTaxValue) / 100;
                    $globalTaxLabel  = " (+PPN Global {$globalTaxValue}%)";
                } else {
                    $globalTaxAmount = $globalTaxValue;
                    $globalTaxLabel  = " (+Pajak Global Rp" . number_format($globalTaxAmount, 0, ',', '.') . ")";
                }
                $grandTotal += $globalTaxAmount;
                $totalTax   += $globalTaxAmount;
            }

            // 6. DISKON GLOBAL
            $globalDiscValue  = (float) $request->input('global_discount_value', 0);
            $globalDiscType   = $request->input('global_discount_type', 'PERCENT');
            $globalDiscLabel  = "";
            $globalDiscAmount = 0;

            if ($globalDiscValue > 0) {
                if (strtoupper($globalDiscType) === 'PERCENT') {
                    $dppAwal          = $totalSubtotal - $totalItemDisc;
                    $globalDiscAmount = ($dppAwal * $globalDiscValue) / 100;
                    $globalDiscLabel  = " (-Disc Global {$globalDiscValue}%)";
                } else {
                    $globalDiscAmount = $globalDiscValue;
                    $globalDiscLabel  = " (-Disc Global Rp" . number_format($globalDiscAmount, 0, ',', '.') . ")";
                }
                $grandTotal     = max(0, $grandTotal - $globalDiscAmount);
                $totalItemDisc += $globalDiscAmount;
            }

            $grandTotal = round($grandTotal, 2);

            $bill->update([
                'subtotal'       => $totalSubtotal,
                'total_discount' => $totalItemDisc + $totalExtDisc,
                'total_tax'      => $totalTax,
                'total_charge'   => $totalCharge,
                'rounding_mode'  => $roundingMode,
                'amount'         => $grandTotal,
            ]);

            // MEMBUAT BARIS INDUK (PARENT ROW) GOOGLE SHEET
            $judulParent   = "⭐ GRAND TOTAL" . $globalTaxLabel . $globalDiscLabel;
            $catatanParent = trim(($cleanNote !== '' ? $cleanNote . ' ' : '') . "(Periode: " . $periodeTagihan . ")");

            $parentRow = [
                \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                $companyName,
                $request->vendor_name,
                $judulParent,
                "SUMMARY",
                ($totalSubtotal - $totalItemDisc + $totalCharge - $totalExtDisc),
                $totalTax,
                $grandTotal,
                $request->vendor_invoice_number ?? '-',
                $request->account_number ?? '-',
                $billNumber,
                auth()->user()->name ?? 'System',
                $catatanParent,
                '-',
            ];

            $googleSheetRows = array_merge([$parentRow], $childRows);

            // 7. LAMPIRAN
            if ($request->hasFile('attachments')) {
                $basePath       = \DB::table('system_settings')->where('setting_key', 'path_bills_opex')->value('setting_value') ?: 'attachments/opex';
                $safeBillNumber = str_replace(['/', '\\'], '-', $bill->bill_number);
                $storagePath    = $basePath . '/' . $safeBillNumber;

                foreach ($request->file('attachments') as $file) {
                    $originalName = $file->getClientOriginalName();
                    $path         = $file->storeAs($storagePath, time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName), 'public');
                    \DB::table('bill_attachments')->insert([
                        'bill_request_id' => $bill->id,
                        'file_name'       => $originalName,
                        'file_path'       => str_replace('\\', '/', $path),
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ]);
                }
            }

            $this->logHistory($bill, 'CREATED', "Membuat tagihan baru No: {$billNumber} (Periode: {$periodeTagihan})");

            // 8. WORKFLOW APPROVAL (SEQUENTIAL MURNI)
            $customWorkflowId = $request->input('custom_workflow_id');
            $needsApproval    = false;

            if ($customWorkflowId) {
                $workflow = \App\Models\ApprovalWorkflow::with('steps')->find($customWorkflowId);
                if ($workflow && $workflow->steps->count() > 0) {
                    $isFirstStep = true;

                    foreach ($workflow->steps->sortBy('step_order') as $step) {
                        \App\Models\DocumentApproval::create([
                            'document_id'          => $bill->id,
                            'document_type'        => get_class($bill),
                            'role_id'              => $step->role_id,
                            'target_department_id' => $step->target_department_id ?? $step->department_id ?? null,
                            'user_id'              => $step->user_id ?? $step->specific_user_id ?? $step->approver_id ?? null,
                            'step_order'           => $step->step_order,
                            'status'               => $isFirstStep ? 'PENDING' : 'WAITING',
                        ]);
                        $isFirstStep = false;
                    }
                    $needsApproval = true;
                    $this->logHistory($bill, 'SYSTEM', "Menggunakan Rute Persetujuan Khusus: " . $workflow->name);
                }
            } else {
                $needsApproval = \App\Services\ApprovalService::generateWorkflow($bill);
                if ($needsApproval) {
                    $allAppr = \App\Models\DocumentApproval::where('document_id', $bill->id)
                        ->whereIn('document_type', [get_class($bill), 'OPEX', 'BillRequest'])
                        ->orderBy('step_order', 'asc')
                        ->get();

                    $isFirstStep = true;
                    foreach ($allAppr as $ap) {
                        $ap->update(['status' => $isFirstStep ? 'PENDING' : 'WAITING']);
                        $isFirstStep = false;
                    }
                }
            }

            if ($needsApproval) {
                $bill->update(['status_id' => $this->getStatusId('pending') ?? 1]);
            } else {
                $bill->update(['status_id' => $this->getStatusId('approved') ?? 3]);
            }

            \DB::commit();

            // 9. SINKRONISASI GOOGLE SHEET
            \App\Jobs\SyncBillToGoogleSheet::dispatch($bill->refresh());

            // 10. JIKA RECURRING & BACKDATE, LANGSUNG PICU GENERATOR
            if ($isRecurring && $nextGenDate && \Carbon\Carbon::parse($nextGenDate)->lte(now()->startOfDay())) {
                \Artisan::queue('bills:generate-recurring');
            }

            return redirect()->route('bills.index')->with('success', "Tagihan Opex berhasil disimpan! Nomor: {$billNumber}");

        } catch (\Exception $e) {
            \DB::rollback();
            return back()->withInput()->with('error', 'Gagal menyimpan tagihan: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 4. SHOW (DETAIL BERBASIS SLUG NOMOR DOKUMEN)
    // =========================================================================
    public function show($slug)
    {
        $bill = \App\Models\BillRequest::with([
            'status',
            'items.item',
            'company',
            'user',
            'histories.user',
            'charges.chargeType',
            'discounts.discountType',
            'rounding',
        ])->where('bill_number', $slug)->firstOrFail();

        $attachments = \DB::table('bill_attachments')
            ->where('bill_request_id', $bill->id)
            ->get();

        $approvals = \App\Models\DocumentApproval::with(['role'])
            ->where('document_id', $bill->id)
            ->whereIn('document_type', ['App\Models\BillRequest', 'OPEX', 'BillRequest', get_class($bill)])
            ->orderBy('step_order', 'asc')
            ->get();

        $usersList = \App\Models\User::with('department')->orderBy('name')->get();
        $isApprover = $this->checkIsApprover($bill);

        return view('bills.show', compact('bill', 'attachments', 'approvals', 'usersList', 'isApprover'));
    }

    // =========================================================================
    // 5. EDIT (FORM EDIT BERBASIS SLUG)
    // =========================================================================
    public function edit($slug)
    {
        $bill = \App\Models\BillRequest::with(['items', 'charges', 'discounts', 'status', 'rounding'])
            ->where('bill_number', $slug)
            ->firstOrFail();

        if ($bill->status && !in_array($bill->status->slug, ['pending', 'draft'])) {
            return back()->with('error', 'Tagihan yang sudah disetujui atau diproses tidak dapat diedit!');
        }

        $companies      = \App\Models\Company::all();
        $taxes          = \App\Models\Tax::where('is_active', true)->orderBy('name')->get();
        $currencies     = \App\Models\Currency::where('is_active', true)->orderBy('name')->get();
        $vendors        = \App\Models\Vendor::orderBy('name')->get();
        $chargeTypes    = \App\Models\ChargeType::where('is_active', true)->orderBy('name')->get();
        $discountTypes  = \App\Models\DiscountType::where('is_active', true)->orderBy('name')->get();
        $roundingConfig = RoundingService::getConfig();

        $opexItems = \App\Models\Item::whereNotIn('item_type_code', ['AST', 'STK'])
            ->orWhereNull('item_type_code')
            ->orderBy('name')
            ->get();

        $attachments = \DB::table('bill_attachments')->where('bill_request_id', $bill->id)->get();

        $customWorkflows    = [];
        $selectedWorkflowId = null;

        if (class_exists('\App\Models\ApprovalWorkflow')) {
            $customWorkflows = \App\Models\ApprovalWorkflow::with('steps')
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->where('document_type', 'like', '%BillRequest%')
                      ->orWhere('document_type', 'like', '%OPEX%')
                      ->orWhere('document_type', 'like', '%bill%');
                })->get();

            $customLog = \App\Models\History::where('record_id', $bill->id)
                ->whereIn('record_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX'])
                ->where('action', 'SYSTEM')
                ->where('note', 'like', '%Rute Persetujuan Khusus:%')
                ->orderBy('id', 'desc')
                ->first();

            $standardLog = \App\Models\History::where('record_id', $bill->id)
                ->whereIn('record_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX'])
                ->where('action', 'SYSTEM')
                ->where('note', 'like', '%Standar%')
                ->orderBy('id', 'desc')
                ->first();

            $activeLog = null;
            if ($customLog && $standardLog) {
                $activeLog = ($customLog->id > $standardLog->id) ? $customLog : null;
            } elseif ($customLog) {
                $activeLog = $customLog;
            }

            if (!$activeLog && !$standardLog) {
                $recurringLog = \App\Models\History::where('record_id', $bill->id)
                    ->whereIn('record_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX'])
                    ->where('action', 'CREATED')
                    ->where('note', 'like', '%Recurring dari:%')
                    ->first();

                if ($recurringLog) {
                    preg_match('/Recurring dari:\s*([^)]+)/', $recurringLog->note, $matches);
                    if (!empty($matches[1])) {
                        $parentBill = \App\Models\BillRequest::where('bill_number', trim($matches[1]))->first();
                        if ($parentBill) {
                            $parentCustomLog = \App\Models\History::where('record_id', $parentBill->id)
                                ->whereIn('record_type', [get_class($parentBill), 'App\Models\BillRequest', 'OPEX'])
                                ->where('action', 'SYSTEM')
                                ->where('note', 'like', '%Rute Persetujuan Khusus:%')
                                ->orderBy('id', 'desc')
                                ->first();

                            $parentStandardLog = \App\Models\History::where('record_id', $parentBill->id)
                                ->whereIn('record_type', [get_class($parentBill), 'App\Models\BillRequest', 'OPEX'])
                                ->where('action', 'SYSTEM')
                                ->where('note', 'like', '%Standar%')
                                ->orderBy('id', 'desc')
                                ->first();

                            if ($parentCustomLog && $parentStandardLog) {
                                $activeLog = ($parentCustomLog->id > $parentStandardLog->id) ? $parentCustomLog : null;
                            } elseif ($parentCustomLog) {
                                $activeLog = $parentCustomLog;
                            }
                        }
                    }
                }
            }

            if ($activeLog) {
                $parts = explode('Rute Persetujuan Khusus:', $activeLog->note);
                if (count($parts) > 1) {
                    $workflowName    = trim($parts[1]);
                    $matchedWorkflow = $customWorkflows->where('name', $workflowName)->first();
                    if ($matchedWorkflow) {
                        $selectedWorkflowId = $matchedWorkflow->id;
                    }
                }
            }

            if (!$selectedWorkflowId && !$standardLog) {
                $currentApprovals = \App\Models\DocumentApproval::where('document_id', $bill->id)
                    ->whereIn('document_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX'])
                    ->orderBy('step_order', 'asc')
                    ->get();

                if ($currentApprovals->count() > 0 && $customWorkflows->count() > 0) {
                    foreach ($customWorkflows as $cw) {
                        $cwSteps = $cw->steps->sortBy('step_order')->values();
                        if ($cwSteps->count() === $currentApprovals->count() && $cwSteps->count() > 0) {
                            $isMatch = true;
                            foreach ($cwSteps as $index => $step) {
                                if ($step->role_id != $currentApprovals[$index]->role_id) {
                                    $isMatch = false;
                                    break;
                                }
                            }
                            if ($isMatch) {
                                $selectedWorkflowId = $cw->id;
                                break;
                            }
                        }
                    }
                }
            }
        }

        return view('bills.edit', compact(
            'bill',
            'companies',
            'taxes',
            'currencies',
            'vendors',
            'opexItems',
            'chargeTypes',
            'discountTypes',
            'attachments',
            'customWorkflows',
            'selectedWorkflowId',
            'roundingConfig'
        ));
    }

    // =========================================================================
    // 6. UPDATE (SIMPAN REVISI OPEX + TABEL BILL_ROUNDINGS & SEQUENTIAL APPROVAL)
    // =========================================================================
    public function update(Request $request, $slug)
    {
        $request->validate([
            'paid_by_company_id'    => 'required|exists:companies,id',
            'currency_id'           => 'required|exists:currencies,id',
            'bill_date'             => 'required|date',
            'due_date'              => 'required|date|after_or_equal:bill_date',
            'vendor_name'           => 'required|string|max:255',
            'vendor_invoice_number' => 'nullable|string|max:255',
            'account_number'        => 'nullable|string|max:255',
            'rounding_mode'         => 'nullable|in:none,up,down,nearest',
            'items'                 => 'required|array|min:1',
            'items.*.qty'           => 'required|numeric|min:0.01',
            'items.*.price'         => 'required|numeric|min:0',
        ]);

        \DB::beginTransaction();
        try {
            // 1. Ambil Data Bill Berdasarkan Slug
            $bill = \App\Models\BillRequest::where('bill_number', $slug)->firstOrFail();

            if ($bill->status && in_array(strtolower($bill->status->slug), ['paid', 'partial', 'completed'])) {
                return back()->with('error', 'Gagal! Tagihan ini sudah diproses atau dibayar.');
            }

            // 2. Siapkan Variabel Pendukung & Offset
            $currency       = \App\Models\Currency::find($request->currency_id)->code ?? 'IDR';
            $roundingConfig = RoundingService::getConfig();
            $roundingMode   = $request->input('rounding_mode') ?: ($bill->rounding_mode ?? $roundingConfig['default_mode']);
            $company        = \App\Models\Company::find($request->paid_by_company_id);
            $companyName    = $company ? $company->name : '-';

            // Tangkap Period Mode, Offset & label periode
            $periodOffset = (int) $request->input('period_offset', 0);
            $periodMode   = $request->input('period_mode', 'month');

            if ($periodMode === 'year' && $request->filled('period_year')) {
                $periodeTagihan = 'Tahun ' . $request->input('period_year');
            } elseif ($periodMode === 'range' && $request->filled('period_start') && $request->filled('period_end')) {
                $startLabel     = \Carbon\Carbon::parse($request->input('period_start') . '-01')->translatedFormat('M Y');
                $endLabel       = \Carbon\Carbon::parse($request->input('period_end') . '-01')->translatedFormat('M Y');
                $periodeTagihan = "{$startLabel} s/d {$endLabel}";
            } elseif ($periodMode === 'month' && $request->filled('period_month')) {
                $periodeTagihan = \Carbon\Carbon::parse($request->input('period_month') . '-01')->translatedFormat('F Y');
            } else {
                $periodeTagihan = \Carbon\Carbon::parse($request->bill_date)->addMonths($periodOffset)->translatedFormat('F Y');
            }

            $rawNote          = trim((string) $request->note);
            $cleanNote        = trim(preg_replace('/\[Periode:\s*[^\]]+\]/i', '', $rawNote));
            $savedDescription = $cleanNote !== ''
                ? "{$cleanNote} [Periode: {$periodeTagihan}]"
                : "[Periode: {$periodeTagihan}]";

            // Hitung ulang jadwal perulangan berikutnya berdasarkan bill_date yang baru
            $isRecurring = $request->is_recurring == '1';
            $recInterval = $isRecurring ? max(1, (int) $request->recurring_interval) : null;
            $recPeriod   = $isRecurring ? $request->recurring_period : null;
            $nextGenDate = $isRecurring
                ? \Carbon\Carbon::parse($request->bill_date)->add($recInterval, $recPeriod)->toDateString()
                : null;

            // 3. Update Data Induk Opex (Header)
            $bill->update([
                'company_id'            => $request->paid_by_company_id,
                'vendor_name'           => $request->vendor_name,
                'vendor_invoice_number' => $request->vendor_invoice_number,
                'account_number'        => $request->account_number,
                'description'           => $savedDescription,
                'invoice_date'          => $request->bill_date,
                'due_date'              => $request->due_date,
                'period_offset'         => $periodOffset,
                'currency'              => $currency,
                'rounding_mode'         => $roundingMode,
                'is_recurring'          => $isRecurring,
                'recurring_interval'    => $recInterval,
                'recurring_period'      => $recPeriod,
                'next_generation_date'  => $nextGenDate,
            ]);

            // 4. Bersihkan Relasi Lama (Termasuk catatan pembulatan di `bill_roundings`)
            BillRounding::where('bill_request_id', $bill->id)->delete();
            $bill->items()->delete();
            $bill->charges()->delete();
            $bill->discounts()->delete();

            $totalSubtotal = 0;
            $totalItemDisc = 0;
            $totalTax      = 0;
            $totalCharge   = 0;
            $totalExtDisc  = 0;
            $childRows     = [];
            $itemsInput    = array_values($request->items);

            // ==========================================
            // A. PROSES ITEM UTAMA (PEMBULATAN HANYA BARIS PERTAMA INDEX === 0)
            // ==========================================
            foreach ($itemsInput as $index => $item) {
                $qty   = (float) $item['qty'];
                $price = (float) $item['price'];
                $gross = $qty * $price;

                $discVal    = (float) ($item['discount_value'] ?? 0);
                $discType   = $item['discount_type'] ?? 'fixed';
                $discAmount = (strtoupper($discType) === 'PERCENT') ? ($gross * $discVal / 100) : $discVal;
                $dpp        = $gross - $discAmount;

                $taxVal  = (float) ($item['tax_value'] ?? 0);
                $taxType = $item['tax_type'] ?? 'percent';
                $taxId   = $item['tax_id'] ?? null;

                if ($taxId && is_numeric($taxId)) {
                    $taxMaster = \App\Models\Tax::find($taxId);
                    if ($taxMaster) {
                        $taxVal  = $taxMaster->percent;
                        $taxType = 'percent';
                    }
                } elseif ($taxId === 'MANUAL_PERCENT') {
                    $taxType = 'percent';
                }

                $taxAmount    = (strtoupper($taxType) === 'PERCENT') ? ($dpp * $taxVal / 100) : $taxVal;
                $rawItemTotal = round($dpp + $taxAmount, 2);

                // Terapkan pembulatan HANYA untuk item pertama ($index === 0) via RoundingService
                $roundDetail    = RoundingService::calculateForLine($index, $rawItemTotal, $roundingMode);
                $finalItemTotal = $roundDetail ? $roundDetail['final_amount'] : $rawItemTotal;

                $namaItemCustom = $item['name_override'] ?? $item['item_name'] ?? $item['name'] ?? 'Barang Tanpa Nama';

                // Pelacakan Kategori Master Item
                $masterItemId = null;
                if (!empty($item['item_id'])) {
                    $masterItemId = $item['item_id'];
                } elseif (!empty($item['code'])) {
                    $masterItem = \App\Models\Item::where('code', $item['code'])->first();
                    if ($masterItem) {
                        $masterItemId = $masterItem->id;
                    }
                } elseif (!empty($item['name'])) {
                    $exploded      = explode(' - ', $item['name']);
                    $potentialCode = trim($exploded[0]);
                    $masterItem    = \App\Models\Item::where('code', $potentialCode)->orWhere('name', $item['name'])->first();
                    if ($masterItem) {
                        $masterItemId = $masterItem->id;
                    }
                }

                $categoryName = 'Lainnya';
                if ($masterItemId) {
                    $masterItemData = \App\Models\Item::find($masterItemId);
                    if ($masterItemData && $masterItemData->category_id) {
                        $kategori = \DB::table('categories')->where('id', $masterItemData->category_id)->first();
                        if ($kategori) {
                            $categoryName = $kategori->name;
                        }
                    }
                }

                // SIMPAN KE DATABASE
                $savedItem = $bill->items()->create([
                    'item_id'         => $masterItemId,
                    'name'            => $namaItemCustom,
                    'description'     => $item['description'] ?? null,
                    'qty'             => $qty,
                    'price'           => $price,
                    'amount'          => $finalItemTotal,
                    'discount_type'   => $discType,
                    'discount_value'  => $discVal,
                    'discount_amount' => $discAmount,
                    'tax_id'          => is_numeric($taxId) ? $taxId : null,
                    'tax_type'        => $taxType,
                    'tax_value'       => $taxVal,
                    'tax_amount'      => $taxAmount,
                    'subtotal'        => $gross,
                ]);

                // Simpan rincian pembulatan ke tabel terpisah `bill_roundings`
                if ($roundDetail && $roundDetail['rounding_mode'] !== 'none') {
                    BillRounding::create([
                        'bill_request_id' => $bill->id,
                        'bill_item_id'    => $savedItem->id,
                        'rounding_mode'   => $roundDetail['rounding_mode'],
                        'step_value'      => $roundDetail['step_value'],
                        'raw_amount'      => $roundDetail['raw_amount'],
                        'rounding_amount' => $roundDetail['rounding_amount'],
                        'rounded_amount'  => $roundDetail['final_amount'],
                    ]);
                }

                $totalSubtotal += $savedItem->subtotal;
                $totalItemDisc += $savedItem->discount_amount;
                $totalTax      += $savedItem->tax_amount;

                // GENERATE LABEL SHEET DARI DATA DATABASE
                $infoTambahan = "";
                if ($savedItem->discount_amount > 0) {
                    $infoTambahan .= (strtoupper($savedItem->discount_type) === 'PERCENT')
                        ? " (-Disc {$savedItem->discount_value}%)"
                        : " (-Diskon Rp" . number_format($savedItem->discount_amount, 0, ',', '.') . ")";
                }
                if ($savedItem->tax_amount > 0) {
                    $infoTambahan .= (strtoupper($savedItem->tax_type) === 'PERCENT')
                        ? " (+PPN {$savedItem->tax_value}%)"
                        : " (+Pajak Rp" . number_format($savedItem->tax_amount, 0, ',', '.') . ")";
                }

                $dppSheet = $savedItem->subtotal - $savedItem->discount_amount;

                $childRows[] = [
                    \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                    $companyName,
                    $request->vendor_name,
                    "  ↳ [Item] " . $namaItemCustom . " (Periode: " . $periodeTagihan . ")" . $infoTambahan,
                    $categoryName,
                    $dppSheet,
                    $savedItem->tax_amount,
                    $savedItem->amount,
                    $request->vendor_invoice_number ?? '-',
                    $request->account_number ?? '-',
                    $bill->bill_number,
                    auth()->user()->name ?? 'System',
                    '-',
                    $item['description'] ?? '-',
                ];
            }

            // ==========================================
            // B. PROSES BIAYA TAMBAHAN (CHARGES)
            // ==========================================
            if ($request->has('charges')) {
                foreach ($request->charges as $charge) {
                    if (!empty($charge['charge_type_id']) && $charge['amount'] > 0) {
                        $savedCharge = $bill->charges()->create([
                            'charge_type_id' => $charge['charge_type_id'],
                            'amount'         => $charge['amount'],
                            'note'           => $charge['note'] ?? null,
                        ]);

                        $totalCharge += $savedCharge->amount;

                        $chargeType = \DB::table('charge_types')->where('id', $savedCharge->charge_type_id)->first();
                        $chargeName = $chargeType ? $chargeType->name : 'Biaya Tambahan';
                        $note       = !empty($savedCharge->note) ? ' (' . $savedCharge->note . ')' : '';

                        $childRows[] = [
                            \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                            $companyName,
                            $request->vendor_name,
                            "  ↳ [+] " . $chargeName . $note,
                            'Biaya Tambahan',
                            $savedCharge->amount,
                            0,
                            $savedCharge->amount,
                            $request->vendor_invoice_number ?? '-',
                            $request->account_number ?? '-',
                            $bill->bill_number,
                            auth()->user()->name ?? 'System',
                            '-',
                            $savedCharge->note ?? '-',
                        ];
                    }
                }
            }

            // ==========================================
            // C. PROSES POTONGAN (DISCOUNTS KESELURUHAN)
            // ==========================================
            if ($request->has('discounts')) {
                foreach ($request->discounts as $discount) {
                    if (!empty($discount['discount_type_id']) && $discount['amount'] > 0) {
                        $savedDisc = $bill->discounts()->create([
                            'discount_type_id' => $discount['discount_type_id'],
                            'amount'           => $discount['amount'],
                            'note'             => $discount['note'] ?? null,
                        ]);

                        $totalExtDisc += $savedDisc->amount;

                        $discType = \DB::table('discount_types')->where('id', $savedDisc->discount_type_id)->first();
                        $discName = $discType ? $discType->name : 'Potongan';
                        $note     = !empty($savedDisc->note) ? ' (' . $savedDisc->note . ')' : '';

                        $childRows[] = [
                            \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                            $companyName,
                            $request->vendor_name,
                            "  ↳ [-] " . $discName . $note,
                            'Potongan / Diskon',
                            -abs($savedDisc->amount),
                            0,
                            -abs($savedDisc->amount),
                            $request->vendor_invoice_number ?? '-',
                            $request->account_number ?? '-',
                            $bill->bill_number,
                            auth()->user()->name ?? 'System',
                            '-',
                            $savedDisc->note ?? '-',
                        ];
                    }
                }
            }

            // ==========================================
            // 5. KALKULASI GRAND TOTAL (Jumlah seluruh item + biaya - potongan)
            // ==========================================
            $sumItemsAmount = (float) $bill->items()->sum('amount');
            $grandTotal     = max(0, $sumItemsAmount + $totalCharge - $totalExtDisc);

            // Cek Pajak & Diskon Global dari Form
            $globalTaxValue  = (float) $request->input('global_tax_value', 0);
            $globalTaxType   = $request->input('global_tax_type', 'PERCENT');
            $globalTaxLabel  = "";
            $globalTaxAmount = 0;

            if ($globalTaxValue > 0) {
                if (strtoupper($globalTaxType) === 'PERCENT') {
                    $dppAwal         = $totalSubtotal - $totalItemDisc;
                    $globalTaxAmount = ($dppAwal * $globalTaxValue) / 100;
                    $globalTaxLabel  = " (+PPN Global {$globalTaxValue}%)";
                } else {
                    $globalTaxAmount = $globalTaxValue;
                    $globalTaxLabel  = " (+Pajak Global Rp" . number_format($globalTaxAmount, 0, ',', '.') . ")";
                }

                $grandTotal += $globalTaxAmount;
                $totalTax   += $globalTaxAmount;
            }

            $globalDiscValue  = (float) $request->input('global_discount_value', 0);
            $globalDiscType   = $request->input('global_discount_type', 'PERCENT');
            $globalDiscLabel  = "";
            $globalDiscAmount = 0;

            if ($globalDiscValue > 0) {
                if (strtoupper($globalDiscType) === 'PERCENT') {
                    $dppAwal          = $totalSubtotal - $totalItemDisc;
                    $globalDiscAmount = ($dppAwal * $globalDiscValue) / 100;
                    $globalDiscLabel  = " (-Disc Global {$globalDiscValue}%)";
                } else {
                    $globalDiscAmount = $globalDiscValue;
                    $globalDiscLabel  = " (-Disc Global Rp" . number_format($globalDiscAmount, 0, ',', '.') . ")";
                }

                $grandTotal     = max(0, $grandTotal - $globalDiscAmount);
                $totalItemDisc += $globalDiscAmount;
            }

            $grandTotal = round($grandTotal, 2);

            $bill->update([
                'subtotal'       => $totalSubtotal,
                'total_discount' => $totalItemDisc + $totalExtDisc,
                'total_tax'      => $totalTax,
                'total_charge'   => $totalCharge,
                'rounding_mode'  => $roundingMode,
                'amount'         => $grandTotal,
            ]);

            // ==========================================
            // 6. MEMBUAT BARIS INDUK GOOGLE SHEET (PARENT)
            // ==========================================
            $judulParent   = "⭐ GRAND TOTAL" . $globalTaxLabel . $globalDiscLabel;
            $catatanParent = trim(($cleanNote !== '' ? $cleanNote . ' ' : '') . "(Periode: " . $periodeTagihan . ")");

            $parentRow = [
                \Carbon\Carbon::parse($request->bill_date)->format('d-M-Y'),
                $companyName,
                $request->vendor_name,
                $judulParent,
                "SUMMARY",
                ($totalSubtotal - $totalItemDisc + $totalCharge - $totalExtDisc),
                $totalTax,
                $grandTotal,
                $request->vendor_invoice_number ?? '-',
                $request->account_number ?? '-',
                $bill->bill_number,
                auth()->user()->name ?? 'System',
                $catatanParent,
                '-',
            ];

            $googleSheetRows = array_merge([$parentRow], $childRows);

            // ==========================================
            // 7. HANDLE ATTACHMENTS (Jika Ada File Baru/Hapus)
            // ==========================================
            if ($request->hasFile('attachments')) {
                $basePath       = \DB::table('system_settings')->where('setting_key', 'path_bills_opex')->value('setting_value') ?: 'attachments/opex';
                $safeBillNumber = str_replace(['/', '\\'], '-', $bill->bill_number);
                $storagePath    = $basePath . '/' . $safeBillNumber;

                foreach ($request->file('attachments') as $file) {
                    $originalName = $file->getClientOriginalName();
                    $path         = $file->storeAs($storagePath, time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName), 'public');

                    \DB::table('bill_attachments')->insert([
                        'bill_request_id' => $bill->id,
                        'file_name'       => $originalName,
                        'file_path'       => str_replace('\\', '/', $path),
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ]);
                }
            }

            if ($request->has('delete_media')) {
                foreach ($request->delete_media as $mediaId) {
                    $attachment = \DB::table('bill_attachments')->where('id', $mediaId)->first();
                    if ($attachment) {
                        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($attachment->file_path)) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($attachment->file_path);
                        }
                        \DB::table('bill_attachments')->where('id', $mediaId)->delete();
                    }
                }
            }

            // ==========================================
            // 8. LOG HISTORY & WORKFLOW APPROVAL (SEQUENTIAL MURNI)
            // ==========================================
            $formattedTotalLog = ($roundingMode === 'none' && floor($grandTotal) != $grandTotal)
                ? number_format($grandTotal, 2, ',', '.')
                : number_format($grandTotal, 0, ',', '.');

            $this->logHistory($bill, 'UPDATED', "Merevisi dokumen Opex (Periode: {$periodeTagihan}). Total Baru: {$currency} {$formattedTotalLog}");

            // Hapus workflow lama
            \App\Models\DocumentApproval::where('document_id', $bill->id)
                ->whereIn('document_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX'])
                ->delete();

            $customWorkflowId = $request->input('custom_workflow_id');
            $needsApproval    = false;

            if ($customWorkflowId) {
                $workflow = \App\Models\ApprovalWorkflow::with('steps')->find($customWorkflowId);
                if ($workflow && $workflow->steps->count() > 0) {
                    $isFirstStep = true;

                    foreach ($workflow->steps->sortBy('step_order') as $step) {
                        \App\Models\DocumentApproval::create([
                            'document_id'          => $bill->id,
                            'document_type'        => get_class($bill),
                            'role_id'              => $step->role_id,
                            'target_department_id' => $step->target_department_id ?? $step->department_id ?? null,
                            'user_id'              => $step->user_id ?? $step->specific_user_id ?? $step->approver_id ?? null,
                            'step_order'           => $step->step_order,
                            'status'               => $isFirstStep ? 'PENDING' : 'WAITING',
                        ]);
                        $isFirstStep = false;
                    }
                    $needsApproval = true;
                    $this->logHistory($bill, 'SYSTEM', "Revisi menggunakan Rute Persetujuan Khusus: " . $workflow->name);
                }
            } else {
                $needsApproval = \App\Services\ApprovalService::generateWorkflow($bill);
                if ($needsApproval) {
                    $allAppr = \App\Models\DocumentApproval::where('document_id', $bill->id)
                        ->whereIn('document_type', [get_class($bill), 'OPEX', 'BillRequest'])
                        ->orderBy('step_order', 'asc')
                        ->get();

                    $isFirstStep = true;
                    foreach ($allAppr as $ap) {
                        $ap->update(['status' => $isFirstStep ? 'PENDING' : 'WAITING']);
                        $isFirstStep = false;
                    }
                    $this->logHistory($bill, 'SYSTEM', "Revisi menggunakan Rute Persetujuan Departemen Standar.");
                }
            }

            if ($needsApproval) {
                $bill->update(['status_id' => $this->getStatusId('pending') ?? 1]);
            } else {
                $bill->update(['status_id' => $this->getStatusId('approved') ?? 3]);
            }

            \DB::commit();

            // ==========================================
            // 9. SINKRONISASI GOOGLE SHEET
            // ==========================================
            \App\Jobs\SyncBillToGoogleSheet::dispatch($bill->refresh());

            // ==========================================
            // 10. PICU GENERATOR JIKA BACKDATE & RECURRING
            // ==========================================
            if ($isRecurring && $nextGenDate && \Carbon\Carbon::parse($nextGenDate)->lte(now()->startOfDay())) {
                \Artisan::queue('bills:generate-recurring');
            }

            return redirect()->route('bills.show', $bill->bill_number)->with('success', "Tagihan berhasil diperbarui!");

        } catch (\Exception $e) {
            \DB::rollback();
            return back()->withInput()->with('error', 'Gagal update tagihan: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 7. APPROVE (WORKFLOW DINAMIS BERBASIS SLUG & SEQUENTIAL MURNI)
    // =========================================================================
    public function approve($slug)
    {
        \DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::with('status')->where('bill_number', $slug)->firstOrFail();
            $pembuatTagihan = \App\Models\User::find($bill->user_id);

            foreach (auth()->user()->unreadNotifications as $notification) {
                if (isset($notification->data['url']) && str_contains($notification->data['url'], route('bills.show', $bill->bill_number))) {
                    $notification->markAsRead();
                }
            }

            if ($bill->status && $bill->status->slug !== 'pending' && $bill->status->slug !== 'partial_approved') {
                return back()->with('error', 'Tagihan ini sudah diproses sebelumnya.');
            }

            if (!$this->checkIsApprover($bill)) {
                return back()->with('error', 'Akses Ditolak: Anda tidak memiliki wewenang untuk menyetujui OPEX ini.');
            }

            $currentApproval = \App\Models\DocumentApproval::with('role')
                ->where('document_id', $bill->id)
                ->whereIn('document_type', ['App\Models\BillRequest', 'OPEX', 'BillRequest', get_class($bill)])
                ->where('status', 'PENDING')
                ->orderBy('step_order', 'asc')
                ->first();

            if (!$currentApproval) {
                $isSuperAdmin = auth()->id() === 1 || auth()->user()->hasAnyRole(['Super Administrator', 'Super Admin', 'super-admin']);
                if (!$isSuperAdmin) {
                    return back()->with('error', 'Tidak ada antrean persetujuan yang aktif untuk Anda.');
                }

                $bill->update(['status_id' => $this->getStatusId('approved'), 'current_approval_level' => 99]);
                $this->logHistory($bill, 'APPROVED', 'Disetujui Langsung secara mutlak oleh Super Admin (Bypass Mode).');
                \DB::commit();

                if ($pembuatTagihan && class_exists('\App\Notifications\DocumentApprovalNotification')) {
                    $pembuatTagihan->notify(new \App\Notifications\DocumentApprovalNotification('Tagihan OPEX Disetujui Final 🎉', "Hore! Tagihan OPEX Nomor {$bill->bill_number} telah disetujui secara mutlak (Bypass).", route('bills.show', $bill->bill_number)));
                }

                return back()->with('success', 'Hore! Tagihan OPEX berhasil disetujui secara FINAL (Bypass)!');
            }

            $approverRoleName = $currentApproval->role ? $currentApproval->role->name : 'Atasan';

            if ($currentApproval->user_id) {
                $specificUser = \App\Models\User::find($currentApproval->user_id);
                if ($specificUser) {
                    $approverRoleName = $specificUser->name . ' (' . $approverRoleName . ')';
                }
            }

            $currentApproval->update(['status' => 'APPROVED', 'approved_by' => auth()->id(), 'approved_at' => now()]);
            $bill->update(['current_approval_level' => $currentApproval->step_order]);

            $nextApproval = \App\Models\DocumentApproval::with('role')
                ->where('document_id', $bill->id)
                ->whereIn('document_type', ['App\Models\BillRequest', 'OPEX', 'BillRequest', get_class($bill)])
                ->where('status', 'WAITING')
                ->orderBy('step_order', 'asc')
                ->first();

            $actionText = 'Disetujui (' . strtoupper($approverRoleName) . ')';
            $catatan = "Tagihan disetujui pada tahap ini oleh " . auth()->user()->name . ".\n";

            if ($nextApproval) {
                $nextApproval->update(['status' => 'PENDING']);
                $nextRoleName = $nextApproval->role ? $nextApproval->role->name : 'Atasan Berikutnya';

                $nextUid = $nextApproval->user_id ?? $nextApproval->specific_user_id ?? $nextApproval->approver_id ?? null;
                if (!empty($nextUid)) {
                    $nextApproverUser = \App\Models\User::find($nextUid);
                    if ($nextApproverUser) {
                        $nextRoleName = $nextApproverUser->name;
                        if (class_exists('\App\Notifications\DocumentApprovalNotification')) {
                            $nextApproverUser->notify(new \App\Notifications\DocumentApprovalNotification('OPEX Butuh Persetujuan 📝', "Tagihan OPEX Nomor {$bill->bill_number} telah disetujui lapis sebelumnya dan kini butuh persetujuan khusus Anda.", route('bills.show', $bill->bill_number)));
                        }
                    }
                } else {
                    $nextApprovers = \App\Models\User::whereHas('roles', function($q) use ($nextRoleName) {
                        $q->where('name', $nextRoleName);
                    })->get();

                    foreach ($nextApprovers as $approver) {
                        if (class_exists('\App\Notifications\DocumentApprovalNotification')) {
                            $approver->notify(new \App\Notifications\DocumentApprovalNotification('OPEX Butuh Persetujuan Lapis Lanjutan 📝', "Tagihan OPEX Nomor {$bill->bill_number} telah disetujui lapis sebelumnya dan kini butuh persetujuan Anda sebagai {$nextRoleName}.", route('bills.show', $bill->bill_number)));
                        }
                    }
                }

                $bill->update(['status_id' => $this->getStatusId('pending')]);
                $catatan .= "Diteruskan ke: **" . strtoupper($nextRoleName) . "**\n";
                $successMsg = "Disetujui! Dokumen telah diteruskan ke {$nextRoleName}.";
            } else {
                $bill->update(['status_id' => $this->getStatusId('approved')]);
                $actionText = 'Disetujui Final';
                $catatan .= "Persetujuan Matriks telah SELESAI. Siap dibayarkan.\n";
                $successMsg = "Hore! Tagihan OPEX telah disetujui secara FINAL!";

                if ($pembuatTagihan && class_exists('\App\Notifications\DocumentApprovalNotification')) {
                    $pembuatTagihan->notify(new \App\Notifications\DocumentApprovalNotification('OPEX Disetujui Final 🎉', "Hore! Tagihan OPEX Nomor {$bill->bill_number} telah DISETUJUI SECARA FINAL dan siap diproses pembayarannya oleh Tim Finance.", route('bills.show', $bill->bill_number)));
                }

                $timFinance = \App\Models\User::whereHas('roles', function($q) {
                    $q->whereIn('name', ['Finance', 'Super Admin', 'Super Administrator', 'super-admin']);
                })->get();

                foreach ($timFinance as $finance) {
                    if (class_exists('\App\Notifications\DocumentApprovalNotification')) {
                        $finance->notify(new \App\Notifications\DocumentApprovalNotification('OPEX Baru Siap Dibayar 💰', "Tagihan OPEX Nomor {$bill->bill_number} telah disetujui final dan siap diproses ke tahap pembayaran.", route('bills.show', $bill->bill_number)));
                    }
                }
            }

            $this->logHistory($bill, $actionText, $catatan);
            \DB::commit();
            return back()->with('success', $successMsg);
        } catch (\Exception $e) {
            \DB::rollback();
            return back()->with('error', 'Terjadi kesalahan sistem: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 8. REJECT, PRINT, DESTROY ATTACHMENT & DESTROY BILL
    // =========================================================================
    public function reject(Request $request, $slug)
    {
        $request->validate(['rejection_reason' => 'required|string|min:5']);
        DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::with('status')->where('bill_number', $slug)->firstOrFail();
            $currentApproval = \App\Models\DocumentApproval::where('document_id', $bill->id)->where('status', 'PENDING')->first();
            if ($currentApproval) {
                $currentApproval->update(['status' => 'REJECTED', 'approved_by' => auth()->id(), 'approved_at' => now()]);
            }

            $bill->update([
                'status_id' => $this->getStatusId('rejected'),
                'rejection_reason' => $request->rejection_reason,
                'current_approval_level' => 0
            ]);
            $this->logHistory($bill, 'REJECTED', "Ditolak oleh " . auth()->user()->name . ". Alasan: {$request->rejection_reason}");

            \App\Jobs\SyncBillToGoogleSheet::dispatch($bill->refresh(), 'DELETE');

            DB::commit();
            return back()->with('error', 'Tagihan OPEX telah ditolak.');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', $e->getMessage());
        }
    }

    public function print($id)
    {
        $bill = \App\Models\BillRequest::with(['user', 'company', 'items', 'media', 'rounding'])->findOrFail($id);
        return view('bills.print', compact('bill'));
    }

    public function printPdf($slug)
    {
        $bill = \App\Models\BillRequest::with(['items', 'company', 'user', 'charges.chargeType', 'discounts.discountType', 'rounding'])
            ->where('bill_number', $slug)
            ->firstOrFail();
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('bills.print_pdf', compact('bill'))->setPaper('A4', 'portrait');
        return $pdf->stream('Tagihan_Opex_' . str_replace('/', '_', $bill->bill_number) . '.pdf');
    }

    public function destroyAttachment($slug, $attachmentId)
    {
        try {
            $attachment = \DB::table('bill_attachments')->where('id', $attachmentId)->first();
            if ($attachment) {
                if (\Storage::disk('public')->exists($attachment->file_path)) {
                    \Storage::disk('public')->delete($attachment->file_path);
                }
                \DB::table('bill_attachments')->where('id', $attachmentId)->delete();
            }
            return back()->with('success', 'File lampiran berhasil dihapus secara permanen!');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus lampiran: ' . $e->getMessage());
        }
    }

    public function destroy($slug)
    {
        \DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::where('bill_number', $slug)->firstOrFail();

            if ($bill->status && in_array(strtolower($bill->status->slug), ['approved', 'paid', 'partial', 'completed'])) {
                return back()->with('error', 'Gagal! Tagihan yang sudah disetujui atau dibayar tidak dapat dihapus.');
            }

            $billCopy = clone $bill;

            $attachments = \DB::table('bill_attachments')->where('bill_request_id', $bill->id)->get();
            foreach ($attachments as $attachment) {
                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($attachment->file_path)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($attachment->file_path);
                }
            }
            \DB::table('bill_attachments')->where('bill_request_id', $bill->id)->delete();

            BillRounding::where('bill_request_id', $bill->id)->delete();
            $bill->items()->delete();
            $bill->charges()->delete();
            $bill->discounts()->delete();
            \App\Models\DocumentApproval::where('document_id', $bill->id)
                ->whereIn('document_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX', 'BillRequest'])
                ->delete();

            if (method_exists($bill, 'histories')) {
                $bill->histories()->delete();
            }

            $bill->delete();

            \DB::commit();

            \App\Jobs\SyncBillToGoogleSheet::dispatch($billCopy, 'DELETE');

            return redirect()->route('bills.index')->with('success', "Tagihan {$billCopy->bill_number} berhasil dihapus sepenuhnya.");

        } catch (\Exception $e) {
            \DB::rollback();
            return back()->with('error', 'Gagal menghapus tagihan: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 9. LAMPIRAN SUSULAN, VOID PAYMENT, VOID BILL, MARK AS PAID
    // =========================================================================
    public function addLateAttachment(Request $request, $slug)
    {
        $request->validate([
            'attachments'   => 'required|array',
            'attachments.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::where('bill_number', $slug)->firstOrFail();

            $basePath = \DB::table('system_settings')->where('setting_key', 'path_bills_opex')->value('setting_value') ?: 'attachments/opex';
            $safeBillNumber = str_replace(['/', '\\'], '-', $bill->bill_number);
            $storagePath = $basePath . '/' . $safeBillNumber;

            foreach ($request->file('attachments') as $file) {
                $originalName = $file->getClientOriginalName();
                $path = $file->storeAs($storagePath, time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName), 'public');

                \DB::table('bill_attachments')->insert([
                    'bill_request_id' => $bill->id,
                    'file_name'       => $originalName,
                    'file_path'       => str_replace('\\', '/', $path),
                    'created_at'      => now(),
                    'updated_at'      => now()
                ]);
            }

            $this->logHistory($bill, 'UPLOAD SUSULAN', 'Staf menambahkan dokumen/bukti lampiran susulan setelah tagihan berstatus Lunas.');

            DB::commit();
            return back()->with('success', 'Lampiran bukti susulan berhasil ditambahkan!');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal mengunggah lampiran: ' . $e->getMessage());
        }
    }

    public function uploadAttachment(Request $request, $billNumber)
    {
        $bill = BillRequest::where('bill_number', $billNumber)->firstOrFail();

        $request->validate([
            'attachments'   => 'required|array|min:1',
            'attachments.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        try {
            $uploadedCount = 0;

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('bill_attachments', 'public');

                    if (Schema::hasTable('bill_attachments')) {
                        DB::table('bill_attachments')->insert([
                            'bill_request_id' => $bill->id,
                            'file_name'       => $file->getClientOriginalName(),
                            'file_path'       => $path,
                            'created_at'      => now(),
                            'updated_at'      => now(),
                        ]);
                    } elseif (method_exists($bill, 'addMedia')) {
                        $bill->addMedia(storage_path('app/public/' . $path))
                            ->usingName($file->getClientOriginalName())
                            ->toMediaCollection('attachments');
                    }

                    $uploadedCount++;
                }
            }

            if (function_exists('activity')) {
                activity()
                    ->performedOn($bill)
                    ->causedBy(auth()->user())
                    ->log("Mengunggah {$uploadedCount} lampiran susulan pada tagihan {$bill->bill_number}");
            }

            return back()->with('success', "{$uploadedCount} file lampiran susulan berhasil ditambahkan tanpa mereset status approval.");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal mengunggah lampiran: ' . $e->getMessage());
        }
    }

    public function markAsPaid($id)
    {
        $bill = \App\Models\BillRequest::findOrFail($id);

        if ($bill->status !== 'APPROVED') {
            return back()->with('error', 'Tagihan harus disetujui terlebih dahulu sebelum ditandai lunas.');
        }

        DB::beginTransaction();
        try {
            $updateData = ['status' => 'PAID'];

            if ($bill->is_recurring && $bill->type == 'ROUTINE') {
                $updateData['next_generation_date'] = now()->addMonths($bill->recurring_period);
            }

            $bill->update($updateData);
            $this->logHistory($bill, 'Menandai Pembayaran Lunas', 'Finance telah mengonfirmasi pembayaran selesai.');

            DB::commit();
            return redirect()->route('bills.show', $bill->id)->with('success', 'Tagihan berhasil ditandai sebagai PAID.');

        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    public function voidPayment(Request $request, $slug)
    {
        $userRoles = auth()->user()->getRoleNames()->toArray();
        $canVoid = in_array('Super Administrator', $userRoles) || in_array('Super Admin', $userRoles) || in_array('manager', array_map('strtolower', $userRoles)) || auth()->id() === 1;

        if (!$canVoid) {
            abort(403, 'Anda tidak memiliki wewenang untuk membatalkan pembayaran ini.');
        }

        $request->validate([
            'void_reason' => 'required|string|min:10'
        ]);

        DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::with('status')->where('bill_number', $slug)->firstOrFail();

            $currentStatusSlug = strtolower(optional($bill->status)->slug ?? (string) $bill->status);
            if (!in_array($currentStatusSlug, ['paid', 'lunas'])) {
                return back()->with('error', 'Hanya tagihan berstatus LUNAS (PAID) yang bisa dibatalkan.');
            }

            $bill->update([
                'status'    => 'APPROVED',
                'status_id' => $this->getStatusId('approved')
            ]);

            $this->logHistory($bill, 'PEMBAYARAN DIBATALKAN (VOID)', 'Pembayaran telah ditarik kembali/dibatalkan. Alasan: ' . $request->void_reason);

            \App\Jobs\SyncBillToGoogleSheet::dispatch($bill->refresh(), 'DELETE');

            DB::commit();
            return redirect()->route('bills.show', $bill->bill_number)->with('success', 'Pembayaran berhasil dibatalkan. Tagihan kembali berstatus APPROVED.');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal membatalkan pembayaran: ' . $e->getMessage());
        }
    }

    public function voidBill(Request $request, $slug)
    {
        $userRoles = auth()->user()->getRoleNames()->toArray();
        $isSuperAdmin = in_array('Super Administrator', $userRoles) || in_array('Super Admin', $userRoles) || auth()->id() === 1;

        if (!$isSuperAdmin) {
            abort(403, 'Hanya Super Admin yang berhak membatalkan keseluruhan tagihan.');
        }

        $request->validate([
            'void_reason' => 'required|string|min:5'
        ]);

        DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::where('bill_number', $slug)->firstOrFail();

            $statusSlug = strtolower(optional($bill->status)->slug);
            if (in_array($statusSlug, ['paid', 'lunas', 'void', 'cancelled', 'rejected', 'partial', 'partial_paid', 'dicicil']) || strtoupper($bill->status) === 'PAID') {
                return back()->with('error', 'Aksi Ditolak: Tagihan yang sudah memiliki riwayat pembayaran (Lunas/Dicicil) tidak dapat di-Void secara sepihak.');
            }

            \App\Models\DocumentApproval::where('document_id', $bill->id)
                ->whereIn('document_type', ['OPEX', 'App\Models\BillRequest'])
                ->delete();

            $bill->update([
                'status'           => 'VOID',
                'status_id'        => $this->getStatusId('void') ?? $this->getStatusId('cancelled'),
                'rejection_reason' => 'VOIDED: ' . $request->void_reason
            ]);

            $this->logHistory($bill, 'TAGIHAN DIBATALKAN (VOID)', "Tagihan dibatalkan secara permanen oleh Sistem/Atasan. Alasan: " . $request->void_reason);

            \App\Jobs\SyncBillToGoogleSheet::dispatch($bill->refresh(), 'DELETE');

            DB::commit();
            return redirect()->route('bills.show', $bill->bill_number)->with('success', 'Tagihan berhasil dibatalkan secara permanen (VOID).');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal melakukan Void: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 10. GANTI PIC & STOP RECURRING
    // =========================================================================
    public function changePic(Request $request, $slug)
    {
        $request->validate(['new_user_id' => 'required|exists:users,id']);

        \DB::beginTransaction();
        try {
            $bill = \App\Models\BillRequest::with(['items.item', 'charges.chargeType', 'discounts.discountType', 'company'])->where('bill_number', $slug)->firstOrFail();

            $oldUser = \App\Models\User::find($bill->user_id);
            $newUser = \App\Models\User::find($request->new_user_id);

            $bill->update(['user_id' => $newUser->id]);
            $this->logHistory($bill, 'GANTI PIC', "Kepemilikan tagihan ini dialihkan dari **" . ($oldUser->name ?? 'Unknown') . "** menjadi **" . $newUser->name . "**.");

            $recurringLog = \App\Models\History::where('record_id', $bill->id)
                ->whereIn('record_type', [get_class($bill), 'App\Models\BillRequest', 'OPEX'])
                ->where('action', 'CREATED')
                ->where('note', 'like', '%Recurring dari:%')
                ->first();

            if ($recurringLog) {
                preg_match('/Recurring dari:\s*([^)]+)/', $recurringLog->note, $matches);
                if (!empty($matches[1])) {
                    $parentBillNumber = trim($matches[1]);
                    $parentBill = \App\Models\BillRequest::where('bill_number', $parentBillNumber)->first();

                    if ($parentBill && $parentBill->is_recurring) {
                        $parentBill->update(['user_id' => $newUser->id]);
                        $this->logHistory($parentBill, 'GANTI PIC (SINKRONISASI)', "Sistem mendeteksi pergantian PIC pada tagihan anak ({$bill->bill_number}). Kepemilikan tagihan Master (Induk) ini otomatis dialihkan ke **" . $newUser->name . "**. Tagihan berulang berikutnya akan menggunakan nama PIC baru.");
                    }
                }
            }

            \App\Jobs\SyncBillToGoogleSheet::dispatch($bill->refresh());

            \DB::commit();
            return back()->with('success', 'Penanggung Jawab (PIC) berhasil dialihkan ke ' . $newUser->name . ' dan tersinkronisasi ke Sheet!');
        } catch (\Exception $e) {
            \DB::rollback();
            return back()->with('error', 'Gagal mengalihkan PIC: ' . $e->getMessage());
        }
    }

    public function stopRecurring(Request $request, $slug)
    {
        try {
            $bill = \App\Models\BillRequest::where('bill_number', $slug)->firstOrFail();

            if (!$bill->is_recurring) {
                return back()->with('error', 'Tagihan ini bukan tagihan berulang.');
            }

            $bill->update([
                'is_recurring'         => false,
                'next_generation_date' => null
            ]);

            $this->logHistory($bill, 'STOP LANGGANAN', 'Siklus tagihan berulang telah dihentikan oleh pengguna. Sistem tidak akan meng-generate tagihan ini lagi di masa depan.');

            return back()->with('success', 'Siklus langganan berhasil dihentikan!');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghentikan langganan: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 11. CETAK BPR (BANK PAYMENT REQUEST)
    // =========================================================================
    public function printBpr(Request $request, $slug)
    {
        return \App\Services\BprPrintService::stream(
            'opex',
            $slug,
            $request->query('type', 'digital'),
            $request->query('format', 'standar'),
            false
        );
    }

    public function printBprDetail(Request $request, $slug)
    {
        return \App\Services\BprPrintService::stream(
            'opex',
            $slug,
            $request->query('type', 'digital'),
            'detail',
            false
        );
    }

    public function printBprWithAttachments(Request $request, $slug)
    {
        return \App\Services\BprPrintService::stream(
            'opex',
            $slug,
            $request->query('type', 'digital'),
            $request->query('format', 'standar'),
            true
        );
    }

    public function printBprManual($slug)
    {
        $bill = \App\Models\BillRequest::with(['items.item', 'user.department', 'company', 'documentApprovals.role', 'documentApprovals.user', 'rounding'])
            ->where('bill_number', $slug)->firstOrFail();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('bills.pdf_bpr_manual', compact('bill'))->setPaper('a4', 'portrait');
        return $pdf->stream('BPR_Manual_' . str_replace('/', '_', $bill->bill_number) . '.pdf');
    }

    public function printBprDigital($slug)
    {
        $bill = \App\Models\BillRequest::with(['items.item', 'user.department', 'company', 'documentApprovals.role', 'documentApprovals.user', 'rounding'])
            ->where('bill_number', $slug)->firstOrFail();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('bills.pdf_bpr_digital', compact('bill'))->setPaper('a4', 'portrait');
        return $pdf->stream('BPR_Digital_' . str_replace('/', '_', $bill->bill_number) . '.pdf');
    }

    // =========================================================================
    // 12. MATRIKS & MONITORING TAGIHAN OPEX BERULANG
    // =========================================================================
    public function recurringMatrix(Request $request)
    {
        $invoiceYears = \App\Models\BillRequest::whereNotNull('invoice_date')
            ->selectRaw('DISTINCT YEAR(invoice_date) as y')
            ->pluck('y')
            ->map(fn($v) => (int) $v);

        $dueYears = \App\Models\BillRequest::whereNotNull('due_date')
            ->selectRaw('DISTINCT YEAR(due_date) as y')
            ->pluck('y')
            ->map(fn($v) => (int) $v);

        $availableYears = $invoiceYears->merge($dueYears)
            ->filter(fn($y) => $y > 0)
            ->unique()
            ->sortDesc()
            ->values();

        $currentYear  = (int) date('Y');
        $currentMonth = (int) date('n');

        $defaultYear = $availableYears->contains($currentYear)
            ? $currentYear
            : ($availableYears->first() ?? $currentYear);

        if ($availableYears->isEmpty()) {
            $availableYears = collect([$currentYear]);
        }

        $year  = (int) $request->input('year', $defaultYear);
        $month = $request->has('month')
            ? ($request->input('month') === 'all' ? null : (int) $request->input('month'))
            : $currentMonth;

        $companyId   = $request->input('company_id');
        $vendorName  = trim((string) $request->input('vendor'));
        $itemSearch  = trim((string) $request->input('item_search'));
        $cycleStatus = $request->input('cycle_status', 'all');

        $user         = auth()->user();
        $userRoleIds  = $user->roles->pluck('id')->toArray();
        $isSuperAdmin = $user->hasAnyRole(['Super Admin', 'Super Administrator', 'super-admin']) || $user->id === 1;

        $billCols = \Illuminate\Support\Facades\Schema::getColumnListing('bill_requests');

        $query = \App\Models\BillRequest::with(['company', 'user', 'status', 'items.item'])
            ->where(function ($q) use ($billCols) {
                $q->where('is_recurring', true)
                  ->orWhere('description', 'like', '%otomatis%')
                  ->orWhere('description', 'like', '%recurring%')
                  ->orWhereHas('histories', function ($qh) {
                      $qh->where('note', 'like', '%Recurring dari:%')
                         ->orWhere('action', 'STOP LANGGANAN');
                  });

                if (in_array('parent_id', $billCols)) {
                    $q->orWhereNotNull('parent_id');
                }
                if (in_array('notes', $billCols)) {
                    $q->orWhere('notes', 'like', '%Recurring dari:%')
                      ->orWhere('notes', 'like', '%otomatis%');
                }
            })
            ->whereHas('status', function ($q) {
                $q->whereNotIn('slug', ['void', 'cancelled', 'rejected']);
            });

        if (!$isSuperAdmin) {
            $query->where(function ($q) use ($user, $userRoleIds) {
                $q->where('bill_requests.user_id', $user->id)
                  ->orWhereExists(function ($subQuery) use ($user, $userRoleIds) {
                      $subQuery->select(\DB::raw(1))
                               ->from('document_approvals')
                               ->whereColumn('document_approvals.document_id', 'bill_requests.id')
                               ->whereIn('document_approvals.document_type', [\App\Models\BillRequest::class, 'OPEX', 'BillRequest'])
                               ->where(function ($apprQ) use ($user, $userRoleIds) {
                                   $apprQ->where('document_approvals.user_id', $user->id)
                                         ->orWhere('document_approvals.approved_by', $user->id);
                                   if (!empty($userRoleIds)) {
                                       $apprQ->orWhere(function ($roleQ) use ($user, $userRoleIds) {
                                           $roleQ->whereNull('document_approvals.user_id')
                                                 ->whereIn('document_approvals.role_id', $userRoleIds);
                                       });
                                   }
                               });
                  });
            });
        }

        if ($companyId) {
            $query->where('company_id', $companyId);
        }
        if ($vendorName !== '') {
            $query->where('vendor_name', 'like', "%{$vendorName}%");
        }
        if ($itemSearch !== '') {
            $query->where(function ($q) use ($itemSearch) {
                $q->where('title', 'like', "%{$itemSearch}%")
                  ->orWhere('account_number', 'like', "%{$itemSearch}%")
                  ->orWhere('bill_number', 'like', "%{$itemSearch}%")
                  ->orWhereHas('items', function ($qi) use ($itemSearch) {
                      $qi->where('name', 'like', "%{$itemSearch}%")
                         ->orWhere('description', 'like', "%{$itemSearch}%");
                  });
            });
        }

        $allRecurringBills = $query->orderBy('invoice_date', 'asc')->orderBy('id', 'asc')->get();

        $visibleMonths = $month ? [$month] : range(1, 12);

        $matrixGroups     = [];
        $totalsByCurrency = [];
        $unpaidByCurrency = [];

        foreach ($allRecurringBills as $bill) {
            $itemNames = $bill->items->pluck('name')->filter()->unique()->implode(', ');
            if ($itemNames === '') {
                $itemNames = trim(str_replace('Tagihan Opex - ', '', (string) $bill->title)) ?: 'Layanan Berulang';
            }

            $acctNo   = trim((string) ($bill->account_number ?? ''));
            $currCode = strtoupper(trim((string) ($bill->currency ?? 'IDR')));
            $groupKey = $bill->company_id . '|' . strtolower(trim($bill->vendor_name)) . '|' . strtolower($itemNames) . '|' . strtolower($acctNo) . '|' . $currCode;

            $statusSlug = strtolower(optional($bill->status)->slug ?? 'pending');
            $canEdit    = in_array($statusSlug, ['pending', 'draft']);

            if (!isset($matrixGroups[$groupKey])) {
                $matrixGroups[$groupKey] = [
                    'company_name'       => optional($bill->company)->name ?? '-',
                    'company_code'       => optional($bill->company)->code ?? '-',
                    'vendor_name'        => $bill->vendor_name,
                    'item_names'         => $itemNames,
                    'account_number'     => $acctNo ?: '-',
                    'pic_name'           => optional($bill->user)->name ?? '-',
                    'currency'           => $currCode,
                    'is_active'          => false,
                    'interval_label'     => '-',
                    'next_gen_date'      => null,
                    'latest_bill_number' => $bill->bill_number,
                    'latest_can_edit'    => $canEdit,
                    'months'             => array_fill(1, 12, []),
                    'period_total'       => 0.0,
                    'matched_bills'      => 0,
                ];
            }

            $matrixGroups[$groupKey]['latest_bill_number'] = $bill->bill_number;
            $matrixGroups[$groupKey]['latest_can_edit']    = $canEdit;

            if ($bill->is_recurring) {
                $matrixGroups[$groupKey]['is_active']      = true;
                $matrixGroups[$groupKey]['interval_label'] = 'Setiap ' . ($bill->recurring_interval ?? 1) . ' ' . ($bill->recurring_period ?? 'month');
                $matrixGroups[$groupKey]['next_gen_date']  = $bill->next_generation_date;
                $matrixGroups[$groupKey]['pic_name']       = optional($bill->user)->name ?? $matrixGroups[$groupKey]['pic_name'];
            }

            if ($bill->invoice_date) {
                $invDate = \Carbon\Carbon::parse($bill->invoice_date);
                $invYear = (int) $invDate->year;
                $invMon  = (int) $invDate->month;

                if ($invYear === $year && in_array($invMon, $visibleMonths)) {
                    $amt       = (float) $bill->amount;
                    $isOverdue = $bill->due_date && \Carbon\Carbon::parse($bill->due_date)->isPast() && !in_array($statusSlug, ['paid', 'rejected', 'cancelled']);

                    $matrixGroups[$groupKey]['months'][$invMon][] = [
                        'id'          => $bill->id,
                        'bill_number' => $bill->bill_number,
                        'amount'      => $amt,
                        'status_slug' => $statusSlug,
                        'status_name' => optional($bill->status)->name ?? strtoupper($statusSlug),
                        'can_edit'    => $canEdit,
                        'is_overdue'  => $isOverdue,
                        'due_date'    => $bill->due_date ? \Carbon\Carbon::parse($bill->due_date)->format('d M Y') : '-',
                    ];

                    $matrixGroups[$groupKey]['period_total']  += $amt;
                    $matrixGroups[$groupKey]['matched_bills'] += 1;

                    $totalsByCurrency[$currCode] = ($totalsByCurrency[$currCode] ?? 0) + $amt;

                    if (in_array($statusSlug, ['pending', 'approved', 'partial'])) {
                        $unpaidByCurrency[$currCode] = ($unpaidByCurrency[$currCode] ?? 0) + $amt;
                    }
                }
            }
        }

        $matrixRows = collect($matrixGroups)->filter(function ($row) use ($cycleStatus) {
            if ($row['matched_bills'] === 0) {
                return false;
            }
            if ($cycleStatus === 'active') return $row['is_active'] === true;
            if ($cycleStatus === 'stopped') return $row['is_active'] === false;
            return true;
        })->sortBy([
            ['company_name', 'asc'],
            ['vendor_name', 'asc'],
            ['item_names', 'asc'],
        ])->values();

        $companies = \App\Models\Company::orderBy('name')->get();
        $vendors   = \App\Models\BillRequest::where('is_recurring', true)
            ->distinct()
            ->orderBy('vendor_name')
            ->pluck('vendor_name');

        $recurringItems = \DB::table('bill_items')
            ->join('bill_requests', 'bill_requests.id', '=', 'bill_items.bill_request_id')
            ->where('bill_requests.is_recurring', true)
            ->distinct()
            ->orderBy('bill_items.name')
            ->pluck('bill_items.name');

        return view('bills.recurring_matrix', compact(
            'matrixRows',
            'companies',
            'vendors',
            'recurringItems',
            'availableYears',
            'year',
            'month',
            'visibleMonths',
            'companyId',
            'vendorName',
            'itemSearch',
            'cycleStatus',
            'totalsByCurrency',
            'unpaidByCurrency'
        ));
    }

    // =========================================================================
    // PRIVATE HELPERS (LOG HISTORY & APPROVAL)
    // =========================================================================
    private function logHistory($bill, $action, $note = null)
    {
        \App\Models\History::create([
            'user_id'     => auth()->id(),
            'record_type' => \App\Models\BillRequest::class,
            'record_id'   => $bill->id,
            'action'      => $action,
            'note'        => $note
        ]);
    }

    private function checkIsApprover($bill)
    {
        $currentApproval = \App\Models\DocumentApproval::with('role')
            ->where('document_id', $bill->id)
            ->whereIn('document_type', ['App\Models\BillRequest', 'OPEX', 'BillRequest', get_class($bill)])
            ->where('status', 'PENDING')
            ->orderBy('step_order', 'asc')
            ->first();

        if (!$currentApproval) return false;

        $user = auth()->user();

        if ($user->hasAnyRole(['Super Admin', 'Super Administrator', 'super-admin']) || $user->id === 1) {
            return true;
        }

        $uid = $currentApproval->user_id ?? $currentApproval->specific_user_id ?? $currentApproval->approver_id ?? null;
        if (!empty($uid)) {
            return $user->id == $uid;
        }

        $reqRole = optional($currentApproval->role)->name;
        if ($reqRole && $user->hasRole($reqRole)) {
            $targetDept = $currentApproval->target_department_id;
            if (empty($targetDept) || $targetDept === 'all' || $targetDept == 0) return true;
            if ($user->department_id == $targetDept) return true;
            if ($bill->user && $user->department_id == $bill->user->department_id) return true;
        }

        return false;
    }

    private function notifyCurrentApprover($bill)
    {
        $currentApproval = \App\Models\DocumentApproval::with('role')
            ->where('document_id', $bill->id)
            ->whereIn('document_type', ['App\Models\BillRequest', 'OPEX', 'BillRequest', get_class($bill)])
            ->where('status', 'PENDING')
            ->orderBy('step_order', 'asc')
            ->first();

        if (!$currentApproval) return;

        $uid = $currentApproval->user_id ?? $currentApproval->specific_user_id ?? $currentApproval->approver_id ?? null;
        $url = route('bills.show', $bill->bill_number);
        $msg = "Tagihan OPEX Nomor {$bill->bill_number} telah diajukan dan menunggu persetujuan Anda.";

        if (!empty($uid)) {
            $u = \App\Models\User::find($uid);
            if ($u && class_exists('\App\Notifications\DocumentApprovalNotification')) {
                $u->notify(new \App\Notifications\DocumentApprovalNotification('OPEX Butuh Persetujuan 📝', $msg, $url));
            }
        } else {
            $reqRole = optional($currentApproval->role)->name;
            if ($reqRole) {
                $users = \App\Models\User::role($reqRole)->get();
                foreach ($users as $u) {
                    if (class_exists('\App\Notifications\DocumentApprovalNotification')) {
                        $u->notify(new \App\Notifications\DocumentApprovalNotification('OPEX Butuh Persetujuan 📝', $msg, $url));
                    }
                }
            }
        }
    }
}


