<?php

namespace App\Models;

use App\Enums\Peran;
use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Pengguna extends Authenticatable
{
    use HasApiTokens, HasFactory, Tercatat;

    protected $table = 'pengguna';

    /** Hanya diisi di memori saat PIN baru dibuat (untuk ditampilkan sekali). Tidak pernah disimpan. */
    public ?string $pinPolos = null;

    protected $fillable = ['nama', 'peran', 'lokasi_id', 'pin_kunci', 'aktif', 'pin_diubah_pada'];

    protected $hidden = ['pin_kunci'];

    protected array $tidakDicatat = ['pin_kunci'];

    protected function casts(): array
    {
        return ['peran' => Peran::class, 'aktif' => 'boolean', 'pin_diubah_pada' => 'datetime'];
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function adalahOwner(): bool
    {
        return $this->peran === Peran::Owner;
    }

    public function adalahAdmin(): bool
    {
        return $this->peran === Peran::Admin;
    }

    public function adalahStaf(): bool
    {
        return $this->peran === Peran::Staf;
    }

    /** Owner & admin pusat melihat semua lokasi. */
    public function semuaLokasi(): bool
    {
        return ! $this->adalahStaf();
    }

    public function stafCabang(): bool
    {
        return $this->adalahStaf() && $this->lokasi?->jenis === 'cabang';
    }

    public function stafPusat(): bool
    {
        return $this->adalahStaf() && $this->lokasi?->jenis === 'pusat';
    }

    /** Staf yang boleh memakai Kasir: staf cabang, dan staf pusat selama Toko Pusat aktif. */
    public function stafPenjualan(): bool
    {
        return $this->adalahStaf() && (bool) $this->lokasi?->berjualan();
    }

    public function bolehLokasi(?int $lokasiId): bool
    {
        return $this->semuaLokasi() || ($lokasiId !== null && $this->lokasi_id === $lokasiId);
    }
}
