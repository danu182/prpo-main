<?php

namespace App\Http\Controllers;

use App\Models\ReturnReason;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReturnReasonController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');

        $reasons = ReturnReason::query()
            ->when($search !== '', fn($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($status !== null && $status !== '', fn($q) => $q->where('is_active', $status === '1'))
            ->orderBy('name', 'asc')
            ->paginate(10)
            ->withQueryString();

        $usageMap = [];
        foreach ($reasons as $r) {
            $usageMap[$r->id] = $this->countUsage($r);
        }

        return view('return_reasons.index', compact('reasons', 'usageMap', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:return_reasons,name',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            ReturnReason::create([
                'name'      => trim($validated['name']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Alasan Retur ({$validated['name']}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan alasan retur: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $reason = ReturnReason::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:return_reasons,name,' . $reason->id,
            'is_active' => 'required|boolean',
        ]);

        try {
            $reason->update([
                'name'      => trim($validated['name']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Alasan Retur ({$reason->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui alasan retur: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $reason = ReturnReason::findOrFail($id);
        $total  = $this->countUsage($reason);

        if ($total > 0) {
            return back()->with(
                'error',
                "Akses Ditolak: Alasan Retur \"{$reason->name}\" tidak dapat dihapus karena sudah digunakan pada {$total} transaksi retur!"
            );
        }

        try {
            $name = $reason->name;
            $reason->delete();

            return back()->with('success', "Master Alasan Retur ({$name}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus alasan retur.');
        }
    }

    private function countUsage(ReturnReason $r): int
    {
        $total  = 0;
        $checks = [
            'return_to_vendors'    => ['return_reason_id', 'reason'],
            'goods_issue_returns'  => ['return_reason_id', 'reason'],
        ];

        foreach ($checks as $table => $cols) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($cols as $col) {
                if (Schema::hasColumn($table, $col)) {
                    $val = str_ends_with($col, '_id') ? $r->id : $r->name;
                    $total += DB::table($table)->where($col, $val)->count();
                    break;
                }
            }
        }

        return $total;
    }
}