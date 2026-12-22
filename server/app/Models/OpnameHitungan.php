<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jumlah fisik per tanggal kedaluwarsa dan kondisi, dengan stok tercatat pada saat dihitung. */
class OpnameHitungan extends Model
{
    public const ALASAN = ['hilang' => 'Hilang', 'rusak' => 'Rusak', 'salah_hitung' => 'Salah hitung sebelumnya', 'dimusnahkan' => 'Dimusnahkan', 'lainnya' => 'Lainnya'];

    protected $table = 'opname_hitungan';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tgl_kedaluwarsa' => 'date', 'fisik' => 'decimal:3', 'sistem' => 'decimal:3', 'selisih' => 'decimal:3'];
    }

    public function baris(): BelongsTo
    {
        return $this->belongsTo(OpnameBaris::class, 'opname_baris_id');
    }
}
