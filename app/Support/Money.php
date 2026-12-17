<?php

namespace App\Support;

final class Money
{
    public static function format(?int $kopecks): string
    {
        if ($kopecks === null) {
            return '-';
        }

        $decimals = $kopecks % 100 === 0 ? 0 : 2;

        return number_format($kopecks / 100, $decimals, ',', "\u{202F}")."\u{00A0}₽";
    }

    public static function toKopecks(string|int|float|null $rubles): int
    {
        return (int) round((float) str_replace([' ', ','], ['', '.'], (string) $rubles) * 100);
    }

    public static function percent(?float $value): string
    {
        return $value === null ? '-' : number_format($value, 1, ',', '').'%';
    }
}
