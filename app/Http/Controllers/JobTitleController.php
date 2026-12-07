<?php

namespace App\Http\Controllers;

use App\Models\JobTitle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class JobTitleController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');
        $hasJobTitleId = Schema::hasColumn('users', 'job_title_id');

        $query = JobTitle::query()
            ->when($search !== '', fn($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($status !== null && $status !== '', fn($q) => $q->where('is_active', $status === '1'))
            ->orderBy('name', 'asc');

        if ($hasJobTitleId) {
            $query->withCount('users');
        }

        $jobTitles = $query->paginate(10)->withQueryString();

        return view('job_titles.index', compact('jobTitles', 'hasJobTitleId', 'search'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:job_titles,name',
            'is_active' => 'nullable|boolean',
        ]);

        try {
            JobTitle::create([
                'name'      => trim($validated['name']),
                'is_active' => $request->boolean('is_active', true),
            ]);

            return back()->with('success', "Master Jabatan ({$validated['name']}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan jabatan: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $jobTitle = JobTitle::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'required|string|max:255|unique:job_titles,name,' . $jobTitle->id,
            'is_active' => 'required|boolean',
        ]);

        try {
            $jobTitle->update([
                'name'      => trim($validated['name']),
                'is_active' => (bool) $validated['is_active'],
            ]);

            return back()->with('success', "Data Jabatan ({$jobTitle->name}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui jabatan: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $jobTitle = JobTitle::findOrFail($id);

        if (Schema::hasColumn('users', 'job_title_id')) {
            $userCount = $jobTitle->users()->count();
            if ($userCount > 0) {
                return back()->with('error', "Akses Ditolak: Jabatan \"{$jobTitle->name}\" masih melekat pada {$userCount} akun pengguna!");
            }
        }

        try {
            $name = $jobTitle->name;
            $jobTitle->delete();

            return back()->with('success', "Master Jabatan ({$name}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus jabatan.');
        }
    }
}