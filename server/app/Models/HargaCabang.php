<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class HargaCabang extends Model
{
    use Tercatat;

    protected $table = 'harga_cabang';

    protected $fillable = [
        'satuan_produk_id', 'lokasi_id', 'tingkat', 'harga', 'berlaku_mulai', 'berlaku_sampai', 'persetujuan_id', 'dicabut_pada',
    ];

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'berlaku_mulai' => 'datetime',
            'berlaku_sampai' => 'date',
            'dicabut_pada' => 'datetime',
        ];
    }

    /** Harga cabang yang berlaku pada waktu tertentu (berlaku_sampai inklusif sampai akhir hari WIB). */
    public function scopeBerlakuPada(Builder $q, Carbon $waktu): Builder
    {
        return $q->whereNull('dicabut_pada')
            ->where('berlaku_mulai', '<=', $waktu)
            ->where(fn ($w) => $w->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $waktu->toDateString()));
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(SatuanProduk::class, 'satuan_produk_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }
}
