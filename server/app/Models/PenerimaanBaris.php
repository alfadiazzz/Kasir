<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaanBaris extends Model
{
    protected $table = 'penerimaan_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah' => 'decimal:3', 'faktor' => 'decimal:3', 'jumlah_dasar' => 'decimal:3', 'tgl_kedaluwarsa' => 'date', 'harga_beli_dasar' => 'decimal:4'];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(SatuanProduk::class, 'satuan_produk_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BatchStok::class, 'batch_id');
    }
}
