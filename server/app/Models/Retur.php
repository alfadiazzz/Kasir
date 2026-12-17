<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Retur barang. Status menunggu/disetujui belum mengubah stok atau uang. Tidak pernah dihapus. */
class Retur extends Model
{
    use Tercatat;

    protected $table = 'retur';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pengecualian' => 'array', 'dibuat_pada' => 'datetime', 'diproses_pada' => 'datetime', 'dibatalkan_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Retur tidak boleh dihapus.'));
    }

    public function baris(): HasMany
    {
        return $this->hasMany(ReturBaris::class);
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class);
    }

    public function perangkat(): BelongsTo
    {
        return $this->belongsTo(Perangkat::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'kasir_id');
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class);
    }
}
