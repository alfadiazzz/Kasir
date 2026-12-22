<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu barang dalam sesi opname. */
class OpnameBaris extends Model
{
    protected $table = 'opname_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['harga_modal'];

    protected function casts(): array
    {
        return ['putaran' => 'integer', 'penanda' => 'integer', 'dihitung_pada' => 'datetime', 'harga_modal' => 'decimal:4'];
    }

    public function hitungan(): HasMany
    {
        return $this->hasMany(OpnameHitungan::class)->orderBy('ed_kunci')->orderBy('kondisi');
    }

    public function opname(): BelongsTo
    {
        return $this->belongsTo(Opname::class);
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }

    public function penghitung(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dihitung_oleh');
    }
}
