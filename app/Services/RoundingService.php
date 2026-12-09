<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class RoundingService
{
    private static ?array $cachedConfig = null;

    /**
     * Ambil konfigurasi pembulatan dari tabel system_settings
     */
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

    /**
     * Hitung nilai akhir setelah dibulatkan
     */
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
            return round(round($quotient, 0, PHP_ROUND_HALF_UP) * $step, 2);
        }

        return round($clean, 2);
    }

    /**
     * Kembalikan detail lengkap (raw_amount, rounding_amount, final_amount, step_value)
     * untuk disimpan ke tabel terpisah seperti bill_roundings / po_roundings
     */
    public static function calculateDetail(float $amount, ?string $mode = null): array
    {
        $config      = self::getConfig();
        $activeMode  = $mode ?: $config['default_mode'];
        $rawAmount   = round($amount, 2);
        $finalAmount = self::calculate($amount, $activeMode);
        $diff        = round($finalAmount - $rawAmount, 2);
        $stepValue   = ($activeMode === 'down') ? $config['down_step'] : $config['up_step'];

        return [
            'rounding_mode'   => $activeMode,
            'step_value'      => $stepValue,
            'raw_amount'      => $rawAmount,
            'rounding_amount' => $diff,
            'final_amount'    => $finalAmount,
        ];
    }

    /**
     * Khusus aturan pembulatan HANYA untuk baris item pertama ($index === 0)
     * Mengembalikan null jika bukan baris pertama
     */
    public static function calculateForLine(int $lineIndex, float $amount, ?string $mode = null): ?array
    {
        if ($lineIndex !== 0) {
            return null;
        }

        return self::calculateDetail($amount, $mode);
    }
}
