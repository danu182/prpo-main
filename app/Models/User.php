<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Models\Department as ModelsDepartment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
// use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles; // PENTING: Import Spatie


class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles; // PENTING: Pakai Trait HasRoles

    protected $fillable = [
        'name',
        'email',
        'password',
        'company_id', // Pastikan company_id ada di sini
        'job_title',
        'is_active',
        'department_id',
        'avatar',      // <--- Tambahkan
        'signature',   // <--- Tambahkan
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // Relasi User ke Company
    public function company()
    {
        return $this->belongsTo(Company::class);
    }


    /**
     * Relasi: Satu User memiliki/berada di satu Departemen (Divisi)
     */
    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }


    // 1. Relasi ke Gudang
    public function warehouses()
    {
        return $this->belongsToMany(\App\Models\Warehouse::class, 'user_warehouse');
    }

    // 2. Fungsi Filter Akses Gudang (SUPER HELPER)
    public function getAccessibleWarehouseIds()
    {
        // Daftar Role "Dewa" yang boleh akses SEMUA gudang (Bisa Anda sesuaikan)
        $superRoles = ['Super Admin', 'Finance', 'Manager', 'Direktur', 'Supervisor'];

        if ($this->hasAnyRole($superRoles)) {
            // Jika dia Bos/Finance, berikan SEMUA ID Gudang yang ada di database
            return \App\Models\Warehouse::pluck('id')->toArray();
        }

        // Jika dia Staff biasa / Orang Gudang, berikan HANYA ID Gudang yang di-assign kepadanya
        return $this->warehouses()->pluck('warehouses.id')->toArray();
    }


    // Tambahkan di $casts pada User.php:
    // 'email_notif_enabled'     => 'boolean',
    // 'email_notif_preferences' => 'array',

    /**
     * Cek apakah user mengizinkan pengiriman email untuk modul & peran tertentu
     *
     * @param string $documentClass (contoh: App\Models\BillRequest)
     * @param string $roleContext   ('approver' atau 'requester')
     */
    public function wantsEmailNotification(string $documentClass, string $roleContext = 'approver'): bool
    {
        if (empty($this->email) || !$this->email_notif_enabled) {
            return false;
        }

        $prefs = $this->email_notif_preferences;

        // Jika user belum pernah mengatur preferensi, default-nya aktif untuk semua modul
        if (empty($prefs) || !is_array($prefs)) {
            return true;
        }

        if ($roleContext === 'approver' && isset($prefs['notify_as_approver']) && !$prefs['notify_as_approver']) {
            return false;
        }

        if ($roleContext === 'requester' && isset($prefs['notify_as_requester']) && !$prefs['notify_as_requester']) {
            return false;
        }

        if (isset($prefs['modules']) && is_array($prefs['modules'])) {
            return in_array($documentClass, $prefs['modules']);
        }

        return true;
    }


}
