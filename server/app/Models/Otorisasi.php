<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Otorisasi extends Model
{
    protected $table = 'otorisasi';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['kedaluwarsa' => 'datetime', 'dipakai_pada' => 'datetime', 'dibuat_pada' => 'datetime'];
    }

    public function pemilik(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'pengguna_id');
    }
}
