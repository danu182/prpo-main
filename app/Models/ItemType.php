<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ItemType extends Model
{
    protected $fillable = ['code', 'name', 'is_active'];


    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(\App\Models\Item::class, 'item_type_id');
    }

}
