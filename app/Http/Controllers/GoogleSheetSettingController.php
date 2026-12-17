<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\GoogleSheetService;
use Illuminate\Http\Request;

class GoogleSheetSettingController extends Controller
{
    public function index()
    {
        $spreadsheetId = AppSetting::getValue('google_sheet_opex_id', '');
        $poTabName     = AppSetting::getValue('google_sheet_po_tab_name', '');
        $opexTabName   = AppSetting::getValue('google_sheet_opex_tab_name', '');
        $sheetLabel    = AppSetting::getValue('google_sheet_label', '');

        $sheetInfo = ['ok' => false, 'title' => null, 'tabs' => [], 'url' => null, 'error' => null];
        if (!empty($spreadsheetId)) {
            $sheetInfo = (new GoogleSheetService())->getSpreadsheetInfo();
        }

        $serviceAccountEmail = null;
        $jsonPath = storage_path('app/google-service-account.json');
        if (file_exists($jsonPath)) {
            $json = json_decode(file_get_contents($jsonPath), true);
            $serviceAccountEmail = $json['client_email'] ?? null;
        }

        return view('settings.google_sheet', compact(
            'spreadsheetId',
            'poTabName',
            'opexTabName',
            'sheetLabel',
            'sheetInfo',
            'serviceAccountEmail'
        ));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'google_sheet_opex_id'       => 'required|string|max:255',
            'google_sheet_po_tab_name'   => 'required|string|max:100',
            'google_sheet_opex_tab_name' => 'required|string|max:100',
            'google_sheet_label'         => 'nullable|string|max:150',
            'new_spreadsheet_title'      => 'nullable|string|max:150',
        ]);

        AppSetting::setValue('google_sheet_opex_id', $validated['google_sheet_opex_id']);
        AppSetting::setValue('google_sheet_po_tab_name', $validated['google_sheet_po_tab_name']);
        AppSetting::setValue('google_sheet_opex_tab_name', $validated['google_sheet_opex_tab_name']);
        AppSetting::setValue('google_sheet_label', $validated['google_sheet_label'] ?? '');

        $message = 'Konfigurasi Google Sheet berhasil disimpan.';
        $status  = 'success';

        // Jika admin mengisi nama baru, ubah langsung nama file asli di Google Drive
        if (!empty($validated['new_spreadsheet_title'])) {
            $renameResult = (new GoogleSheetService())->renameSpreadsheet($validated['new_spreadsheet_title']);
            if ($renameResult['ok']) {
                $message .= ' ' . $renameResult['message'];
            } else {
                $status  = 'error';
                $message = 'Konfigurasi tersimpan, namun ' . $renameResult['message'];
            }
        }

        return redirect()
            ->route('settings.google_sheet.index')
            ->with($status, $message);
    }

    public function test()
    {
        $result = (new GoogleSheetService())->testConnection();

        return redirect()
            ->route('settings.google_sheet.index')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}