<?php

namespace App\Services;

use App\Models\AppSetting;
use Google_Client;
use Google_Service_Sheets;
use Google_Service_Sheets_ValueRange;
use GuzzleHttp\Client;

class GoogleSheetService
{
    protected $client;
    protected $service;
    protected $spreadsheetId;

    public function __construct()
    {
        $this->client = new Google_Client();
        $this->client->setApplicationName('ERP ProcureApp');
        $this->client->setScopes([Google_Service_Sheets::SPREADSHEETS]);
        $this->client->setAuthConfig(storage_path('app/google-service-account.json'));
        $this->client->setAccessType('offline');

        $guzzleClient = new Client(['verify' => false]);
        $this->client->setHttpClient($guzzleClient);

        $this->service = new Google_Service_Sheets($this->client);

        // Prioritas baca dari Database, fallback ke .env jika kosong
        $this->spreadsheetId = AppSetting::getValue(
            'google_sheet_opex_id',
            env('GOOGLE_SHEET_OPEX_ID')
        );
    }

    public function getPoTabName(): string
    {
        return (string) AppSetting::getValue(
            'google_sheet_po_tab_name',
            env('GOOGLE_SHEET_PO_TAB_NAME', 'PO')
        );
    }

    public function getOpexTabName(): string
    {
        return (string) AppSetting::getValue(
            'google_sheet_opex_tab_name',
            env('GOOGLE_SHEET_OPEX_TAB_NAME', 'OPEX')
        );
    }

    // Method tambahan untuk tombol "Tes Koneksi" di UI
    public function testConnection(): array
    {
        if (empty($this->spreadsheetId)) {
            return ['ok' => false, 'message' => 'Spreadsheet ID belum diisi.'];
        }

        try {
            $spreadsheet = $this->service->spreadsheets->get($this->spreadsheetId);
            $title = $spreadsheet->getProperties()->getTitle();
            $tabs = collect($spreadsheet->getSheets())
                ->map(fn ($s) => $s->getProperties()->getTitle())
                ->toArray();

            return [
                'ok'      => true,
                'message' => "Terhubung ke \"{$title}\". Tab tersedia: " . implode(', ', $tabs),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function appendRow($tabName, $rowData)
    {
        try {
            $body = new Google_Service_Sheets_ValueRange([
                'values' => [$rowData]
            ]);

            $params = [
                'valueInputOption' => 'USER_ENTERED',
                'insertDataOption' => 'INSERT_ROWS'
            ];

            $range = $tabName . '!A:A';

            $this->service->spreadsheets_values->append(
                $this->spreadsheetId,
                $range,
                $body,
                $params
            );
        } catch (\Exception $e) {
            \Log::error("Gagal Append ke Google Sheet: " . $e->getMessage());
        }
    }

    public function deleteRowsByBillNumber(string $range, string $billNumber)
    {
        if (empty($this->spreadsheetId)) {
            return;
        }

        try {
            $response = $this->service->spreadsheets_values->get($this->spreadsheetId, $range);
            $rows = $response->getValues();

            if (empty($rows)) {
                return;
            }

            $spreadsheet = $this->service->spreadsheets->get($this->spreadsheetId);
            $sheetId = null;
            foreach ($spreadsheet->getSheets() as $sheet) {
                if ($sheet->getProperties()->getTitle() == $range) {
                    $sheetId = $sheet->getProperties()->getSheetId();
                    break;
                }
            }

            if ($sheetId === null) {
                \Log::warning("Google Sheet tab '$range' tidak ditemukan saat hapus baris $billNumber.");
                return;
            }

            $requests = [];

            for ($i = count($rows) - 1; $i >= 0; $i--) {
                $row = $rows[$i];
                $foundMatch = false;

                if (isset($row[10]) && trim($row[10]) === $billNumber) {
                    $foundMatch = true;
                } elseif (isset($row[11]) && trim($row[11]) === $billNumber) {
                    $foundMatch = true;
                } elseif (isset($row[9]) && trim($row[9]) === $billNumber) {
                    $foundMatch = true;
                }

                if ($foundMatch) {
                    $requests[] = new \Google_Service_Sheets_Request([
                        'deleteDimension' => [
                            'range' => [
                                'sheetId'    => $sheetId,
                                'dimension'  => 'ROWS',
                                'startIndex' => $i,
                                'endIndex'   => $i + 1
                            ]
                        ]
                    ]);
                }
            }

            if (!empty($requests)) {
                $batchUpdateRequest = new \Google_Service_Sheets_BatchUpdateSpreadsheetRequest([
                    'requests' => $requests
                ]);

                $this->service->spreadsheets->batchUpdate($this->spreadsheetId, $batchUpdateRequest);
            }
        } catch (\Throwable $e) {
            \Log::error("Gagal menghapus baris di Google Sheet ($billNumber): " . $e->getMessage());
        }
    }

    public function getSpreadsheetInfo(): array
    {
        if (empty($this->spreadsheetId)) {
            return ['ok' => false, 'title' => null, 'tabs' => [], 'url' => null];
        }

        try {
            $spreadsheet = $this->service->spreadsheets->get($this->spreadsheetId);
            $title = $spreadsheet->getProperties()->getTitle();
            $tabs = collect($spreadsheet->getSheets())
                ->map(fn ($s) => $s->getProperties()->getTitle())
                ->toArray();

            return [
                'ok'    => true,
                'title' => $title,
                'tabs'  => $tabs,
                'url'   => "https://docs.google.com/spreadsheets/d/{$this->spreadsheetId}/edit",
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'title' => null, 'tabs' => [], 'url' => null, 'error' => $e->getMessage()];
        }
    }




    public function renameSpreadsheet(string $newTitle): array
    {
        if (empty($this->spreadsheetId)) {
            return ['ok' => false, 'message' => 'Spreadsheet ID belum diisi.'];
        }

        try {
            $request = new \Google_Service_Sheets_BatchUpdateSpreadsheetRequest([
                'requests' => [
                    [
                        'updateSpreadsheetProperties' => [
                            'properties' => [
                                'title' => trim($newTitle),
                            ],
                            'fields' => 'title',
                        ],
                    ],
                ],
            ]);

            $this->service->spreadsheets->batchUpdate($this->spreadsheetId, $request);

            return ['ok' => true, 'message' => "Nama file Google Sheet berhasil diubah menjadi \"{$newTitle}\"."];
        } catch (\Throwable $e) {
            \Log::error("Gagal rename Google Sheet: " . $e->getMessage());
            return ['ok' => false, 'message' => 'Gagal mengubah nama file di Google Drive: ' . $e->getMessage()];
        }
    }


}