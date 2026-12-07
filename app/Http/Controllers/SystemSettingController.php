<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SystemSettingController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string)$request->input('search'));

        $settings = SystemSetting::query()
            ->when($search !== '', function ($q) use ($search) {$q->where(function ($sub) use ($search) {
                    $sub->where('setting_key', 'like', "\%{$search}%")
                        ->orWhere('setting_value', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('setting_key', 'asc')
            ->paginate(15)
            ->withQueryString();

        return view('system_settings.index', compact('settings', 'search'));
    }

    public function store(Request $request)
    {
        $validated =$request->validate([
            'setting_key'   => 'required|string|max:255|alpha_dash|unique:system_settings,setting_key',
            'setting_value' => 'required|string|max:255',
            'description'   => 'nullable|string|max:255',
        ], [
            'setting_key.alpha_dash' => 'Key hanya boleh berisi huruf, angka, garis bawah (_), atau tanda hubung (-).',
        ]);

        try {
            $key = strtolower(trim($validated['setting_key']));

            SystemSetting::create([
                'setting_key'   => $key,
                'setting_value' => trim($validated['setting_value']),
                'description'   => !empty($validated['description']) ? trim($validated['description']) : null,
            ]);

            Cache::forget("system_setting_{$key}");

            return back()->with('success', "Parameter konfigurasi ({$key}) berhasil ditambahkan!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menambahkan konfigurasi: ' . $e->getMessage());
        }
    }

    public function update(Request $request,$id)
    {
        $setting = SystemSetting::findOrFail($id);

        $validated =$request->validate([
            'setting_key'   => 'required|string|max:255|alpha_dash|unique:system_settings,setting_key,' . $setting->id,
            'setting_value' => 'required|string|max:255',
            'description'   => 'nullable|string|max:255',
        ], [
            'setting_key.alpha_dash' => 'Key hanya boleh berisi huruf, angka, garis bawah (_), atau tanda hubung (-).',
        ]);

        try {
            $oldKey =$setting->setting_key;
            $newKey = strtolower(trim($validated['setting_key']));

            $setting->update([
                'setting_key'   => $newKey,
                'setting_value' => trim($validated['setting_value']),
                'description'   => !empty($validated['description']) ? trim($validated['description']) : null,
            ]);

            Cache::forget("system_setting_{$oldKey}");
            Cache::forget("system_setting_{$newKey}");

            return back()->with('success', "Konfigurasi ({$newKey}) berhasil diperbarui!");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui konfigurasi: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $setting = SystemSetting::findOrFail($id);

        try {
            $key =$setting->setting_key;
            $setting->delete();
            Cache::forget("system_setting_{$key}");

            return back()->with('success', "Konfigurasi ({$key}) berhasil dihapus!");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus konfigurasi: ' . $e->getMessage());
        }
    }
}