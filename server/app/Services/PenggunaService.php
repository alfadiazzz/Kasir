<?php

namespace App\Services;

use App\Enums\Peran;
use App\Exceptions\AturanBisnisException;
use App\Models\Lokasi;
use App\Models\Pengguna;
use App\Support\Pin;
use Illuminate\Support\Facades\DB;

/** Kelola akun (owner saja, prd.md §7.1). PIN polos hanya dikembalikan sekali lewat $pengguna->pinPolos. */
class PenggunaService
{
    public function buat(string $nama, Peran $peran, ?int $lokasiId, ?string $pin = null): Pengguna
    {
        $this->cekLokasi($peran, $lokasiId);
        $pin ??= $this->pinAcakUnik();
        $this->cekPin($pin);
        $p = Pengguna::create([
            'nama' => $nama, 'peran' => $peran, 'lokasi_id' => $peran === Peran::Staf ? $lokasiId : null,
            'pin_kunci' => Pin::kunci($pin), 'pin_diubah_pada' => now(),
        ]);
        $p->pinPolos = $pin;

        return $p;
    }

    public function ubah(Pengguna $p, array $data): Pengguna
    {
        $peran = isset($data['peran']) ? Peran::from($data['peran']) : $p->peran;
        $lokasiId = array_key_exists('lokasi_id', $data) ? $data['lokasi_id'] : $p->lokasi_id;
        if ($peran !== Peran::Staf) {
            $lokasiId = null;
        }
        $this->cekLokasi($peran, $lokasiId);
        if ($p->adalahOwner() && $peran !== Peran::Owner) {
            $this->janganOwnerTerakhir($p);
        }

        return DB::transaction(function () use ($p, $data, $peran, $lokasiId) {
            $pindahLokasi = $lokasiId !== $p->lokasi_id || $peran !== $p->peran;
            $p->update(array_filter(['nama' => $data['nama'] ?? null], fn ($v) => $v !== null) + ['peran' => $peran, 'lokasi_id' => $lokasiId]);
            if ($pindahLokasi) {
                $p->tokens()->delete(); // harus masuk ulang dengan hak/lokasi baru
            }

            return $p;
        });
    }

    public function resetPin(Pengguna $p, ?string $pin = null): Pengguna
    {
        $pin ??= $this->pinAcakUnik();
        $this->cekPin($pin, $p->id);
        $p->update(['pin_kunci' => Pin::kunci($pin), 'pin_diubah_pada' => now()]);
        $p->tokens()->delete();
        $p->pinPolos = $pin;

        return $p;
    }

    public function aturAktif(Pengguna $p, bool $aktif): Pengguna
    {
        if (! $aktif) {
            if ($p->adalahOwner()) {
                $this->janganOwnerTerakhir($p);
            }
            $p->tokens()->delete();
        }
        $p->update(['aktif' => $aktif]);

        return $p;
    }

    private function cekLokasi(Peran $peran, ?int $lokasiId): void
    {
        if ($peran === Peran::Staf) {
            $l = $lokasiId ? Lokasi::find($lokasiId) : null;
            if (! $l) {
                throw new AturanBisnisException('Staf operasional wajib terikat ke satu lokasi.');
            }
            if (! $l->aktif) {
                throw new AturanBisnisException("Lokasi {$l->nama} sedang nonaktif.");
            }
        }
    }

    private function cekPin(string $pin, ?int $kecuali = null): void
    {
        if (! Pin::formatSah($pin)) {
            throw new AturanBisnisException('PIN harus 6 digit angka.');
        }
        if (Pin::terlaluMudah($pin)) {
            throw new AturanBisnisException('PIN terlalu mudah ditebak (angka sama semua atau berurutan).');
        }
        if (Pengguna::where('pin_kunci', Pin::kunci($pin))->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali))->exists()) {
            throw new AturanBisnisException('PIN ini sudah dipakai akun lain. Pilih PIN lain.');
        }
    }

    private function pinAcakUnik(): string
    {
        do {
            $pin = Pin::acak();
        } while (Pengguna::where('pin_kunci', Pin::kunci($pin))->exists());

        return $pin;
    }

    private function janganOwnerTerakhir(Pengguna $p): void
    {
        if (Pengguna::where('peran', 'owner')->where('aktif', true)->where('id', '!=', $p->id)->doesntExist()) {
            throw new AturanBisnisException('Harus ada minimal satu owner yang aktif.');
        }
    }
}
