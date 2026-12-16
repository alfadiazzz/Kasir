<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pembayaran extends Model
{
    protected $table = 'pembayaran';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dikonfirmasi' => 'boolean'];
    }
}
