<?php

namespace App\Support;

/** Nomor HP Indonesia disimpan ternormalisasi ke bentuk 08… (0812…, +62812…, 62812… dianggap sama). */
final class NomorHp
{
    public static function normalkan(?string $mentah): ?string
    {
        $angka = preg_replace('/\D+/', '', (string) $mentah);
        if (str_starts_with($angka, '62')) {
            $angka = '0'.substr($angka, 2);
        }

        return preg_match('/^08\d{7,12}$/', $angka) ? $angka : null;
    }
}
