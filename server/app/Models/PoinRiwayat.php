<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Riwayat poin. Hanya ditambah lewat PoinService; tidak pernah diubah/dihapus. */
class PoinRiwayat extends Model
{
    protected $table = 'poin_riwayat';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dibuat_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat poin tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat poin tidak boleh dihapus.'));
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class);
    }
}
