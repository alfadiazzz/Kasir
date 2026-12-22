<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** Riwayat perubahan stok. Hanya ditambah lewat StokService; tidak pernah diubah/dihapus. */
class MutasiStok extends Model
{
    protected $table = 'mutasi_stok';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah' => 'decimal:3', 'saldo_setelah' => 'decimal:3', 'dibuat_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mutasi stok tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Mutasi stok tidak boleh dihapus.'));
    }

    public function referensi(): MorphTo
    {
        return $this->morphTo();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BatchStok::class, 'batch_id');
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }
}
