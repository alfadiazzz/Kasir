<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use Tercatat;

    protected $table = 'supplier';

    protected $fillable = ['nama', 'telepon', 'alamat', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}
