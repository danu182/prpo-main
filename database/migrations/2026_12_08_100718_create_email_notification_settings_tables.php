<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tabel Konfigurasi SMTP Gmail (Dikelola Admin di UI Settings)
        Schema::create('mail_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(false); // Master Switch
            $table->string('mailer')->default('smtp');
            $table->string('host')->default('smtp.gmail.com');
            $table->integer('port')->default(587);
            $table->string('encryption')->default('tls'); // tls atau ssl
            $table->string('username')->nullable();       // Alamat Gmail pengirim
            $table->text('password')->nullable();         // 16 digit App Password Gmail (dienkripsi)
            $table->string('from_address')->nullable();
            $table->string('from_name')->default('Procurement System');
            $table->timestamps();
        });

        // 2. Kolom Preferensi Notifikasi pada Tabel Users
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_notif_enabled')->default(true)->after('email');
            // Menyimpan preferensi detail dalam JSON:
            // {"notify_as_approver": true, "notify_as_requester": true, "modules": ["App\\Models\\BillRequest", ...]}
            $table->json('email_notif_preferences')->nullable()->after('email_notif_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_settings');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_notif_enabled', 'email_notif_preferences']);
        });
    }
};
