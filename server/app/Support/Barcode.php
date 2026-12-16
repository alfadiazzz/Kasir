<?php

namespace App\Support;

/** Validasi barcode dan pembuatan kode internal (K-108, K-109). */
final class Barcode
{
    public static function digitCek(string $tanpaCek): int
    {
        $jumlah = 0;
        $digit = array_reverse(str_split($tanpaCek));
        foreach ($digit as $i => $d) {
            $jumlah += (int) $d * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $jumlah % 10) % 10;
    }

    /** 13 atau 8 digit angka diperiksa sebagai EAN; format lain diterima apa adanya. */
    public static function sah(string $kode): bool
    {
        if (! preg_match('/^[\x21-\x7E]{1,40}$/', $kode)) {
            return false;
        }
        if (preg_match('/^\d{13}$/', $kode) || preg_match('/^\d{8}$/', $kode)) {
            return self::digitCek(substr($kode, 0, -1)) === (int) substr($kode, -1);
        }

        return true;
    }

    public static function kodeInternal(int $urut): string
    {
        $dasar = '20'.str_pad((string) $urut, 10, '0', STR_PAD_LEFT);

        return $dasar.self::digitCek($dasar);
    }
}
