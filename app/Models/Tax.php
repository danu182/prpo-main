<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tax extends Model
{
    //  protected $table = 'takes';

     protected $guarded = ['id'];


     protected $casts = [
        'percent'        => 'decimal:2',
        'effective_date' => 'date',
        'is_active'      => 'boolean',
    ];

    public function purchaseOrderItems()
    {
        return $this->hasMany(\App\Models\PurchaseOrderItem::class, 'tax_id');
    }


}
