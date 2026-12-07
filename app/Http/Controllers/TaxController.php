<?php

namespace App\Http\Controllers;

use App\Models\Tax;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TaxController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $hasTaxIdOnPoItems = Schema::hasColumn('purchase_order_items', 'tax_id');

        $query = Tax::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', function ($q) use ($status) {
                $q->where('is_active', $status === '1');
            })
            ->orderBy('effective_date', 'desc')
            ->orderBy('name', 'asc');

        if ($hasTaxIdOnPoItems) {
            $query->withCount('purchaseOrderItems');
        }

        $taxes = $query->paginate(10)->withQueryString();

        return view('taxes.index', compact('taxes', 'search', 'hasTaxIdOnPoItems'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'           => 'required|string|max:255',
            'percent'        => 'required|numeric|min:0|max:100',
            'effective_date' => 'required|date',
            'description'    => 'nullable|string',
            'is_active'      => 'nullable|boolean',
        ]);

        try {
            Tax::create([
                'name'           => trim($validated['name']),
                'percent'        => round((float) $validated['percent'], 2),
                'effective_date' => $validated['effective_date'],
                'description'    => $validated['description'] ?? null,
                'is_active'      => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Pajak ({$validated['name']}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan data pajak: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $tax = Tax::findOrFail($id);

        $validated = $request->validate([
            'name'           => 'required|string|max:255',
            'percent'        => 'required|numeric|min:0|max:100',
            'effective_date' => 'required|date',
            'description'    => 'nullable|string',
            'is_active'      => 'required|boolean',
        ]);

        try {
            $tax->update([
                'name'           => trim($validated['name']),
                'percent'        => round((float) $validated['percent'], 2),
                'effective_date' => $validated['effective_date'],
                'description'    => $validated['description'] ?? null,
                'is_active'      => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Pajak ({$tax->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui data pajak: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $tax = Tax::findOrFail($id);

        if (Schema::hasColumn('purchase_order_items', 'tax_id')) {
            $usageCount = $tax->purchaseOrderItems()->count();
            if ($usageCount > 0) {
                return back()->with(
                    'error',
                    "Akses Ditolak: Pajak \"{$tax->name}\" ({$tax->percent}%) tidak dapat dihapus karena sudah digunakan pada {$usageCount} item Purchase Order! Ubah statusnya menjadi Non-Aktif jika tidak lagi berlaku."
                );
            }
        }

        try {
            $label = "{$tax->name} (" . (float) $tax->percent . "%)";
            $tax->delete();

            return back()->with('success', "Master Pajak ({$label}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus data pajak: Data masih terhubung dengan modul lain.');
        }
    }
}
