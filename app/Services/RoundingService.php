<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class RoundingService
{
    private static ?array $cachedConfig = null;

    public static function getConfig(bool $fresh = false): array
    {
        if (self::$cachedConfig !== null && !$fresh) {
            return self::$cachedConfig;
        }

        $settings = DB::table('system_settings')
            ->whereIn('setting_key', ['rounding_default_mode', 'rounding_up_step', 'rounding_down_step'])
            ->pluck('setting_value', 'setting_key');

        self::$cachedConfig = [
            'default_mode' => $settings['rounding_default_mode'] ?? 'none',
            'up_step'      => max(0.01, (float) ($settings['rounding_up_step'] ?? 1)),
            'down_step'    => max(0.01, (float) ($settings['rounding_down_step'] ?? 1)),
        ];

        return self::$cachedConfig;
    }

    public static function clearCache(): void
    {
        self::$cachedConfig = null;
    }

    public static function calculate(float $amount, ?string $mode = null): float
    {
        $config = self::getConfig();
        $mode   = $mode ?: $config['default_mode'];
        $clean  = round($amount, 4);

        if ($mode === 'up') {
            $step     = $config['up_step'];
            $quotient = round($clean / $step, 6);
            return round(ceil($quotient) * $step, 2);
        }

        if ($mode === 'down') {
            $step     = $config['down_step'];
            $quotient = round($clean / $step, 6);
            return round(floor($quotient) * $step, 2);
        }

        if ($mode === 'nearest') {
            $step     = $config['up_step'];
            $quotient = round($clean / $step, 6);
            return round(round($quotient) * $step, 2);
        }

        return round($clean, 2);
    }
}
