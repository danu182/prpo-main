<?php

namespace App\Http\Controllers;

use App\Models\ChargeType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChargeTypeController extends Controller
{
    public function index(Request $request)
    {
        $search   = trim((string)$request->input('search'));
        $category = trim((string)$request->input('category'));
        $status   =$request->input('status');

        $chargeTypes = ChargeType::query()
            ->when($search !== '', function ($q) use ($search) {$q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "\%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
                });
            })
            ->when($category !== '', function ($q) use ($category) {
                $q->where('category',$category);
            })
            ->when($status !== null &&$status !== '', function ($q) use ($status) {
                $q->where('is_active',$status === '1');
            })
            ->orderBy('category', 'asc')
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        $categories = ChargeType::whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $usageMap = [];
        foreach ($chargeTypes as$ct) {
            $usageMap[$ct->id] = $this->countUsage($ct);
        }

        return view('charge_types.index', compact('chargeTypes', 'categories', 'usageMap', 'search'));
    }

    public function store(Request $request)
    {
        $validated =$request->validate([
            'name'      => 'required|string|max:255|unique:charge_types,name',
            'category'  => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            ChargeType::create([
                'name'      => trim($validated['name']),
                'category'  => !empty($validated['category']) ? trim($validated['category']) : null,
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Jenis Biaya ({$validated['name']}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan jenis biaya: ' . $e->getMessage());
        }
    }

    public function update(Request $request,$id)
    {
        $chargeType = ChargeType::findOrFail($id);

        $validated =$request->validate([
            'name'      => 'required|string|max:255|unique:charge_types,name,' . $chargeType->id,
            'category'  => 'nullable|string|max:255',
            'is_active' => 'required|boolean',
        ]);

        try {
            $chargeType->update([
                'name'      => trim($validated['name']),
                'category'  => !empty($validated['category']) ? trim($validated['category']) : null,
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Jenis Biaya ({$chargeType->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui jenis biaya: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $chargeType = ChargeType::findOrFail($id);$total      = $this->countUsage($chargeType);

        if ($total > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Jenis Biaya \"{$chargeType->name}\" tidak dapat dihapus karena sudah dipakai pada {$total} dokumen! Nonaktifkan saja jika tidak dipakai."
            );
        }

        try {
            $name =$chargeType->name;
            $chargeType->delete();

            return back()->with('success', "Jenis Biaya ({$name}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus jenis biaya: Data masih terhubung dengan modul lain.');
        }
    }

    /**
     * Menghitung pemakaian secara aman menyesuaikan kolom aktual pada tabel transaksi
     */
    private function countUsage(ChargeType $ct): int
    {
        $poCount   =$this->countInTable('purchase_order_charges', $ct);$billCount = $this->countInTable('bill_charges',$ct);

        return $poCount +$billCount;
    }

    private function countInTable(string $table, ChargeType$ct): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        if (Schema::hasColumn($table, 'charge_type_id')) {
            return DB::table($table)->where('charge_type_id',$ct->id)->count();
        }

        foreach (['name', 'charge_name', 'description', 'title'] as $col) {
            if (Schema::hasColumn($table,$col)) {
                return DB::table($table)->where($col,$ct->name)->count();
            }
        }

        return 0;
    }
}