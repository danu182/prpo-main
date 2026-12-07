<?php

namespace App\Http\Controllers;

use App\Models\PaymentTerm;
use Illuminate\Http\Request;

class PaymentTermController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $paymentTerms = PaymentTerm::withCount('purchaseOrders')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                      ->orWhere('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', function ($query) use ($status) {
                $query->where('is_active', $status === '1');
            })
            ->orderBy('days', 'asc')
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('payment_terms.index', compact('paymentTerms', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code'        => 'nullable|string|max:255|unique:payment_terms,code',
            'name'        => 'required|string|max:255|unique:payment_terms,name',
            'days'        => 'required|integer|min:0|max:3650',
            'description' => 'nullable|string',
            'is_active'   => 'nullable|boolean',
        ]);

        try {
            $days = (int) $validated['days'];

            // Generate kode otomatis jika input code dikosongkan (misal: COD untuk 0 hari, NET-30 untuk 30 hari)
            if (!empty($validated['code'])) {
                $finalCode = strtoupper(trim($validated['code']));
            } else {
                $baseCode  = $days === 0 ? 'COD' : 'NET-' . $days;
                $finalCode = $baseCode;
                $suffix    = 1;

                while (PaymentTerm::where('code', $finalCode)->exists()) {
                    $finalCode = $baseCode . '-' . $suffix;
                    $suffix++;
                }
            }

            PaymentTerm::create([
                'code'        => $finalCode,
                'name'        => trim($validated['name']),
                'days'        => $days,
                'description' => $validated['description'] ?? null,
                'is_active'   => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Termin Pembayaran ({$finalCode}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan termin pembayaran: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $term = PaymentTerm::findOrFail($id);

        $validated = $request->validate([
            'code'        => 'required|string|max:255|unique:payment_terms,code,' . $term->id,
            'name'        => 'required|string|max:255|unique:payment_terms,name,' . $term->id,
            'days'        => 'required|integer|min:0|max:3650',
            'description' => 'nullable|string',
            'is_active'   => 'required|boolean',
        ]);

        try {
            $term->update([
                'code'        => strtoupper(trim($validated['code'])),
                'name'        => trim($validated['name']),
                'days'        => (int) $validated['days'],
                'description' => $validated['description'] ?? null,
                'is_active'   => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Termin Pembayaran ({$term->code} - {$term->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui termin pembayaran: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $term = PaymentTerm::withCount('purchaseOrders')->findOrFail($id);

        if ($term->purchase_orders_count > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Termin \"{$term->name}\" ({$term->code}) tidak dapat dihapus karena sudah digunakan pada {$term->purchase_orders_count} dokumen Purchase Order! Ubah statusnya menjadi Non-Aktif jika tidak lagi dipakai."
            );
        }

        try {
            $label = "{$term->code} - {$term->name}";
            $term->delete();

            return back()->with('success', "Termin Pembayaran ({$label}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus termin pembayaran: Data masih terhubung dengan modul lain.');
        }
    }
}
