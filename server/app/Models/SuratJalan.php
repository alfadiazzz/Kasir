<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Surat jalan antar lokasi: draf → dikirim (dalam perjalanan) → diterima. Tidak pernah dihapus. */
class SuratJalan extends Model
{
    protected $table = 'surat_jalan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dikirim_pada' => 'datetime', 'diterima_pada' => 'datetime', 'selisih_dicek_pada' => 'datetime', 'ada_selisih' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Surat jalan tidak boleh dihapus.'));
    }

    public function baris(): HasMany
    {
        return $this->hasMany(SuratJalanBaris::class);
    }

    public function asal(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'asal_lokasi_id');
    }

    public function tujuan(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class, 'tujuan_lokasi_id');
    }

    public function permintaan(): BelongsTo
    {
        return $this->belongsTo(PermintaanBarang::class, 'permintaan_id');
    }
}
