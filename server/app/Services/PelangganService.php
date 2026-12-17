<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Support\Konteks;
use App\Support\NomorHp;
use Illuminate\Support\Facades\Gate;

/** Pelanggan berlaku di semua cabang. Tingkat harga hanya diatur Owner/Admin (keputusan B1). */
class PelangganService
{
    public function buat(Pengguna $oleh, array $data): Pelanggan
    {
        $tingkat = $this->tingkatBoleh($oleh, $data['tingkat'] ?? null, 'eceran');

        return Pelanggan::create([
            'nama' => $data['nama'],
            'no_hp' => $this->hp($data['no_hp'] ?? null),
            'alamat' => $data['alamat'] ?? null,
            'catatan' => $data['catatan'] ?? null,
            'tingkat' => $tingkat,
            'batas_bon' => (int) app(PengaturanService::class)->get('bon_batas_bawaan'),
            'didaftarkan_di' => Konteks::saat()->lokasiId(),
            'dibuat_oleh' => $oleh->id,
        ]);
    }

    public function ubah(Pengguna $oleh, Pelanggan $p, array $data): Pelanggan
    {
        $perubahan = array_intersect_key($data, array_flip(['nama', 'alamat', 'catatan']));
        if (array_key_exists('no_hp', $data)) {
            $perubahan['no_hp'] = $this->hp($data['no_hp'], $p->id);
        }
        if (array_key_exists('tingkat', $data)) {
            $perubahan['tingkat'] = $this->tingkatBoleh($oleh, $data['tingkat'], $p->tingkat);
        }
        if (array_key_exists('batas_bon', $data)) {
            if (! Gate::forUser($oleh)->allows('pelanggan.atur_batas_bon')) {
                throw new AturanBisnisException('Hanya Owner yang bisa mengatur batas bon.', 403);
            }
            $perubahan['batas_bon'] = (int) $data['batas_bon'];
        }
        if (array_key_exists('aktif', $data)) {
            $this->wajibAturTingkat($oleh);
            $perubahan['aktif'] = $data['aktif'];
        }
        $p->update($perubahan);

        return $p;
    }

    /** Pencarian nama atau nomor HP (boleh ditulis +62…/62…). */
    public function cari(?string $kata, bool $termasukNonaktif = false)
    {
        $q = Pelanggan::query()->withSum(['bon as sisa_bon' => fn ($b) => $b->where('status', 'belum_lunas')], 'sisa')->orderBy('nama')->limit(50);
        if (! $termasukNonaktif) {
            $q->where('aktif', true);
        }
        $kata = trim((string) $kata);
        if ($kata !== '') {
            $angka = preg_replace('/\D+/', '', $kata);
            if (str_starts_with($angka, '62')) {
                $angka = '0'.substr($angka, 2);
            }
            $q->where(function ($w) use ($kata, $angka) {
                $w->where('nama', 'like', '%'.addcslashes($kata, '%_\\').'%');
                if ($angka !== '') {
                    $w->orWhere('no_hp', 'like', $angka.'%');
                }
            });
        }

        return $q->get();
    }

    private function hp(?string $mentah, ?int $kecualiId = null): ?string
    {
        if ($mentah === null || trim($mentah) === '') {
            return null;
        }
        $hp = NomorHp::normalkan($mentah) ?? throw new AturanBisnisException('Nomor HP tidak valid.');
        $ada = Pelanggan::where('no_hp', $hp)->when($kecualiId, fn ($q) => $q->where('id', '!=', $kecualiId))->first();
        if ($ada) {
            throw new AturanBisnisException("Nomor HP ini sudah terdaftar atas nama {$ada->nama}.");
        }

        return $hp;
    }

    private function tingkatBoleh(Pengguna $oleh, ?string $diminta, string $bawaan): string
    {
        if ($diminta === null || $diminta === $bawaan) {
            return $bawaan;
        }
        if ($diminta !== 'eceran') {
            $this->wajibAturTingkat($oleh);
        } elseif (! Gate::forUser($oleh)->allows('pelanggan.atur_tingkat')) {
            $this->wajibAturTingkat($oleh); // staf juga tidak boleh menurunkan tingkat
        }

        return $diminta;
    }

    private function wajibAturTingkat(Pengguna $oleh): void
    {
        if (! Gate::forUser($oleh)->allows('pelanggan.atur_tingkat')) {
            throw new AturanBisnisException('Hanya Owner atau Admin yang bisa mengatur tingkat harga pelanggan.', 403);
        }
    }
}
