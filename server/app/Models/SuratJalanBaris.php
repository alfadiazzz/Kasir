<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuratJalanBaris extends Model
{
    protected $table = 'surat_jalan_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah_rencana' => 'decimal:3', 'jumlah_dikirim_dasar' => 'decimal:3', 'jumlah_diterima_dasar' => 'decimal:3', 'jumlah_rusak_dasar' => 'decimal:3'];
    }

    public function batch(): HasMany
    {
        return $this->hasMany(SuratJalanBatch::class)->orderByRaw("COALESCE(tgl_kedaluwarsa, '9999-12-31')")->orderBy('id');
    }

    public function suratJalan(): BelongsTo
    {
        return $this->belongsTo(SuratJalan::class);
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(SatuanProduk::class, 'satuan_produk_id');
    }
}
