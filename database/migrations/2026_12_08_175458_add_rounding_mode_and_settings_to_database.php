<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambah kolom rounding_mode pada tabel bill_requests
        Schema::table('bill_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('bill_requests', 'rounding_mode')) {
                $table->string('rounding_mode', 20)->default('none')->after('currency');
            }
        });

        // 2. Masukkan 3 pengaturan default pembulatan ke tabel system_settings
        if (Schema::hasTable('system_settings')) {
            $defaults = [
                [
                    'setting_key'   => 'rounding_default_mode',
                    'setting_value' => 'none',
                ],
                [
                    'setting_key'   => 'rounding_up_step',
                    'setting_value' => '1',
                ],
                [
                    'setting_key'   => 'rounding_down_step',
                    'setting_value' => '1',
                ],
            ];

            foreach ($defaults as $row) {
                $exists = DB::table('system_settings')
                    ->where('setting_key', $row['setting_key'])
                    ->exists();

                if (!$exists) {
                    $insertData = [
                        'setting_key'   => $row['setting_key'],
                        'setting_value' => $row['setting_value'],
                    ];

                    if (Schema::hasColumn('system_settings', 'created_at')) {
                        $insertData['created_at'] = now();
                    }
                    if (Schema::hasColumn('system_settings', 'updated_at')) {
                        $insertData['updated_at'] = now();
                    }

                    DB::table('system_settings')->insert($insertData);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('bill_requests', function (Blueprint $table) {
            if (Schema::hasColumn('bill_requests', 'rounding_mode')) {
                $table->dropColumn('rounding_mode');
            }
        });

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')
                ->whereIn('setting_key', [
                    'rounding_default_mode',
                    'rounding_up_step',
                    'rounding_down_step',
                ])
                ->delete();
        }
    }
};
