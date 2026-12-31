<?php

namespace App\Support;

/** Conversions between what people type (taka, pieces, kg) and what is stored (paisa, pieces, grams). */
final class Num
{
    public static function paisa(mixed $taka): int
    {
        return (int) round((float) $taka * 100);
    }

    public static function tk(mixed $paisa): float
    {
        return round(((int) $paisa) / 100, 2);
    }

    /** $variant: object with kind. */
    public static function units(object $variant, mixed $input): int
    {
        return $variant->kind === 'loose' ? (int) round((float) $input * 1000) : (int) round((float) $input);
    }

    public static function show(string $kind, mixed $units): float
    {
        return $kind === 'loose' ? round(((int) $units) / 1000, 3) : (float) $units;
    }

    /** Value of $units at a price given per piece or per kg. */
    public static function amount(string $kind, int $units, float|int|string $price): int
    {
        return (int) round($kind === 'loose' ? $units * (float) $price / 1000 : $units * (float) $price);
    }
}
