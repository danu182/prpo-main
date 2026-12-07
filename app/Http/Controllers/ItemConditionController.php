<?php

namespace App\Http\Controllers;

use App\Models\ItemCondition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ItemConditionController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $conditions = ItemCondition::query()
            ->when($search !== '', fn($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($status !== null && $status !== '', fn($q) => $q->where('is_active', $status === '1'))
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        $usageMap = [];
        foreach ($conditions as $cond) {
            $usageMap[$cond->id] = $this->countUsage($cond);
        }

        return view('item_conditions.index', compact('conditions', 'usageMap', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:item_conditions,name',
            'color'     => 'required|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            ItemCondition::create([
                'name'      => trim($validated['name']),
                'color'     => strtolower(trim($validated['color'])),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Kondisi ({$validated['name']}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan kondisi barang: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $condition = ItemCondition::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:item_conditions,name,' . $condition->id,
            'color'     => 'required|string|max:50',
            'is_active' => 'required|boolean',
        ]);

        try {
            $condition->update([
                'name'      => trim($validated['name']),
                'color'     => strtolower(trim($validated['color'])),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Kondisi ({$condition->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui kondisi barang: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $condition = ItemCondition::findOrFail($id);
        $total     = $this->countUsage($condition);

        if ($total > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Kondisi \"{$condition->name}\" tidak dapat dihapus karena sudah tercatat pada {$total} data aset / penerimaan!"
            );
        }

        try {
            $name = $condition->name;
            $condition->delete();

            return back()->with('success', "Master Kondisi ({$name}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus kondisi barang.');
        }
    }

    private function countUsage(ItemCondition $cond): int
    {
        $total  = 0;
        $checks = [
            'fixed_assets'        => ['condition_id', 'item_condition_id', 'condition'],
            'goods_receipt_items' => ['condition_id', 'item_condition_id', 'condition'],
            'stock_opname_items'  => ['condition_id', 'item_condition_id', 'condition'],
        ];

        foreach ($checks as $table => $cols) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($cols as $col) {
                if (Schema::hasColumn($table, $col)) {
                    $val = str_ends_with($col, '_id') ? $cond->id : $cond->name;
                    $total += DB::table($table)->where($col, $val)->count();
                    break;
                }
            }
        }

        return $total;
    }
}