<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class MailSetting extends Model
{
    protected $fillable = [
        'is_enabled', 'mailer', 'host', 'port', 'encryption',
        'username', 'password', 'from_address', 'from_name'
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'port'       => 'integer',
    ];

    public function setPasswordAttribute($value)
{
    if (!empty($value)) {
        $clean = preg_replace('/\s+/', '', trim($value));
        $this->attributes['password'] = Crypt::encryptString($clean);
    }
}

    public function getDecryptedPasswordAttribute(): ?string
    {
        if (empty($this->attributes['password'])) {
            return null;
        }
        try {
            return Crypt::decryptString($this->attributes['password']);
        } catch (\Exception $e) {
            return $this->attributes['password'];
        }
    }

    /**
     * Terapkan konfigurasi SMTP Gmail dari database secara runtime (tanpa .env)
     */
    public static function applyRuntimeConfig(): bool
    {
        $setting = self::first();

        if (!$setting || !$setting->is_enabled || empty($setting->username) || empty($setting->decrypted_password)) {
            return false;
        }

        config([
            'mail.default'                 => 'smtp',
            'mail.mailers.smtp.transport'  => 'smtp',
            'mail.mailers.smtp.host'       => $setting->host ?: 'smtp.gmail.com',
            'mail.mailers.smtp.port'       => $setting->port ?: 587,
            'mail.mailers.smtp.encryption' => $setting->encryption ?: 'tls',
            'mail.mailers.smtp.username'   => $setting->username,
            'mail.mailers.smtp.password'   => $setting->decrypted_password,
            'mail.from.address'            => $setting->from_address ?: $setting->username,
            'mail.from.name'               => $setting->from_name ?: 'Procurement System',
        ]);

        // Reset instance mailer agar Laravel memakai config terbaru
        app('mail.manager')->forgetMailers();

        return true;
    }
}
