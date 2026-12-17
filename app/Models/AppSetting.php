<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class AppSetting extends Model
{
    protected $fillable = ['key', 'value', 'label', 'description'];

    public static function getValue(string $key, $default = null)
    {
        return Cache::remember("app_setting_{$key}", 3600, function () use ($key, $default) {
            $row = static::where('key', $key)->first();
            return ($row && $row->value !== null && $row->value !== '') ? $row->value : $default;
        });
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => trim((string) $value)]
        );
        Cache::forget("app_setting_{$key}");
    }
}