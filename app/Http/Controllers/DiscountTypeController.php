<?php

namespace App\Http\Controllers;

use App\Models\DiscountType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DiscountTypeController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $discountTypes = DiscountType::query()
            ->when($search !== '', fn($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($status !== null && $status !== '', fn($q) => $q->where('is_active', $status === '1'))
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        $usageMap = [];
        foreach ($discountTypes as $dt) {
            $usageMap[$dt->id] = $this->countUsage($dt);
        }

        return view('discount_types.index', compact('discountTypes', 'usageMap', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:discount_types,name',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            DiscountType::create([
                'name'      => trim($validated['name']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Jenis Potongan ({$validated['name']}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan jenis potongan: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $discountType = DiscountType::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:discount_types,name,' . $discountType->id,
            'is_active' => 'required|boolean',
        ]);

        try {
            $discountType->update([
                'name'      => trim($validated['name']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Jenis Potongan ({$discountType->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui jenis potongan: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $discountType = DiscountType::findOrFail($id);
        $total        = $this->countUsage($discountType);

        if ($total > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Jenis Potongan \"{$discountType->name}\" tidak dapat dihapus karena sudah dipakai pada {$total} dokumen!"
            );
        }

        try {
            $name = $discountType->name;
            $discountType->delete();

            return back()->with('success', "Jenis Potongan ({$name}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus jenis potongan.');
        }
    }

    private function countUsage(DiscountType $dt): int
    {
        $poCount   = $this->countInTable('purchase_order_discounts', $dt);
        $billCount = $this->countInTable('bill_discounts', $dt);

        return $poCount + $billCount;
    }

    private function countInTable(string $table, DiscountType $dt): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        if (Schema::hasColumn($table, 'discount_type_id')) {
            return DB::table($table)->where('discount_type_id', $dt->id)->count();
        }

        foreach (['name', 'discount_name', 'description', 'title'] as $col) {
            if (Schema::hasColumn($table, $col)) {
                return DB::table($table)->where($col, $dt->name)->count();
            }
        }

        return 0;
    }
}