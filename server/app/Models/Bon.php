<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Satu bon per transaksi. Sisa = jumlah − terbayar − berkurang_retur (kolom turunan). Tidak pernah dihapus. */
class Bon extends Model
{
    use Tercatat;

    protected $table = 'bon';

    protected $guarded = ['id', 'sisa'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Bon tidak boleh dihapus.'));
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class);
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }
}
