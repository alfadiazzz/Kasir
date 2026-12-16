<?php

namespace App\Support;

use App\Models\Pengguna;
use App\Models\Perangkat;

/**
 * Siapa yang sedang bertindak, dari perangkat mana. Diisi middleware autentikasi
 * dan dipakai log aktivitas serta mutasi stok.
 */
final class Konteks
{
    public ?Pengguna $pengguna = null;

    public ?Perangkat $perangkat = null;

    public ?string $ip = null;

    public static function saat(): self
    {
        return app(self::class);
    }

    public function lokasiId(): ?int
    {
        return $this->pengguna?->lokasi_id ?? $this->perangkat?->lokasi_id;
    }
}
