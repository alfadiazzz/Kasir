<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Pengaturan;

/** Angka yang bisa diatur owner. Nilai awal di config/tani99.php, perubahan di tabel `pengaturan`. */
class PengaturanService
{
    private ?array $cache = null;

    public function get(string $kunci): mixed
    {
        $def = config("tani99.pengaturan.$kunci");
        if ($def === null) {
            throw new \InvalidArgumentException("Pengaturan tidak dikenal: $kunci");
        }
        $this->cache ??= Pengaturan::pluck('nilai', 'kunci')->all();

        return array_key_exists($kunci, $this->cache) ? $this->cache[$kunci] : $def['nilai'];
    }

    /** @return list<array{kunci: string, nilai: mixed, tipe: string, label: string, bawaan: mixed}> */
    public function semua(): array
    {
        $hasil = [];
        foreach (config('tani99.pengaturan') as $k => $def) {
            $hasil[] = ['kunci' => $k, 'nilai' => $this->get($k), 'tipe' => $def['tipe'], 'label' => $def['label'], 'bawaan' => $def['nilai']];
        }

        return $hasil;
    }

    public function ubah(array $nilai, ?int $penggunaId): void
    {
        foreach ($nilai as $k => $v) {
            $def = config("tani99.pengaturan.$k");
            if ($def === null) {
                throw new AturanBisnisException("Pengaturan '$k' tidak dikenal.");
            }
            $v = match ($def['tipe']) {
                'integer' => filter_var($v, FILTER_VALIDATE_INT) !== false && (int) $v >= 0
                    ? (int) $v : throw new AturanBisnisException("{$def['label']} harus angka bulat 0 atau lebih."),
                default => is_scalar($v) && trim((string) $v) !== ''
                    ? trim((string) $v) : throw new AturanBisnisException("{$def['label']} tidak boleh kosong."),
            };
            $p = Pengaturan::findOrNew($k);
            $p->kunci = $k;
            $p->fill(['nilai' => $v, 'diubah_oleh' => $penggunaId])->save();
        }
        $this->cache = null;
    }
}
