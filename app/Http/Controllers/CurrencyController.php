<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $currencies = Currency::withCount(['purchaseOrders', 'billRequests'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                      ->orWhere('name', 'like', "%{$search}%")
                      ->orWhere('symbol', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', function ($query) use ($status) {
                $query->where('is_active', $status === '1');
            })
            ->orderBy('code', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('currencies.index', compact('currencies', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code'      => 'required|string|size:3|unique:currencies,code',
            'name'      => 'required|string|max:255',
            'symbol'    => 'required|string|max:10',
            'is_active' => 'nullable|boolean',
        ], [
            'code.size' => 'Kode mata uang harus tepat 3 karakter sesuai standar ISO (contoh: IDR, USD, SGD).',
        ]);

        try {
            $code = strtoupper(trim($validated['code']));

            Currency::create([
                'code'      => $code,
                'name'      => trim($validated['name']),
                'symbol'    => trim($validated['symbol']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Mata Uang ({$code}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan mata uang: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $currency = Currency::findOrFail($id);

        $validated = $request->validate([
            'code'      => 'required|string|size:3|unique:currencies,code,' . $currency->id,
            'name'      => 'required|string|max:255',
            'symbol'    => 'required|string|max:10',
            'is_active' => 'required|boolean',
        ], [
            'code.size' => 'Kode mata uang harus tepat 3 karakter sesuai standar ISO (contoh: IDR, USD, SGD).',
        ]);

        try {
            $currency->update([
                'code'      => strtoupper(trim($validated['code'])),
                'name'      => trim($validated['name']),
                'symbol'    => trim($validated['symbol']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Mata Uang ({$currency->code} - {$currency->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui mata uang: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $currency = Currency::withCount(['purchaseOrders', 'billRequests'])->findOrFail($id);

        $totalUsage = $currency->purchase_orders_count + $currency->bill_requests_count;

        if ($totalUsage > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Mata uang {$currency->code} ({$currency->name}) tidak dapat dihapus karena sudah digunakan pada {$totalUsage} transaksi ({$currency->purchase_orders_count} PO, {$currency->bill_requests_count} OPEX)! Ubah statusnya menjadi Non-Aktif jika tidak lagi dipakai."
            );
        }

        try {
            $label = "{$currency->code} - {$currency->name}";
            $currency->delete();

            return back()->with('success', "Master Mata Uang ({$label}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus mata uang: Data masih terhubung dengan modul lain.');
        }
    }
}
