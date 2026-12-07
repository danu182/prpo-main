<?php

namespace App\Http\Controllers;

use App\Models\ItemType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ItemTypeController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $itemTypes = ItemType::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', fn($q) => $q->where('is_active', $status === '1'))
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        $usageMap = [];
        foreach ($itemTypes as $it) {
            $usageMap[$it->id] = $this->countUsage($it);
        }

        return view('item_types.index', compact('itemTypes', 'usageMap', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code'      => 'nullable|string|max:50|unique:item_types,code',
            'name'      => 'required|string|max:255|unique:item_types,name',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            if (!empty($validated['code'])) {
                $finalCode = strtoupper(trim($validated['code']));
            } else {
                $nextNum   = ((int) ItemType::max('id')) + 1;
                $finalCode = 'TYP-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
                while (ItemType::where('code', $finalCode)->exists()) {
                    $nextNum++;
                    $finalCode = 'TYP-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
                }
            }

            ItemType::create([
                'code'      => $finalCode,
                'name'      => trim($validated['name']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Tipe Item ({$finalCode}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan tipe item: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $itemType = ItemType::findOrFail($id);

        $validated = $request->validate([
            'code'      => 'required|string|max:50|unique:item_types,code,' . $itemType->id,
            'name'      => 'required|string|max:255|unique:item_types,name,' . $itemType->id,
            'is_active' => 'required|boolean',
        ]);

        try {
            $itemType->update([
                'code'      => strtoupper(trim($validated['code'])),
                'name'      => trim($validated['name']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Tipe Item ({$itemType->code} - {$itemType->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui tipe item: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $itemType = ItemType::findOrFail($id);
        $total    = $this->countUsage($itemType);

        if ($total > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Tipe Item \"{$itemType->name}\" ({$itemType->code}) tidak dapat dihapus karena sudah digunakan pada {$total} Master Barang/Jasa!"
            );
        }

        try {
            $label = "{$itemType->code} - {$itemType->name}";
            $itemType->delete();

            return back()->with('success', "Master Tipe Item ({$label}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus tipe item.');
        }
    }

    private function countUsage(ItemType $it): int
    {
        if (!Schema::hasTable('items')) {
            return 0;
        }

        if (Schema::hasColumn('items', 'item_type_id')) {
            return DB::table('items')->where('item_type_id', $it->id)->count();
        }

        if (Schema::hasColumn('items', 'type')) {
            return DB::table('items')->whereIn('type', [$it->code, $it->name])->count();
        }

        return 0;
    }
}