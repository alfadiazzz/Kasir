<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Hanya ditambah. */
class PengeluaranKas extends Model
{
    protected $table = 'pengeluaran_kas';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pengeluaran kas tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Pengeluaran kas tidak boleh dihapus.'));
    }
}
