<?php

namespace App\Models;

use App\Support\Konteks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class LogAktivitas extends Model
{
    protected $table = 'log_aktivitas';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sebelum' => 'array', 'sesudah' => 'array', 'dibuat_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Log hanya boleh ditambah.
        static::updating(fn () => throw new LogicException('Log aktivitas tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Log aktivitas tidak boleh dihapus.'));
    }

    public static function catat(string $aksi, ?Model $subjek = null, ?array $sebelum = null, ?array $sesudah = null): self
    {
        $k = Konteks::saat();

        return self::create([
            'pengguna_id' => $k->pengguna?->id,
            'perangkat_id' => $k->perangkat?->id,
            'lokasi_id' => $k->lokasiId(),
            'aksi' => $aksi,
            'subjek_type' => $subjek?->getMorphClass(),
            'subjek_id' => $subjek?->getKey(),
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'ip' => $k->ip,
            'dibuat_pada' => now(),
        ]);
    }

    public function subjek(): MorphTo
    {
        return $this->morphTo();
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }
}
