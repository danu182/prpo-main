<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcquisitionType extends Model
{
    protected $fillable = ['code', 'name', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function fixedAssets()
    {
        return $this->hasMany(\App\Models\FixedAsset::class, 'acquisition_type_id');
    }

}
