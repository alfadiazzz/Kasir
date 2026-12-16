<?php

namespace App\Exceptions;

use RuntimeException;

/** Pelanggaran aturan bisnis. Pesannya Bahasa Indonesia dan aman ditampilkan ke pengguna. */
class AturanBisnisException extends RuntimeException
{
    public function __construct(string $pesan, public readonly int $status = 422, public readonly array $data = [])
    {
        parent::__construct($pesan);
    }
}
