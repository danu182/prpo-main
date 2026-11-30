<?php

namespace App\Imports;

use App\Models\Item;
use App\Models\Category;
use App\Models\Uom;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\DB;

class ItemImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows)
    {
        // 1. Tarik master data menggunakan 'code' sebagai key
        $categories = Category::pluck('id', 'code')->mapWithKeys(function ($id, $code) {
            return [strtolower(trim($code)) => $id];
        })->toArray();

        $uoms = Uom::pluck('id', 'code')->mapWithKeys(function ($id, $code) {
            return [strtolower(trim($code)) => $id];
        })->toArray();

        DB::transaction(function () use ($rows, $categories, $uoms) {
            // Ambil urutan terakhir dari kolom 'code' dengan lockForUpdate agar aman dari tabrakan
            $lastItem = Item::where('code', 'like', 'ITM-%')
                ->orderByRaw('CAST(SUBSTRING(code, 5) AS UNSIGNED) DESC')
                ->lockForUpdate()
                ->first();

            $nextSeq = $lastItem ? ((int) substr($lastItem->code, 4)) + 1 : 1;

            foreach ($rows as $row) {
                // Abaikan jika nama barang kosong
                if (empty($row['nama_barang'])) continue;

                // 2. Pencocokan ID berdasarkan KODE dari Excel
                $catCode = strtolower(trim($row['kode_kategori'] ?? ''));
                $catId   = $categories[$catCode] ?? null;

                $uomCode = strtolower(trim($row['kode_satuan_dasar'] ?? ''));
                $uomId   = $uoms[$uomCode] ?? null;

                // 3. Tangkap nilai format baru (Tipe Barang HANYA STK atau JSA)
                $itemTypeCode = strtoupper(trim($row['kode_tipe_barang_stkjsa'] ?? 'STK'));
                $isTrackable  = strtoupper(trim($row['lacak_inventaris_yn'] ?? 'N')) === 'Y' ? 1 : 0;
                $itemName     = trim($row['nama_barang']);

                // 4. Cek apakah barang sudah ada; jika baru, gunakan nomor urut berikutnya
                $existingItem = Item::where('name', $itemName)->first();
                if ($existingItem) {
                    $codeToUse = $existingItem->code;
                } else {
                    $codeToUse = 'ITM-' . str_pad($nextSeq, 4, '0', STR_PAD_LEFT);
                    $nextSeq++;
                }

                // 5. Simpan atau Update ke Database menggunakan Nama Barang sebagai acuan
                Item::updateOrCreate(
                    ['name' => $itemName],
                    [
                        'code'           => $codeToUse,
                        'category_id'    => $catId,
                        'uom_id'         => $uomId,
                        'item_type_code' => $itemTypeCode,
                        'is_trackable'   => $isTrackable,
                        'min_stock'      => isset($row['stok_minimum']) ? (float) $row['stok_minimum'] : 0,
                        'max_stock'      => isset($row['stok_maksimum']) ? (float) $row['stok_maksimum'] : 0,
                        'specification'  => $row['spesifikasi_bawaan'] ?? null,
                        'is_active'      => 1,
                    ]
                );
            }
        });
    }
}
