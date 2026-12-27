<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PermintaanBarang extends Model
{
    protected $table = 'permintaan_barang';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['diputuskan_pada' => 'datetime'];
    }

    public function baris(): HasMany
    {
        return $this->hasMany(PermintaanBarangBaris::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diputuskan_oleh');
    }

    public function suratJalan(): HasOne
    {
        // Draf yang dibatalkan tidak dihitung: permintaannya bisa diproses lagi menjadi surat jalan baru.
        return $this->hasOne(SuratJalan::class, 'permintaan_id')->ofMany(['id' => 'max'], fn ($q) => $q->where('status', '!=', 'batal'));
    }
}
