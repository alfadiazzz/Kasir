<?php

namespace App\Services;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\TokenAkses;
use App\Models\TokenPush;
use App\Support\Konteks;
use Illuminate\Support\Facades\DB;

/** Pendaftaran perangkat ke lokasi (prd.md §7.1, keputusan K-103). */
class PerangkatService
{
    private const ABJAD = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // tanpa 0/O, 1/I/L

    /** @return array{0: Perangkat, 1: string} perangkat dan kode daftar polos (tampil sekali) */
    public function buat(string $nama, JenisPerangkat $jenis, ?int $lokasiId, ?Pengguna $oleh): array
    {
        $lokasi = $lokasiId ? Lokasi::find($lokasiId) : null;
        match ($jenis) {
            JenisPerangkat::Manajemen => $lokasiId === null ?: throw new AturanBisnisException('Perangkat Manajemen tidak terikat ke lokasi.'),
            JenisPerangkat::Kasir => $lokasi?->berjualan() ?: throw new AturanBisnisException($lokasi ? 'Aktifkan dulu "Melayani penjualan" di gudang pusat, baru daftarkan komputer kasirnya.' : 'Komputer kasir harus didaftarkan ke sebuah lokasi.'),
            JenisPerangkat::Gudang => $lokasi !== null ?: throw new AturanBisnisException('Perangkat gudang harus didaftarkan ke sebuah lokasi.'),
        };
        if ($lokasi && ! $lokasi->aktif) {
            throw new AturanBisnisException("Lokasi {$lokasi->nama} sedang nonaktif.");
        }

        $kode = $this->kodeAcak();
        $p = Perangkat::create([
            'nama' => $nama,
            'jenis' => $jenis,
            'lokasi_id' => $lokasiId,
            'kode_daftar_hash' => hash('sha256', $kode),
            'kode_kedaluwarsa' => now()->addMinutes(config('tani99.kode_daftar_menit')),
            'dibuat_oleh' => $oleh?->id,
        ]);

        return [$p, $kode];
    }

    /** Kode daftar baru untuk perangkat yang belum terdaftar (mis. kode lama kedaluwarsa). */
    public function kodeBaru(Perangkat $p): string
    {
        if ($p->terdaftar() || $p->dicabut()) {
            throw new AturanBisnisException('Perangkat ini sudah terdaftar atau dicabut. Buat perangkat baru untuk mendaftar ulang.');
        }
        $kode = $this->kodeAcak();
        $p->update(['kode_daftar_hash' => hash('sha256', $kode), 'kode_kedaluwarsa' => now()->addMinutes(config('tani99.kode_daftar_menit'))]);

        return $kode;
    }

    /** @return array{0: Perangkat, 1: string} perangkat dan token perangkat polos */
    public function daftar(string $kode, ?string $platform, ?string $versi): array
    {
        return DB::transaction(function () use ($kode, $platform, $versi) {
            $kode = strtoupper(preg_replace('/[\s-]/', '', $kode));
            $p = Perangkat::where('kode_daftar_hash', hash('sha256', $kode))->lockForUpdate()->first();
            if (! $p || $p->terdaftar() || $p->dicabut() || ! $p->kode_kedaluwarsa?->isFuture()) {
                throw new AturanBisnisException('Kode pendaftaran salah atau sudah kedaluwarsa. Minta kode baru ke owner/admin.');
            }
            $p->update([
                'terdaftar_pada' => now(),
                'kode_daftar_hash' => null,
                'kode_kedaluwarsa' => null,
                'platform' => $platform,
                'versi_aplikasi' => $versi,
            ]);
            Konteks::saat()->perangkat = $p;
            LogAktivitas::catat('perangkat.terdaftar', $p);

            return [$p, $p->createToken('perangkat')->plainTextToken];
        });
    }

    public function cabut(Perangkat $p): Perangkat
    {
        return DB::transaction(function () use ($p) {
            $p->update(['dicabut_pada' => now(), 'kode_daftar_hash' => null]);
            // Token perangkat & semua sesi pengguna di perangkat ini langsung mati.
            $p->tokens()->delete();
            TokenAkses::where('perangkat_id', $p->id)->delete();

            return $p;
        });
    }

    public function aturTokenPush(Perangkat $p, Pengguna $u, string $token, string $platform): void
    {
        if ($p->jenis !== JenisPerangkat::Manajemen) {
            throw new AturanBisnisException('Notifikasi hanya untuk aplikasi Manajemen.');
        }
        DB::transaction(function () use ($p, $u, $token, $platform) {
            // Aplikasi yang dipasang ulang bisa membawa alamat yang sama ke perangkat baru.
            TokenPush::where('token', $token)->where('perangkat_id', '!=', $p->id)->delete();
            TokenPush::updateOrCreate(['perangkat_id' => $p->id], ['pengguna_id' => $u->id, 'token' => $token, 'platform' => $platform]);
        });
    }

    private function kodeAcak(): string
    {
        do {
            $kode = '';
            for ($i = 0; $i < 8; $i++) {
                $kode .= self::ABJAD[random_int(0, strlen(self::ABJAD) - 1)];
            }
        } while (Perangkat::where('kode_daftar_hash', hash('sha256', $kode))->exists());

        return $kode;
    }
}
