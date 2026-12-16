<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stok per produk + lokasi + tanggal kedaluwarsa + kondisi, dalam satuan dasar.
 * JANGAN mengubah `jumlah` langsung: selalu lewat App\Services\StokService.
 */
class BatchStok extends Model
{
    protected $table = 'batch_stok';

    protected $guarded = ['id'];

    protected $hidden = ['ed_kunci'];

    protected function casts(): array
    {
        return ['tgl_kedaluwarsa' => 'date', 'jumlah' => 'decimal:3'];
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
