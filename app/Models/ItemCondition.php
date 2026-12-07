<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemCondition extends Model
{
    protected $table ='item_conditions';
    protected $guarded = ['id'];


    protected $casts = [
        'is_active' => 'boolean',
    ];
    
}
