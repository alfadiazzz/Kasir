<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;

class Rekening extends Model
{
    use Tercatat;

    protected $table = 'rekening';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}
