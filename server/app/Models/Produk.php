<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use App\Support\Barcode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Produk extends Model
{
    use HasFactory, Tercatat;

    protected $table = 'produk';

    protected $fillable = [
        'kode', 'kode_internal', 'nama', 'merek', 'kategori_id', 'bahan_aktif', 'foto', 'status',
        'dijual_curah', 'dijual_online', 'punya_kedaluwarsa', 'hpp_rata',
    ];

    protected function casts(): array
    {
        return ['dijual_curah' => 'boolean', 'dijual_online' => 'boolean', 'punya_kedaluwarsa' => 'boolean', 'hpp_rata' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        // Setiap produk mendapat kode internal EAN-13 (K-108) dan kode bisnis default.
        static::created(function (Produk $p) {
            $isi = [];
            if (! $p->kode_internal) {
                $isi['kode_internal'] = Barcode::kodeInternal($p->id);
            }
            if (! $p->kode) {
                $isi['kode'] = 'P'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT);
            }
            if ($isi) {
                $p->forceFill($isi)->saveQuietly();
            }
        });
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class);
    }

    public function satuan(): HasMany
    {
        return $this->hasMany(SatuanProduk::class)->orderBy('faktor');
    }

    public function satuanDasar(): HasOne
    {
        return $this->hasOne(SatuanProduk::class)->where('adalah_dasar', true);
    }

    public function batch(): HasMany
    {
        return $this->hasMany(BatchStok::class);
    }

    /** Produk dengan riwayat stok tidak boleh dihapus, hanya dinonaktifkan. */
    public function punyaRiwayat(): bool
    {
        return MutasiStok::where('produk_id', $this->id)->exists();
    }
}
