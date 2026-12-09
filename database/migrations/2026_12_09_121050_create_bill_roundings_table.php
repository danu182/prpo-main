<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bersihkan tabel jika sempat terbuat setengah saat migration gagal sebelumnya
        Schema::dropIfExists('bill_roundings');

        Schema::create('bill_roundings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_request_id')->constrained('bill_requests')->onDelete('cascade');
            $table->foreignId('bill_item_id')->nullable()->constrained('bill_items')->onDelete('cascade');
            $table->string('rounding_mode', 20)->default('none');
            $table->decimal('step_value', 10, 2)->default(1);
            $table->decimal('raw_amount', 18, 2);
            $table->decimal('rounding_amount', 18, 2);
            $table->decimal('rounded_amount', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_roundings');
    }
};
