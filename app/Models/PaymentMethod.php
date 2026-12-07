<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    protected $guarded = ['id'];



    protected $casts = [
        'require_reference' => 'boolean',
        'is_active'         => 'boolean',
    ];

    // Relasi ke Pembayaran Tagihan OPEX (menggunakan foreign key payment_method_id)
    public function billPayments()
    {
        return $this->hasMany(\App\Models\BillPayment::class, 'payment_method_id');
    }

    // Relasi ke Pembayaran Vendor (menggunakan nama metode pada kolom payment_method)
    public function vendorPayments()
    {
        return $this->hasMany(\App\Models\VendorPayment::class, 'payment_method', 'name');
    }


}
