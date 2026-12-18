<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** Tidak bisa diubah setelah tersimpan, kecuali kolom pembatalan, cetak_ulang, dan poin_diberikan. Tidak pernah dihapus. */
class Transaksi extends Model
{
    use Tercatat;

    protected $table = 'transaksi';

    public $timestamps = false;

    protected $guarded = ['id'];

    private const BOLEH_BERUBAH = ['status', 'dibatalkan_pada', 'dibatalkan_oleh', 'diotorisasi_oleh', 'alasan_batal', 'cetak_ulang', 'poin_diberikan'];

    protected function casts(): array
    {
        return ['dibuat_pada' => 'datetime', 'dibatalkan_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            if (array_diff(array_keys($m->getDirty()), self::BOLEH_BERUBAH) !== []) {
                throw new LogicException('Transaksi tidak boleh diubah.');
            }
        });
        static::deleting(fn () => throw new LogicException('Transaksi tidak boleh dihapus.'));
    }

    public function baris(): HasMany
    {
        return $this->hasMany(TransaksiBaris::class);
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(Pembayaran::class);
    }

    public function bonnya(): HasOne
    {
        return $this->hasOne(Bon::class);
    }

    public function retur(): HasMany
    {
        return $this->hasMany(Retur::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function sesiKas(): BelongsTo
    {
        return $this->belongsTo(SesiKas::class);
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class);
    }

    public function kasir(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'kasir_id');
    }
}
