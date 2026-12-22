<?php

namespace App\Support;

class Money
{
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

    public static function fromCents(?int $cents): string
    {
        return number_format(($cents ?? 0) / 100, 2, '.', '');
    }
}
