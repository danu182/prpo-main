<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillRounding extends Model
{
    protected $table = 'bill_roundings';

    protected $fillable = [
        'bill_request_id',
        'bill_item_id',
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

    public function billRequest()
    {
        return $this->belongsTo(BillRequest::class, 'bill_request_id');
    }

    public function item()
    {
        return $this->belongsTo(BillItem::class, 'bill_item_id');
    }
}
