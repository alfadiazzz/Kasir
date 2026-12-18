<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturBaris extends Model
{
    protected $table = 'retur_baris';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function retur(): BelongsTo
    {
        return $this->belongsTo(Retur::class);
    }

    public function transaksiBaris(): BelongsTo
    {
        return $this->belongsTo(TransaksiBaris::class);
    }

    public function batch(): HasMany
    {
        return $this->hasMany(ReturBarisBatch::class);
    }
}
