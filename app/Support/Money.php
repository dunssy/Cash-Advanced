<?php

namespace App\Support;

class Money
{
    /**
     * Format nominal uang ke format Rupiah Indonesia dengan dukungan desimal opsional (maksimal 2 digit).
     */
    public static function format(float|int|string|null $amount): string
    {
        $val = round((float) ($amount ?? 0), 2);
        $hasDecimals = abs($val - round($val)) >= 0.005;

        return number_format($val, $hasDecimals ? 2 : 0, ',', '.');
    }
}
