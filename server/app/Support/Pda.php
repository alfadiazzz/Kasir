<?php

namespace App\Support;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Models\Pengguna;
use App\Models\Perangkat;

/** Aksi stok gudang hanya dari PDA (perangkat Gudang) di lokasi staf itu sendiri (K-104). */
final class Pda
{
    public static function pastikan(Pengguna $staf, ?Perangkat $perangkat, int $lokasiId): void
    {
        if (! $staf->adalahStaf() || $staf->lokasi_id !== $lokasiId) {
            throw new AturanBisnisException('Tindakan ini hanya untuk staf di lokasi tersebut.', 403);
        }
        if ($perangkat?->jenis !== JenisPerangkat::Gudang || $perangkat->lokasi_id !== $lokasiId) {
            throw new AturanBisnisException('Tindakan stok gudang hanya bisa dari PDA Gudang di lokasi ini.', 403);
        }
    }
}
