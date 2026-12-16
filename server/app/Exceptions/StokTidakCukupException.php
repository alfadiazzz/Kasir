<?php

namespace App\Exceptions;

use App\Support\Jumlah;

class StokTidakCukupException extends AturanBisnisException
{
    public function __construct(public readonly string $namaProduk, public readonly string $tersedia, public readonly string $diminta, string $satuan = '')
    {
        $s = $satuan !== '' ? ' '.$satuan : '';
        parent::__construct(
            "Stok {$namaProduk} tinggal ".Jumlah::teks($tersedia)."{$s}, diminta ".Jumlah::teks($diminta)."{$s}.",
            422,
            ['produk' => $namaProduk, 'tersedia' => $tersedia, 'diminta' => $diminta],
        );
    }
}
