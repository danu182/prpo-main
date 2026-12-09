<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoRounding extends Model
{
    protected $table = 'po_roundings';

    protected $fillable = [
        'purchase_order_id',
        'purchase_order_item_id',
        'rounding_mode',
        'step_value',
        'raw_amount',
        'rounding_amount',
        'rounded_amount',
    ];

    protected $casts = [
        'step_value'      => 'decimal:2',
        'raw_amount'      => 'decimal:2',
        'rounding_amount' => 'decimal:2',
        'rounded_amount'  => 'decimal:2',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function item()
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }
}
