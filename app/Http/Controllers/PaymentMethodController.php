<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;

class PaymentMethodController extends Controller
{
    public function index(Request $request)
    {
        $search    = trim((string) $request->input('search'));
        $status    = $request->input('status');
        $reqRef    = $request->input('require_reference');

        $paymentMethods = PaymentMethod::withCount(['billPayments', 'vendorPayments'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', function ($query) use ($status) {
                $query->where('is_active', $status === '1');
            })
            ->when($reqRef !== null && $reqRef !== '', function ($query) use ($reqRef) {
                $query->where('require_reference', $reqRef === '1');
            })
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('payment_methods.index', compact('paymentMethods', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'              => 'required|string|max:255|unique:payment_methods,name',
            'code'              => 'nullable|string|max:255|unique:payment_methods,code',
            'require_reference' => 'nullable|boolean',
            'is_active'         => 'nullable|boolean',
        ]);

        try {
            // Jika input code diisi manual, gunakan (huruf kapital). Jika kosong, generate otomatis PM-001, PM-002, dst.
            if (!empty($validated['code'])) {
                $finalCode = strtoupper(trim($validated['code']));
            } else {
                $lastId    = (int) PaymentMethod::max('id');
                $nextNum   = $lastId + 1;
                $finalCode = 'PM-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

                // Pastikan tidak bentrok jika ada kode PM-xxx yang pernah diinput manual
                while (PaymentMethod::where('code', $finalCode)->exists()) {
                    $nextNum++;
                    $finalCode = 'PM-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
                }
            }

            PaymentMethod::create([
                'name'              => trim($validated['name']),
                'code'              => $finalCode,
                'require_reference' => $request->boolean('require_reference', false),
                'is_active'         => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Metode Pembayaran ({$finalCode}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan metode pembayaran: ' . $e->getMessage());
        }
    }


    public function update(Request $request, $id)
    {
        $method = PaymentMethod::findOrFail($id);

        $validated = $request->validate([
            'name'              => 'required|string|max:255|unique:payment_methods,name,' . $method->id,
            'code'              => 'nullable|string|max:255|unique:payment_methods,code,' . $method->id,
            'require_reference' => 'required|boolean',
            'is_active'         => 'required|boolean',
        ]);

        try {
            $method->update([
                'name'              => trim($validated['name']),
                'code'              => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
                'require_reference' => (bool) $validated['require_reference'],
                'is_active'         => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Metode Pembayaran ({$method->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui metode pembayaran: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $method = PaymentMethod::withCount(['billPayments', 'vendorPayments'])->findOrFail($id);

        $totalUsage = $method->bill_payments_count + $method->vendor_payments_count;

        if ($totalUsage > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Metode Pembayaran \"{$method->name}\" tidak dapat dihapus karena sudah digunakan pada {$totalUsage} transaksi ({$method->vendor_payments_count} Vendor Payment, {$method->bill_payments_count} OPEX Payment)! Ubah statusnya menjadi Non-Aktif jika tidak lagi dipakai."
            );
        }

        try {
            $name = $method->name;
            $method->delete();

            return back()->with('success', "Metode Pembayaran ({$name}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus metode pembayaran: Data masih terhubung dengan modul lain.');
        }
    }
}
