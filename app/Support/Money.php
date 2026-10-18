<?php

namespace App\Support;

/**
 * Money amounts are stored as integer cents (sen).
 */
class Money
{
    /**
     * Convert user input such as "1,234.50", "12.5" or 12 into cents.
     * Returns null when the input is not a valid number.
     */
    public static function toCents(mixed $input): ?int
    {
        if (is_int($input) || is_float($input)) {
            return (int) round($input * 100);
        }

        $normalized = str_replace([',', ' '], '', trim((string) $input));

        if ($normalized === '' || !is_numeric($normalized)) {
            return null;
        }

        return (int) round(((float) $normalized) * 100);
    }

    /**
     * Format cents as a plain decimal string, e.g. 123450 => "1234.50".
     */
    public static function fromCents(?int $cents): string
    {
        return number_format(($cents ?? 0) / 100, 2, '.', '');
    }
}
