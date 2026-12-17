<?php

namespace App\Services;

use App\Models\Penomoran as Baris;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor urut per lokasi, jenis, dan hari. Baris dikunci (FOR UPDATE) supaya tidak ada nomor ganda atau loncat.
 *
 * Panggil siapkan() DI LUAR DB::transaction sebelum berikut() (K-318). Kalau baris hari itu belum ada,
 * SELECT ... FOR UPDATE di dalam transaksi memasang gap lock; dua request yang lalu sama-sama INSERT
 * ke celah itu saling menunggu dan MySQL membatalkan salah satunya (deadlock 1213, uji paralel 17 Des 2026).
 */
class Penomoran
{
    /** Pastikan baris nomor hari itu ada. INSERT IGNORE di luar transaksi langsung commit, tanpa gap lock. Aman dipanggil berkali-kali. */
    public function siapkan(int $lokasiId, string $jenis, Carbon $tanggal): void
    {
        Baris::insertOrIgnore(['lokasi_id' => $lokasiId, 'jenis' => $jenis, 'tanggal' => $tanggal->toDateString(), 'terakhir' => 0]);
    }

    public function berikut(int $lokasiId, string $jenis, Carbon $tanggal): int
    {
        return DB::transaction(function () use ($lokasiId, $jenis, $tanggal) {
            $kunci = ['lokasi_id' => $lokasiId, 'jenis' => $jenis, 'tanggal' => $tanggal->toDateString()];
            $cari = fn () => Baris::where($kunci)->lockForUpdate()->first();
            $p = $cari();
            if (! $p) {
                // Cadangan bila siapkan() tidak dipanggil (mis. test langsung). Jalur ini yang bisa deadlock saat ramai.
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
