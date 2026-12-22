<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use LogicException;

/** Sesi stok opname: berjalan → ditutup → menunggu → selesai; kembali ke berjalan kalau ada yang dihitung ulang. */
class Opname extends Model
{
    public const AKTIF = ['berjalan', 'ditutup', 'menunggu'];

    protected $table = 'opname';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['putaran' => 'integer', 'ditutup_pada' => 'datetime', 'selesai_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Opname tidak boleh dihapus.'));
    }

    public function baris(): HasMany
    {
        return $this->hasMany(OpnameBaris::class);
    }

    public function hitungan(): HasManyThrough
    {
        return $this->hasManyThrough(OpnameHitungan::class, OpnameBaris::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class);
    }

    public function pemulai(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dimulai_oleh');
    }
}
