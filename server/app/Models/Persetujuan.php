<?php

namespace App\Models;

use App\Jobs\KirimNotifPersetujuan;
use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Persetujuan extends Model
{
    use Tercatat;

    protected $table = 'persetujuan';

    protected $fillable = [
        'jenis', 'lokasi_id', 'diminta_oleh', 'perangkat_id', 'data', 'status', 'diputuskan_oleh', 'diputuskan_pada', 'catatan', 'berlaku_sampai', 'dipakai_pada',
    ];

    protected static function booted(): void
    {
        static::created(fn (self $z) => KirimNotifPersetujuan::jadwalkan($z));
    }

    protected function casts(): array
    {
        return ['data' => 'array', 'diputuskan_pada' => 'datetime', 'berlaku_sampai' => 'datetime', 'dipakai_pada' => 'datetime'];
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diminta_oleh');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diputuskan_oleh');
    }
}
