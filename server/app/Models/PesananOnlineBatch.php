<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PesananOnlineBatch extends Model
{
    protected $table = 'pesanan_online_batch';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jumlah_dasar' => 'decimal:3'];
    }
}
