<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PercobaanPin extends Model
{
    protected $table = 'percobaan_pin';

    protected $primaryKey = 'perangkat_id';

    public $incrementing = false;

    const CREATED_AT = null;

    const UPDATED_AT = 'diubah_pada';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['terkunci_sampai' => 'datetime'];
    }
}
