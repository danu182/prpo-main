<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bill_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('bill_payments', 'bank_id')) {
                $table->unsignedBigInteger('bank_id')->nullable()->after('payment_method_id');
            }

            if (!Schema::hasColumn('bill_payments', 'bank_name')) {
                $table->string('bank_name', 255)->nullable()->after('bank_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bill_payments', function (Blueprint $table) {
            $columnsToDrop = [];

            if (Schema::hasColumn('bill_payments', 'bank_name')) {
                $columnsToDrop[] = 'bank_name';
            }

            if (Schema::hasColumn('bill_payments', 'bank_id')) {
                $columnsToDrop[] = 'bank_id';
            }

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
