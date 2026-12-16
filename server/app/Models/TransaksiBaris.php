<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransaksiBaris extends Model
{
    protected $table = 'transaksi_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** HPP hanya untuk owner (prd.md §5): jangan ikut ke respons umum. */
    protected $hidden = ['hpp_dasar'];

    protected function casts(): array
    {
        return ['jumlah' => 'decimal:3', 'faktor' => 'decimal:3', 'jumlah_dasar' => 'decimal:3', 'hpp_dasar' => 'decimal:4'];
    }

    public function batch(): HasMany
    {
        return $this->hasMany(TransaksiBarisBatch::class);
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }
}
