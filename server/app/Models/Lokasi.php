<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lokasi extends Model
{
    use HasFactory, Tercatat;

    protected $table = 'lokasi';

    protected $fillable = ['kode', 'nama', 'jenis', 'alamat', 'telepon', 'aktif', 'melayani_penjualan', 'nama_toko'];

    protected $hidden = ['penanda_pusat'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean', 'melayani_penjualan' => 'boolean'];
    }

    public function adalahPusat(): bool
    {
        return $this->jenis === 'pusat';
    }

    /** Cabang selalu berjualan; gudang pusat hanya kalau Toko Pusat diaktifkan Owner. */
    public function berjualan(): bool
    {
        return $this->jenis === 'cabang' || $this->melayani_penjualan;
    }

    /** Lokasi yang punya kas, omzet, dan piutang. */
    public function scopeYangBerjualan(Builder $q): void
    {
        $q->where(fn ($w) => $w->where('jenis', 'cabang')->orWhere('melayani_penjualan', true));
    }

    /** Nama di struk, kas, dan laporan penjualan. */
    public function namaPenjualan(): string
    {
        return $this->nama_toko ?: $this->nama;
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
