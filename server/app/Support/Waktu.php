<?php

namespace App\Support;

use Illuminate\Support\Carbon;

final class Waktu
{
    /** "27 Desember 2026 pukul 10.15 WIB" */
    public static function teks(Carbon $w): string
    {
        return $w->copy()->locale('id')->translatedFormat('j F Y').' pukul '.$w->format('H.i').' WIB';
    }
}
