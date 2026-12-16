<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransaksiBarisBatch extends Model
{
    protected $table = 'transaksi_baris_batch';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah_dasar' => 'decimal:3'];
    }
}
