<?php

namespace App\Services;

use App\Models\Penomoran as Baris;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Nomor urut per lokasi, jenis, dan hari. Baris dikunci (FOR UPDATE) supaya tidak ada nomor ganda atau loncat. */
class Penomoran
{
    public function berikut(int $lokasiId, string $jenis, Carbon $tanggal): int
    {
        return DB::transaction(function () use ($lokasiId, $jenis, $tanggal) {
            $kunci = ['lokasi_id' => $lokasiId, 'jenis' => $jenis, 'tanggal' => $tanggal->toDateString()];
            $cari = fn () => Baris::where($kunci)->lockForUpdate()->first();
            $p = $cari();
            if (! $p) {
                try {
                    $p = Baris::create($kunci + ['terakhir' => 0]);
                } catch (UniqueConstraintViolationException) {
                    $p = $cari(); // dibuat bersamaan oleh request lain
                }
            }
            $p->update(['terakhir' => $p->terakhir + 1]);

            return $p->terakhir;
        });
    }
}
