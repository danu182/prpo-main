<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\BillRequest;
use App\Models\Currency;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $currentMonth = Carbon::now()->month;
        $currentYear  = Carbon::now()->year;

        // =========================================================
        // 0. DETEKSI MATA UANG YANG DIGUNAKAN PADA TRANSAKSI
        // =========================================================
        $usedCurrencies = collect(['IDR']);

        if (Schema::hasTable('bill_requests') && Schema::hasColumn('bill_requests', 'currency')) {
            $usedCurrencies = $usedCurrencies->merge(
                DB::table('bill_requests')->whereNotNull('currency')->where('currency', '!=', '')->distinct()->pluck('currency')
            );
        }
        if (Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'currency')) {
            $usedCurrencies = $usedCurrencies->merge(
                DB::table('purchase_orders')->whereNotNull('currency')->where('currency', '!=', '')->distinct()->pluck('currency')
            );
        }
        if (Schema::hasTable('vendor_invoices') && Schema::hasColumn('vendor_invoices', 'currency')) {
            $usedCurrencies = $usedCurrencies->merge(
                DB::table('vendor_invoices')->whereNotNull('currency')->where('currency', '!=', '')->distinct()->pluck('currency')
            );
        }

        // Ambil simbol mata uang dari master currencies
        $currencySymbols = [
            'IDR' => 'Rp',
            'USD' => '$',
            'SGD' => 'S$',
            'EUR' => '€',
            'JPY' => '¥',
            'CNY' => '¥',
            'MYR' => 'RM',
        ];
        if (Schema::hasTable('currencies')) {
            $masterCurrencies = Currency::pluck('symbol', 'code')->toArray();
            $currencySymbols  = array_merge($currencySymbols, $masterCurrencies);
        }

        $availableCurrencies = $usedCurrencies
            ->map(fn($c) => strtoupper(trim($c)))
            ->filter()
            ->unique()
            ->sortBy(fn($c) => $c === 'IDR' ? '0_IDR' : '1_' . $c)
            ->values()
            ->toArray();

        $selectedCurrency = strtoupper(trim((string) $request->input('currency', 'IDR')));
        if (!in_array($selectedCurrency, $availableCurrencies, true)) {
            $selectedCurrency = $availableCurrencies[0] ?? 'IDR';
        }
        $activeSymbol = $currencySymbols[$selectedCurrency] ?? $selectedCurrency;

        // =========================================================
        // 1. DATA OPEX (DIPISAH PER MATA UANG)
        // =========================================================
        $opexBulanIniByCurr = BillRequest::select(
                DB::raw("COALESCE(NULLIF(currency, ''), 'IDR') as curr"),
                DB::raw('SUM(amount) as total')
            )
            ->whereMonth('invoice_date', $currentMonth)
            ->whereYear('invoice_date', $currentYear)
            ->whereHas('status', function ($q) {
                $q->whereNotIn('slug', ['rejected', 'draft', 'cancelled', 'canceled']);
            })
            ->groupBy('curr')
            ->pluck('total', 'curr')
            ->toArray();

        $opexUnpaidBills = BillRequest::with('payments')
            ->whereHas('status', function ($q) {
                $q->whereIn('slug', ['approved', 'partial']);
            })->get();

        $opexUnpaidByCurr = [];
        foreach ($opexUnpaidBills as $bill) {
            $curr = strtoupper($bill->currency ?: 'IDR');
            $sisa = max(0, (float) $bill->amount - (float) $bill->payments->sum('amount_paid'));
            if ($sisa > 0) {
                $opexUnpaidByCurr[$curr] = ($opexUnpaidByCurr[$curr] ?? 0) + $sisa;
            }
        }

        // Data Bulanan OPEX per Mata Uang (untuk Chart)
        $monthlyOpexRaw = BillRequest::select(
                DB::raw("COALESCE(NULLIF(currency, ''), 'IDR') as curr"),
                DB::raw('MONTH(invoice_date) as month'),
                DB::raw('SUM(amount) as total')
            )
            ->whereYear('invoice_date', $currentYear)
            ->whereHas('status', function ($q) {
                $q->whereNotIn('slug', ['rejected', 'draft', 'cancelled', 'canceled']);
            })
            ->groupBy('curr', 'month')
            ->get();

        $urgentBills = BillRequest::with(['status', 'payments'])
            ->whereHas('status', function ($q) {
                $q->whereIn('slug', ['approved', 'partial']);
            })->orderBy('due_date', 'asc')->limit(5)->get();

        $pendingStatusIds = \App\Models\Status::where('type', 'OPEX')
            ->whereIn('slug', ['pending', 'draft'])
            ->pluck('id');

        $pendingBills = BillRequest::with(['status', 'company'])
            ->whereIn('status_id', $pendingStatusIds)
            ->orderBy('created_at', 'desc')
            ->limit(5)->get();

        // =========================================================
        // 2. DATA PO (DIPISAH PER MATA UANG)
        // =========================================================
        $poBulanIniByCurr = [];
        $monthlyPoRaw     = collect();

        try {
            if (class_exists('\App\Models\PurchaseOrder')) {
                $invalidPoStatuses = \App\Models\Status::where('type', 'PO')
                    ->whereIn('slug', ['canceled', 'cancelled', 'rejected', 'void', 'draft'])
                    ->pluck('id')->toArray();

                if (empty($invalidPoStatuses)) {
                    $invalidPoStatuses = [99999];
                }

                $hasPoCurrency = Schema::hasColumn('purchase_orders', 'currency');
                $poCurrSelect  = $hasPoCurrency
                    ? DB::raw("COALESCE(NULLIF(currency, ''), 'IDR') as curr")
                    : DB::raw("'IDR' as curr");

                $poBulanIniByCurr = \App\Models\PurchaseOrder::select($poCurrSelect, DB::raw('SUM(grand_total) as total'))
                    ->whereMonth('po_date', $currentMonth)
                    ->whereYear('po_date', $currentYear)
                    ->whereNotIn('status_id', $invalidPoStatuses)
                    ->groupBy('curr')
                    ->pluck('total', 'curr')
                    ->toArray();

                $monthlyPoRaw = \App\Models\PurchaseOrder::select(
                        $poCurrSelect,
                        DB::raw('MONTH(po_date) as month'),
                        DB::raw('SUM(grand_total) as total')
                    )
                    ->whereYear('po_date', $currentYear)
                    ->whereNotIn('status_id', $invalidPoStatuses)
                    ->groupBy('curr', 'month')
                    ->get();
            }
        } catch (\Exception $e) {
            // Abaikan jika tabel PO belum siap
        }

        // =========================================================
        // 3. DATA A/P VENDOR INVOICE (DIPISAH PER MATA UANG & AKURAT SISA HUTANG)
        // =========================================================
        $apUnpaidByCurr = [];
        $monthlyApRaw   = collect();
        $pendingApBills = collect();
        $urgentApBills  = collect();

        try {
            if (class_exists('\App\Models\VendorInvoice')) {
                $hasApCurrency = Schema::hasColumn('vendor_invoices', 'currency');

                // Hitung sisa hutang A/P aktual (grand_total - total pembayaran) per mata uang
                $openApInvoices = \App\Models\VendorInvoice::with('payments')
                    ->whereIn('status_id', [19, 20])
                    ->get();

                foreach ($openApInvoices as $inv) {
                    $curr = $hasApCurrency ? strtoupper($inv->currency ?: 'IDR') : 'IDR';
                    $paid = (float) $inv->payments->sum('amount');
                    $sisa = max(0, (float) $inv->grand_total - $paid);
                    if ($sisa > 0) {
                        $apUnpaidByCurr[$curr] = ($apUnpaidByCurr[$curr] ?? 0) + $sisa;
                    }
                }

                $apCurrSelect = $hasApCurrency
                    ? DB::raw("COALESCE(NULLIF(currency, ''), 'IDR') as curr")
                    : DB::raw("'IDR' as curr");

                $monthlyApRaw = \App\Models\VendorInvoice::select(
                        $apCurrSelect,
                        DB::raw('MONTH(invoice_date) as month'),
                        DB::raw('SUM(grand_total) as total')
                    )
                    ->whereYear('invoice_date', $currentYear)
                    ->whereNotIn('status_id', [1, 5, 21, 22])
                    ->groupBy('curr', 'month')
                    ->get();

                $urgentApBills = \App\Models\VendorInvoice::with(['status', 'vendor', 'payments'])
                    ->whereIn('status_id', [19, 20])
                    ->orderBy('due_date', 'asc')
                    ->limit(5)->get();

                $pendingApBills = \App\Models\VendorInvoice::with(['status', 'vendor'])
                    ->whereHas('status', function ($q) {
                        $q->whereIn('slug', ['pending', 'submitted', 'waiting_approval']);
                    })
                    ->orderBy('created_at', 'desc')
                    ->limit(5)->get();
            }
        } catch (\Exception $e) {
            // Abaikan jika modul AP belum siap
        }

        // =========================================================
        // 4. SUSUN DATA GRAFIK MULTI-CURRENCY (SIAP SWITCH INSTAN DI FRONTEND)
        // =========================================================
        $chartBulan     = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        $chartsByCurr   = [];

        foreach ($availableCurrencies as $curr) {
            $opexMap = $monthlyOpexRaw->where('curr', $curr)->pluck('total', 'month')->toArray();
            $poMap   = $monthlyPoRaw->where('curr', $curr)->pluck('total', 'month')->toArray();
            $apMap   = $monthlyApRaw->where('curr', $curr)->pluck('total', 'month')->toArray();

            $dOpex = [];
            $dPo   = [];
            $dAp   = [];
            for ($i = 1; $i <= 12; $i++) {
                $dOpex[] = (float) ($opexMap[$i] ?? 0);
                $dPo[]   = (float) ($poMap[$i] ?? 0);
                $dAp[]   = (float) ($apMap[$i] ?? 0);
            }

            $chartsByCurr[$curr] = [
                'symbol' => $currencySymbols[$curr] ?? $curr,
                'po'     => $dPo,
                'ap'     => $dAp,
                'opex'   => $dOpex,
            ];
        }

        return view('dashboard', compact(
            'availableCurrencies',
            'selectedCurrency',
            'currencySymbols',
            'activeSymbol',
            'poBulanIniByCurr',
            'opexBulanIniByCurr',
            'apUnpaidByCurr',
            'opexUnpaidByCurr',
            'chartBulan',
            'chartsByCurr',
            'urgentBills',
            'pendingBills',
            'urgentApBills',
            'pendingApBills',
            'currentYear'
        ));
    }

    public function markNotificationAsRead($id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->data['url']);
    }
}
