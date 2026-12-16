<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kategori extends Model
{
    use HasFactory, Tercatat;

    protected $table = 'kategori';

    protected $fillable = ['nama', 'urutan', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function produk(): HasMany
    {
        return $this->hasMany(Produk::class);
    }
}
