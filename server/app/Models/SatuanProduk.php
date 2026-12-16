<?php

namespace App\Models;

use App\Enums\Tingkat;
use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SatuanProduk extends Model
{
    use HasFactory, Tercatat;

    protected $table = 'satuan_produk';

    protected $fillable = [
        'produk_id', 'nama', 'faktor', 'adalah_dasar', 'barcode', 'harga_eceran', 'harga_langganan', 'harga_grosir', 'aktif',
    ];

    protected $hidden = ['penanda_dasar'];

    protected function casts(): array
    {
        return [
            'faktor' => 'decimal:3',
            'adalah_dasar' => 'boolean',
            'aktif' => 'boolean',
            'harga_eceran' => 'integer',
            'harga_langganan' => 'integer',
            'harga_grosir' => 'integer',
        ];
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function hargaPusat(Tingkat $tingkat): ?int
    {
        return $this->{$tingkat->kolom()};
    }
}
