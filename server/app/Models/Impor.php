<?php

namespace App\Models;

use App\Models\Concerns\Tercatat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Impor extends Model
{
    use Tercatat;

    protected $table = 'impor';

    protected $fillable = ['jenis', 'nama_file', 'status', 'ringkasan', 'galat', 'peringatan', 'baris', 'pengguna_id', 'diterapkan_pada'];

    protected $hidden = ['baris'];

    protected array $tidakDicatat = ['baris', 'galat', 'peringatan'];

    protected function casts(): array
    {
        return ['ringkasan' => 'array', 'galat' => 'array', 'peringatan' => 'array', 'baris' => 'array', 'diterapkan_pada' => 'datetime'];
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class);
    }
}
