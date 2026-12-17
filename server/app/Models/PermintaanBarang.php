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

    public function suratJalan(): HasOne
    {
        return $this->hasOne(SuratJalan::class, 'permintaan_id');
    }
}
