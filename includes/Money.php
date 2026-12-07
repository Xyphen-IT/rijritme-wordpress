<?php

namespace Rijritme;

final class Money
{
    private const NBSP = "\u{00A0}";

    /** Dutch notation: € 1.499,00, or € 1.499 in "auto" mode when the amount is round. */
    public static function euro(int $cents, string $mode = 'always'): string
    {
        $sign = $cents < 0 ? '-' : '';
        $whole = number_format(intdiv(abs($cents), 100), 0, ',', '.');
        $rest = abs($cents) % 100;

        if ($mode === 'auto' && $rest === 0) {
            return '€'.self::NBSP.$sign.$whole;
        }

        return '€'.self::NBSP.$sign.$whole.','.str_pad((string) $rest, 2, '0', STR_PAD_LEFT);
    }

    /** 17 → "17", 1.5 → "1,5", 0.75 → "0,75". */
    public static function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2, ',', '.'), '0'), ',');
    }
}
