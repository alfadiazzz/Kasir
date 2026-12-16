<?php

namespace App\Support;

final class Rupiah
{
    /** 1250000 → "Rp1.250.000" */
    public static function teks(int $nilai): string
    {
        return ($nilai < 0 ? '-' : '').'Rp'.number_format(abs($nilai), 0, ',', '.');
    }
}
