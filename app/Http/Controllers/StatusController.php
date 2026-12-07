<?php

namespace App\Http\Controllers;

use App\Models\Status;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StatusController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $type   = trim((string) $request->input('type'));

        $statuses = Status::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%");
                });
            })
            ->when($type !== '', fn($q) => $q->where('type', $type))
            ->orderBy('type', 'asc')
            ->orderBy('sequence', 'asc')
            ->orderBy('id', 'asc')
            ->paginate(15)
            ->withQueryString();

        $types = Status::select('type')
            ->distinct()
            ->orderBy('type', 'asc')
            ->pluck('type');

        return view('statuses.index', compact('statuses', 'types', 'search'));
    }

    public function store(Request $request)
    {
        $type = strtoupper(trim((string) $request->input('type')));
        $slug = Str::slug(trim((string) ($request->input('slug') ?: $request->input('name'))), '_');

        $request->merge([
            'type' => $type,
            'slug' => $slug,
        ]);

        $validated = $request->validate([
            'type'     => 'required|string|max:50',
            'name'     => 'required|string|max:255',
            'slug'     => [
                'required',
                'string',
                'max:255',
                Rule::unique('statuses')->where(fn($q) => $q->where('type', $type)),
            ],
            'color'    => 'required|string|max:255',
            'sequence' => 'nullable|integer|min:1|max:999',
        ], [
            'slug.unique' => "Slug '{$slug}' sudah terdaftar untuk modul {$type}.",
        ]);

        try {
            $seq = $validated['sequence'] ?? (((int) Status::where('type', $type)->max('sequence')) + 1);

            Status::create([
                'type'     => $type,
                'name'     => trim($validated['name']),
                'slug'     => $slug,
                'color'    => strtolower(trim($validated['color'])),
                'sequence' => (int) $seq,
            ]);

            return back()->with('success', "Status [{$type}] {$validated['name']} berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan status: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $status = Status::findOrFail($id);

        $type = strtoupper(trim((string) $request->input('type')));
        $slug = Str::slug(trim((string) ($request->input('slug') ?: $request->input('name'))), '_');

        $request->merge([
            'type' => $type,
            'slug' => $slug,
        ]);

        $validated = $request->validate([
            'type'     => 'required|string|max:50',
            'name'     => 'required|string|max:255',
            'slug'     => [
                'required',
                'string',
                'max:255',
                Rule::unique('statuses')->where(fn($q) => $q->where('type', $type))->ignore($status->id),
            ],
            'color'    => 'required|string|max:255',
            'sequence' => 'required|integer|min:1|max:999',
        ]);

        try {
            $status->update([
                'type'     => $type,
                'name'     => trim($validated['name']),
                'slug'     => $slug,
                'color'    => strtolower(trim($validated['color'])),
                'sequence' => (int) $validated['sequence'],
            ]);

            return back()->with('success', "Status [{$status->type}] {$status->name} berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui status: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $status = Status::findOrFail($id);

        try {
            $label = "[{$status->type}] {$status->name}";
            $status->delete();

            return back()->with('success', "Status {$label} berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus status: Data masih terhubung dengan modul lain.');
        }
    }
}