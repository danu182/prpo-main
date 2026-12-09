<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('po_roundings');

        Schema::create('po_roundings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->onDelete('cascade');
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->onDelete('cascade');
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
        Schema::dropIfExists('po_roundings');
    }
};
