<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Pembayaran bon. Tidak pernah dihapus; koreksi lewat pembatalan. */
class Pelunasan extends Model
{
    use Tercatat;

    protected $table = 'pelunasan';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dibuat_pada' => 'datetime', 'dibatalkan_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Pelunasan tidak boleh dihapus.'));
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(PelunasanAlokasi::class);
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'kasir_id');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(Rekening::class);
    }
}
