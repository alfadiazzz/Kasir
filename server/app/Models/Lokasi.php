<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lokasi extends Model
{
    use HasFactory, Tercatat;

    protected $table = 'lokasi';

    protected $fillable = ['kode', 'nama', 'jenis', 'alamat', 'telepon', 'aktif'];

    protected $hidden = ['penanda_pusat'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function adalahPusat(): bool
    {
        return $this->jenis === 'pusat';
    }

    public function pengguna(): HasMany
    {
        return $this->hasMany(Pengguna::class);
    }

    public static function pusat(): ?self
    {
        return static::where('jenis', 'pusat')->first();
    }
}
