<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'password',
        'company_id',
        'job_title',
        'is_active',
        'department_id',
        'avatar',
        'signature',
        'email_notif_enabled',
        'email_notif_preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'       => 'datetime',
            'password'                => 'hashed',
            'is_active'               => 'boolean',
            'email_notif_enabled'     => 'boolean',
            'email_notif_preferences' => 'array',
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
        $superRoles = ['Super Admin', 'Finance', 'Manager', 'Direktur', 'Supervisor'];

        if ($this->hasAnyRole($superRoles)) {
            return \App\Models\Warehouse::pluck('id')->toArray();
        }

        return $this->warehouses()->pluck('warehouses.id')->toArray();
    }

    /**
     * Cek apakah user mengizinkan pengiriman email untuk modul & peran tertentu
     *
     * @param string $modelClass (contoh: App\Models\BillRequest)
     * @param string $role       ('approver' atau 'requester')
     */
    public function wantsEmailNotification(string $modelClass, string $role): bool
    {
        if (!$this->is_active || !$this->email_notif_enabled || empty($this->email)) {
            return false;
        }

        // Lewati email dummy bawaan seeder
        if (str_ends_with(strtolower($this->email), '@app.com') || str_ends_with(strtolower($this->email), '@example.com')) {
            return false;
        }

        $prefs = is_array($this->email_notif_preferences) ? $this->email_notif_preferences : [];
        $roleKey = $role === 'approver' ? 'notify_as_approver' : 'notify_as_requester';

        // Default false jika belum dicentang
        if (empty($prefs[$roleKey])) {
            return false;
        }

        $modules = $prefs['modules'] ?? [];
        return in_array($modelClass, $modules);
    }
}
