<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Hitungan jumlah stok (DECIMAL 3 angka) tanpa float (K-110).
 * Semua nilai masuk/keluar berupa string berdesimal titik, mis. "2.500".
 */
final class Jumlah
{
    public const SKALA = 3;

    public static function bulat(string|int|float $nilai): string
    {
        return (string) BigDecimal::of(is_float($nilai) ? (string) $nilai : $nilai)
            ->toScale(self::SKALA, RoundingMode::HalfUp);
    }

    /** Jumlah dalam satuan tertentu → satuan dasar. 2 dus × 12 = "24.000". */
    public static function keDasar(string|int $jumlah, string|int $faktor): string
    {
        return self::bulat((string) BigDecimal::of($jumlah)->multipliedBy($faktor));
    }

    public static function tambah(string $a, string $b): string
    {
        return self::bulat((string) BigDecimal::of($a)->plus($b));
    }

    public static function kurang(string $a, string $b): string
    {
        return self::bulat((string) BigDecimal::of($a)->minus($b));
    }

    public static function banding(string $a, string $b): int
    {
        return BigDecimal::of($a)->compareTo($b);
    }

    public static function positif(string $a): bool
    {
        return BigDecimal::of($a)->isPositive();
    }

    public static function min(string $a, string $b): string
    {
        return self::banding($a, $b) <= 0 ? self::bulat($a) : self::bulat($b);
    }

    public static function negasi(string $a): string
    {
        return self::bulat((string) BigDecimal::of($a)->negated());
    }

    /** "2.500" → "2,5"; "1250.000" → "1.250" (untuk pesan ke pengguna). */
    public static function teks(string $a): string
    {
        $d = BigDecimal::of($a)->toScale(self::SKALA, RoundingMode::HalfUp);
        [$bulat, $pecahan] = explode('.', (string) $d) + [1 => ''];
        $neg = str_starts_with($bulat, '-');
        $bulat = number_format((int) ltrim($bulat, '-'), 0, ',', '.');
        $pecahan = rtrim($pecahan, '0');

        return ($neg ? '-' : '').$bulat.($pecahan !== '' ? ','.$pecahan : '');
    }
}
