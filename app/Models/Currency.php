<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{


    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function purchaseOrders()
    {
        return $this->hasMany(\App\Models\PurchaseOrder::class, 'currency', 'code');
    }

    public function billRequests()
    {
        return $this->hasMany(\App\Models\BillRequest::class, 'currency', 'code');
    }
}
