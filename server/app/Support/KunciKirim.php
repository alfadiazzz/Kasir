<?php

namespace App\Support;

use App\Exceptions\AturanBisnisException;
use App\Models\KunciIdempotensi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Kunci kiriman yang ikut disimpan di baris transaksi/pelunasan/retur (K-614), dalam DB::transaction yang sama.
 * Kalau server mati sebelum responsnya tersimpan, kiriman ulang menemukan barisnya di sini.
 */
final class KunciKirim
{
    /** Kiriman lain dengan kunci ini masih berjalan; catatannya bukan milik request ini. */
    public bool $sibuk = false;

    public function __construct(public readonly string $kunci, public readonly string $hash, private readonly int $catatanId) {}

    /**
     * Panggil PERTAMA di dalam DB::transaction, sebelum membaca apa pun. Baris catatan dikunci sampai transaksi selesai;
     * kalau server mati, database melepas kuncinya sendiri. Jadi "masih berjalan" tidak perlu ditebak dari waktu.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T|null baris yang sudah tercatat dengan kunci ini
     */
    public function cari(string $model, int $perangkatId, string $jenis = 'kirim'): ?Model
    {
        try {
            $ada = DB::table((new KunciIdempotensi)->getTable())->where('id', $this->catatanId)->lock('for update nowait')->exists();
        } catch (QueryException $e) {
            if (! in_array($e->errorInfo[1] ?? null, [1205, 3572], true)) { // MariaDB, MySQL 8: sedang dikunci
                throw $e;
            }
            $ada = false;
        }
        if (! $ada) {
            $this->sibuk = true;
            throw new AturanBisnisException('Permintaan yang sama sedang diproses. Tunggu sebentar.', 409, ['kode' => 'sedang_diproses']);
        }

        $lama = $model::where("kunci_$jenis", $this->kunci)->first();
        if ($lama && $lama->perangkat_id !== $perangkatId) {
            throw new AturanBisnisException("Sudah tercatat dari komputer lain dengan nomor {$lama->nomor}. Jangan disimpan ulang.", 409, ['kode' => 'kunci_dipakai']);
        }
        if ($lama && $lama->{"hash_$jenis"} !== $this->hash) {
            throw new AturanBisnisException('Idempotency-Key ini sudah dipakai untuk permintaan lain.', 409, ['kode' => 'kunci_dipakai']);
        }

        return $lama;
    }

    /** @return array<string, string> kolom untuk disimpan bersama barisnya */
    public function kolom(string $jenis = 'kirim'): array
    {
        return ["kunci_$jenis" => $this->kunci, "hash_$jenis" => $this->hash];
    }
}
