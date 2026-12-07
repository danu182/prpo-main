<?php

namespace App\Http\Controllers;

use App\Models\AcquisitionType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AcquisitionTypeController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');
        $hasAcqCol = Schema::hasTable('fixed_assets') && Schema::hasColumn('fixed_assets', 'acquisition_type_id');

        $query = AcquisitionType::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($status !== null && $status !== '', fn($q) => $q->where('is_active', $status === '1'))
            ->orderBy('name', 'asc');

        if ($hasAcqCol) {
            $query->withCount('fixedAssets');
        }

        $acquisitionTypes = $query->paginate(10)->withQueryString();

        return view('acquisition_types.index', compact('acquisitionTypes', 'hasAcqCol', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code'      => 'nullable|string|max:255|unique:acquisition_types,code',
            'name'      => 'required|string|max:255|unique:acquisition_types,name',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            if (!empty($validated['code'])) {
                $finalCode = strtoupper(trim($validated['code']));
            } else {
                $nextNum   = ((int) AcquisitionType::max('id')) + 1;
                $finalCode = 'ACQ-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
                while (AcquisitionType::where('code', $finalCode)->exists()) {
                    $nextNum++;
                    $finalCode = 'ACQ-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
                }
            }

            AcquisitionType::create([
                'code'      => $finalCode,
                'name'      => trim($validated['name']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Perolehan Aset ({$finalCode}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan data: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $acq = AcquisitionType::findOrFail($id);

        $validated = $request->validate([
            'code'      => 'required|string|max:255|unique:acquisition_types,code,' . $acq->id,
            'name'      => 'required|string|max:255|unique:acquisition_types,name,' . $acq->id,
            'is_active' => 'required|boolean',
        ]);

        try {
            $acq->update([
                'code'      => strtoupper(trim($validated['code'])),
                'name'      => trim($validated['name']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Perolehan Aset ({$acq->code} - {$acq->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui data: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $acq = AcquisitionType::findOrFail($id);

        if (Schema::hasTable('fixed_assets') && Schema::hasColumn('fixed_assets', 'acquisition_type_id')) {
            $assetCount = $acq->fixedAssets()->count();
            if ($assetCount > 0) {
                return back()->with('error', "Akses Ditolak: Jenis Perolehan \"{$acq->name}\" sudah digunakan pada {$assetCount} data aset tetap!");
            }
        }

        try {
            $label = "{$acq->code} - {$acq->name}";
            $acq->delete();

            return back()->with('success', "Master Perolehan Aset ({$label}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus data perolehan aset.');
        }
    }
}