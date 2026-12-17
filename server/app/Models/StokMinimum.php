<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StokMinimum extends Model
{
    use Tercatat;

    protected $table = 'stok_minimum';

    protected $fillable = ['produk_id', 'lokasi_id', 'jumlah_dasar'];

    protected function casts(): array
    {
        return ['jumlah_dasar' => 'decimal:3'];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }
}
