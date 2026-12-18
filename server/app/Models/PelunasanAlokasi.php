<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PelunasanAlokasi extends Model
{
    protected $table = 'pelunasan_alokasi';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function bon(): BelongsTo
    {
        return $this->belongsTo(Bon::class);
    }
}
