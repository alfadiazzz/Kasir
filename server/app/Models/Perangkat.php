<?php

namespace App\Models;

use App\Enums\JenisPerangkat;
use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\HasApiTokens;

/** Perangkat juga 'pengguna' Sanctum: token perangkat dipakai sebelum login PIN. */
class Perangkat extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens, HasFactory, Tercatat;

    protected $table = 'perangkat';

    protected $fillable = [
        'nama', 'jenis', 'lokasi_id', 'platform', 'versi_aplikasi', 'kode_daftar_hash', 'kode_kedaluwarsa',
        'terdaftar_pada', 'terakhir_aktif', 'dicabut_pada', 'dibuat_oleh',
    ];

    protected $hidden = ['kode_daftar_hash'];

    protected array $tidakDicatat = ['kode_daftar_hash', 'terakhir_aktif'];

    protected function casts(): array
    {
        return [
            'jenis' => JenisPerangkat::class,
            'kode_kedaluwarsa' => 'datetime',
            'terdaftar_pada' => 'datetime',
            'terakhir_aktif' => 'datetime',
            'dicabut_pada' => 'datetime',
        ];
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function dicabut(): bool
    {
        return $this->dicabut_pada !== null;
    }

    public function terdaftar(): bool
    {
        return $this->terdaftar_pada !== null;
    }

    public function status(): string
    {
        return match (true) {
            $this->dicabut() => 'dicabut',
            $this->terdaftar() => 'aktif',
            $this->kode_kedaluwarsa?->isFuture() => 'menunggu_pendaftaran',
            default => 'kode_kedaluwarsa',
        };
    }
}
