<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChargeType extends Model
{


    protected $table='charge_types';

    protected $guarded = ['id'];


    protected $casts = [
        'is_active' => 'boolean',
    ];




}
