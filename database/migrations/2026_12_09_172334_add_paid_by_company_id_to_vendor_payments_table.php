<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('vendor_payments', 'paid_by_company_id')) {
                $table->foreignId('paid_by_company_id')
                    ->nullable()
                    ->after('vendor_invoice_id')
                    ->constrained('companies')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('vendor_payments', function (Blueprint $table) {
            if (Schema::hasColumn('vendor_payments', 'paid_by_company_id')) {
                $table->dropForeign(['paid_by_company_id']);
                $table->dropColumn('paid_by_company_id');
            }
        });
    }
};
