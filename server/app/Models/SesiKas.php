<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SesiKas extends Model
{
    use Tercatat;

    protected $table = 'sesi_kas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d', 'dibuka_pada' => 'datetime', 'ditutup_pada' => 'datetime', 'rincian_pecahan' => 'array'];
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function perangkat(): BelongsTo
    {
        return $this->belongsTo(Perangkat::class);
    }

    public function pengeluaran(): HasMany
    {
        return $this->hasMany(PengeluaranKas::class);
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class);
    }

    public function terbuka(): bool
    {
        return $this->status === 'buka';
    }
}
