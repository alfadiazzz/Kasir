<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuratJalanBatch extends Model
{
    protected $table = 'surat_jalan_batch';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tgl_kedaluwarsa' => 'date', 'jumlah_dasar' => 'decimal:3'];
    }
}
