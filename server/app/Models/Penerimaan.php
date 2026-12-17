<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Barang masuk dari supplier. Tidak bisa diubah kecuali kolom pembatalan (B3); tidak pernah dihapus. */
class Penerimaan extends Model
{
    protected $table = 'penerimaan';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['penanda_aktif'];

    private const BOLEH_BERUBAH = ['status', 'dibatalkan_pada', 'dibatalkan_oleh', 'diotorisasi_oleh', 'alasan_batal'];

    protected function casts(): array
    {
        return ['dibuat_pada' => 'datetime', 'dibatalkan_pada' => 'datetime', 'tgl_faktur' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            if (array_diff(array_keys($m->getDirty()), self::BOLEH_BERUBAH) !== []) {
                throw new LogicException('Penerimaan tidak boleh diubah.');
            }
        });
        static::deleting(fn () => throw new LogicException('Penerimaan tidak boleh dihapus.'));
    }

    public function baris(): HasMany
    {
        return $this->hasMany(PenerimaanBaris::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dibuat_oleh');
    }
}
