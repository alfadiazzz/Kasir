<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/** Satu bon per transaksi, atau bon awal dari impor (tanpa transaksi, K-615). Sisa = jumlah − terbayar − berkurang_retur (kolom turunan). Tidak pernah dihapus. */
class Bon extends Model
{
    use Tercatat;

    protected $table = 'bon';

    protected $guarded = ['id', 'sisa'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Bon tidak boleh dihapus.'));
    }

    protected function casts(): array
    {
        return ['tanggal_awal' => 'date'];
    }

    /** Bon tertua dulu, menurut tanggal transaksi atau tanggal bon awal. */
    public function scopeTertuaDulu(Builder $q): void
    {
        $q->leftJoin('transaksi', 'transaksi.id', '=', 'bon.transaksi_id')->select('bon.*')
            ->orderByRaw('COALESCE(transaksi.dibuat_pada, bon.tanggal_awal)')->orderBy('bon.id');
    }

    public function sumber(): string
    {
        return $this->transaksi?->nomor ?? 'Bon awal';
    }

    public function tanggal(): Carbon
    {
        return $this->transaksi?->dibuat_pada ?? $this->tanggal_awal;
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
