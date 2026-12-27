<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PesananOnlineBaris extends Model
{
    protected $table = 'pesanan_online_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** HPP hanya untuk owner (prd.md §5). */
    protected $hidden = ['hpp_dasar'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'jumlah_dasar' => 'decimal:3', 'harga_satuan' => 'integer', 'subtotal' => 'integer', 'hpp_dasar' => 'decimal:4'];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function batch(): HasMany
    {
        return $this->hasMany(PesananOnlineBatch::class);
    }
}
