<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bank extends Model
{
    protected $guarded = ['id'];


    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Relasi ke Pembayaran Vendor (PO / GR)
    public function vendorPayments()
    {
        return $this->hasMany(\App\Models\VendorPayment::class, 'bank_id');
    }

    // Relasi ke Pembayaran Tagihan OPEX (Bill Request)
    public function billPayments()
    {
        return $this->hasMany(\App\Models\BillPayment::class, 'bank_id');
    }


}
