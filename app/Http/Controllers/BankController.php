<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use Illuminate\Http\Request;

class BankController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $banks = Bank::withCount(['vendorPayments', 'billPayments'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                      ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', function ($query) use ($status) {
                $query->where('is_active', $status === '1');
            })
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('banks.index', compact('banks', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code'      => 'required|string|max:20|unique:banks,code',
            'name'      => 'required|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            Bank::create([
                'code'      => strtoupper(trim($validated['code'])),
                'name'      => trim($validated['name']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', 'Master Bank baru berhasil ditambahkan!');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan bank: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $bank = Bank::findOrFail($id);

        $validated = $request->validate([
            'code'      => 'required|string|max:20|unique:banks,code,' . $bank->id,
            'name'      => 'required|string|max:255',
            'is_active' => 'required|boolean',
        ]);

        try {
            $bank->update([
                'code'      => strtoupper(trim($validated['code'])),
                'name'      => trim($validated['name']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Bank ({$bank->code} - {$bank->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui bank: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $bank = Bank::withCount(['vendorPayments', 'billPayments'])->findOrFail($id);

        $totalUsage = $bank->vendor_payments_count + $bank->bill_payments_count;

        // PROTEKSI MUTLAK: Tolak penghapusan jika sudah dipakai di Vendor Payment atau Bill Payment
        if ($totalUsage > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Bank {$bank->name} ({$bank->code}) tidak dapat dihapus karena sudah digunakan pada {$totalUsage} transaksi pembayaran ({$bank->vendor_payments_count} Vendor Payment, {$bank->bill_payments_count} OPEX Payment)! Ubah statusnya menjadi Non-Aktif jika tidak lagi dipakai."
            );
        }

        try {
            $bankName = "{$bank->code} - {$bank->name}";
            $bank->delete();

            return back()->with('success', "Master Bank ({$bankName}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus bank: Data masih terhubung dengan modul lain.');
        }
    }
}
