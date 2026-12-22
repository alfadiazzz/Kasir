<?php

namespace App\Services\Impor;

use App\Support\Jumlah;
use Illuminate\Support\Carbon;

/** Mengubah teks sel menjadi nilai bertipe. Mengembalikan null kalau kosong; melempar \InvalidArgumentException kalau tidak sah. */
final class Nilai
{
    public static function kosong(mixed $v): bool
    {
        return $v === null || (is_string($v) && trim($v) === '');
    }

    /** "Rp38.000", "38.000", "38000", 38000 → 38000 */
    public static function rupiah(mixed $v, string $desimal, string $nama = 'harga'): ?int
    {
        if (self::kosong($v)) {
            return null;
        }
        $d = self::desimal($v, $desimal, $nama);
        if (! preg_match('/^\d+(\.0+)?$/', $d)) {
            throw new \InvalidArgumentException("{$nama} \"{$v}\" harus angka bulat Rupiah tanpa sen");
        }

        return (int) explode('.', $d)[0];
    }

    /** "2,5" (desimal koma) / "2.5" (desimal titik) / 2.5 → "2.500" */
    public static function jumlah(mixed $v, string $desimal, string $nama = 'jumlah'): ?string
    {
        return self::kosong($v) ? null : Jumlah::bulat(self::desimal($v, $desimal, $nama));
    }

    public static function yaTidak(mixed $v, bool $bawaan): bool
    {
        if (self::kosong($v)) {
            return $bawaan;
        }
        $t = mb_strtolower(trim((string) $v));

        return match (true) {
            in_array($t, ['ya', 'y', '1', 'true', 'iya', 'yes'], true) => true,
            in_array($t, ['tidak', 't', '0', 'false', 'no', 'n', 'tdk'], true) => false,
            default => throw new \InvalidArgumentException("isi \"{$v}\" harus ya atau tidak"),
        };
    }

    /** "31-12-2027", "31/12/2027", "2027-12-31", "12/2027" (akhir bulan) → "2027-12-31" */
    public static function tanggal(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $t = trim((string) $v);
        $hasil = match (true) {
            (bool) preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $t, $m) => [$m[1], $m[2], $m[3]],
            (bool) preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $t, $m) => [$m[3], $m[2], $m[1]],
            (bool) preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $t, $m) => [$m[2], $m[1], null],
            default => null,
        };
        if ($hasil === null) {
            throw new \InvalidArgumentException("tanggal \"{$v}\" tidak dikenali (pakai DD-MM-YYYY)");
        }
        [$y, $mo, $d] = $hasil;
        if (! checkdate((int) $mo, (int) ($d ?? 1), (int) $y)) {
            throw new \InvalidArgumentException("tanggal \"{$v}\" tidak ada di kalender");
        }
        $c = Carbon::create((int) $y, (int) $mo, (int) ($d ?? 1));

        return ($d === null ? $c->endOfMonth() : $c)->toDateString();
    }

    private static function desimal(mixed $v, string $desimal, string $nama): string
    {
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            return rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
        }
        $t = preg_replace('/^rp\s*/i', '', trim((string) $v));
        $t = str_replace(' ', '', $t);
        if ($desimal === ',') {
            $t = str_replace('.', '', $t);   // titik = ribuan
            $t = str_replace(',', '.', $t);
        } else {
            $t = str_replace(',', '', $t);   // koma = ribuan
        }
        if (! preg_match('/^\d+(\.\d+)?$/', $t)) {
            throw new \InvalidArgumentException("{$nama} \"{$v}\" bukan angka");
        }

        return $t;
    }
}
