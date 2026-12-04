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
        Schema::create('backup_logs', function (Blueprint $table) {
            $table->id();
            $table->string('disk_name')->default('local');       // local / google / s3
            $table->string('file_name')->nullable();             // Nama file .zip
            $table->string('file_path')->nullable();             // Path lengkap file
            $table->unsignedBigInteger('file_size')->default(0); // Ukuran dalam bytes
            $table->enum('status', ['SUCCESS', 'FAILED']);
            $table->string('triggered_by')->default('SCHEDULE'); // SCHEDULE / MANUAL
            $table->text('message')->nullable();                 // Pesan sukses atau detail error
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('backup_logs');
    }
};
