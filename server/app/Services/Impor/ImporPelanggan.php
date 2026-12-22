<?php

namespace App\Services\Impor;

use App\Enums\Tingkat;
use App\Exceptions\AturanBisnisException;
use App\Models\Bon;
use App\Models\Impor;
use App\Models\Lokasi;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Services\PengaturanService;
use App\Support\NomorHp;
use App\Support\Rupiah;
use Illuminate\Support\Facades\Gate;

/**
 * Impor pelanggan dan bon awal (K-615, K-616). Bon awal = bon dari buku lama: masuk piutang dan bisa dilunasi,
 * tetapi tanpa transaksi, jadi tidak menyentuh omzet, laba, kas, stok, maupun poin.
 * Pelanggan yang sudah terdaftar tidak diubah; hanya bon awalnya yang ditambahkan.
 */
class ImporPelanggan
{
    public const KOLOM = ['nama', 'no_hp', 'desa', 'tingkat', 'batas_bon', 'sisa_bon', 'tanggal_bon', 'kode_lokasi'];

    public const CONTOH = [
        ['Pak Budi Santoso', '0812-3456-7890', 'Desa Karangasri', 'langganan', '2.000.000', '750.000', '15-10-2026', 'NGW'],
        ['Bu Sri', '', 'Desa Beran', 'eceran', '', '', '', ''],
    ];

    public function __construct(private PengaturanService $pengaturan) {}

    public function periksa(array $baris, string $desimal, Pengguna $oleh): array
    {
        $galat = [];
        $peringatan = [];
        $lokasi = Lokasi::where('jenis', 'cabang')->get()->keyBy(fn ($l) => strtoupper($l->kode));
        [$menurutHp, $menurutNama, $sidikAda, $bonAwalAda] = $this->yangSudahAda();
        $bolehBatas = Gate::forUser($oleh)->allows('pelanggan.atur_batas_bon');
        $batasBawaan = (int) $this->pengaturan->get('bon_batas_bawaan');

        $hasil = [];
        $diFile = []; // orang yang sama di berkas ini → isi baris pertamanya
        $sidikDiFile = [];
        $dilewati = 0;
        foreach ($baris as $b) {
            $no = $b['no'];
            try {
                $r = $this->baca($b['data'], $desimal, $lokasi);
                $r['baris'] = $no;
                if (isset($sidikDiFile[$r['sidik']])) {
                    throw new \InvalidArgumentException("isinya sama persis dengan baris {$sidikDiFile[$r['sidik']]}");
                }
                $sidikDiFile[$r['sidik']] = $no;
                if ($r['sisa_bon'] > 0 && $sidikAda->has($r['sidik'])) {
                    $dilewati++;

                    continue;
                }

                $orang = $r['no_hp'] ?? self::identitas($r['nama'], $r['desa']);
                $pertama = $diFile[$orang] ??= $r;
                foreach (['nama', 'tingkat', 'batas_bon'] as $k) {
                    if (mb_strtolower((string) $r[$k]) !== mb_strtolower((string) $pertama[$k])) {
                        throw new \InvalidArgumentException("$k berbeda dari baris {$pertama['baris']}, padahal pelanggannya sama");
                    }
                }

                $lama = $this->cari($r, $menurutHp, $menurutNama);
                $r['pelanggan_id'] = $lama?->id;
                $r['orang'] = $orang;
                if ($lama) {
                    if ($r['sisa_bon'] > 0 && $bonAwalAda->has("{$lama->id}/{$r['lokasi_id']}")) {
                        throw new \InvalidArgumentException("{$lama->nama} sudah punya bon awal di cabang ini dari impor sebelumnya, dengan jumlah atau tanggal berbeda");
                    }
                    if ($pertama['baris'] === $no) {
                        $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$lama->nama} sudah terdaftar. Datanya tidak diubah".($r['sisa_bon'] > 0 ? ', hanya bon awalnya yang ditambahkan.' : '.')];
                    }
                } else {
                    if ($r['batas_bon'] !== null && $r['batas_bon'] !== $batasBawaan && ! $bolehBatas) {
                        throw new \InvalidArgumentException('batas_bon hanya bisa diisi Owner. Kosongkan kolom ini, atau minta Owner yang mengimpor');
                    }
                    if ($r['no_hp'] !== null && $pertama['baris'] === $no && $menurutNama->has(self::identitas($r['nama'], $r['desa']))) {
                        $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: sudah ada {$r['nama']} di desa yang sama dengan nomor HP lain. Pastikan memang orang yang berbeda."];
                    }
                }
                $batas = $lama ? (int) $lama->batas_bon : $r['batas_bon'];
                if ($batas !== null && $r['sisa_bon'] > $batas) {
                    $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: sisa bon {$r['nama']} (".Rupiah::teks($r['sisa_bon']).') melebihi batas bonnya ('.Rupiah::teks($batas).').'];
                }
                $hasil[] = $r;
            } catch (\InvalidArgumentException $e) {
                $galat[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$e->getMessage()}."];
            }
        }
        if ($dilewati) {
            $peringatan[] = ['baris' => 0, 'pesan' => "{$dilewati} baris dilewati karena bon awalnya sudah pernah diimpor."];
        }

        return [
            'baris' => $hasil, 'galat' => $galat, 'peringatan' => $peringatan,
            'ringkasan' => [
                'jumlah_baris' => count($baris),
                'pelanggan_baru' => count(array_unique(array_column(array_filter($hasil, fn ($r) => $r['pelanggan_id'] === null), 'orang'))),
                'bon_awal' => count(array_filter($hasil, fn ($r) => $r['sisa_bon'] > 0)),
                'total_bon_awal' => Rupiah::teks(array_sum(array_column($hasil, 'sisa_bon'))),
                'dilewati' => $dilewati,
            ],
        ];
    }

    public function terapkan(array $baris, Impor $impor, Pengguna $oleh): void
    {
        // Impor pelanggan diterapkan satu per satu, supaya pemeriksaan di bawah melihat hasil impor lain yang baru selesai.
        Impor::where('jenis', 'pelanggan')->lockForUpdate()->pluck('id');
        if ($this->berubah($baris)) {
            throw new AturanBisnisException('Data pelanggan berubah sejak berkas ini diperiksa. Unggah ulang berkasnya supaya diperiksa lagi.', 409);
        }

        $batasBawaan = (int) $this->pengaturan->get('bon_batas_bawaan');
        $baru = [];
        foreach ($baris as $r) {
            $id = $r['pelanggan_id'] ?? $baru[$r['orang']] ??= Pelanggan::create([
                'nama' => $r['nama'], 'no_hp' => $r['no_hp'], 'alamat' => $r['desa'], 'tingkat' => $r['tingkat'] ?? 'eceran',
                'batas_bon' => $r['batas_bon'] ?? $batasBawaan, 'didaftarkan_di' => $r['lokasi_id'], 'dibuat_oleh' => $oleh->id,
            ])->id;
            if ($r['sisa_bon'] > 0) {
                Bon::create([
                    'transaksi_id' => null, 'tanggal_awal' => $r['tanggal_bon'], 'impor_id' => $impor->id, 'sidik_awal' => $r['sidik'],
                    'pelanggan_id' => $id, 'lokasi_id' => $r['lokasi_id'], 'jumlah' => $r['sisa_bon'],
                ]);
            }
        }
    }

    private function yangSudahAda(): array
    {
        $semua = Pelanggan::get(['id', 'nama', 'no_hp', 'alamat', 'batas_bon']);
        $bon = Bon::whereNotNull('sidik_awal')->get(['pelanggan_id', 'lokasi_id', 'sidik_awal']);

        return [
            $semua->whereNotNull('no_hp')->keyBy('no_hp'), $semua->groupBy(fn ($p) => self::identitas($p->nama, $p->alamat)),
            $bon->pluck('sidik_awal')->flip(), $bon->mapWithKeys(fn ($b) => ["{$b->pelanggan_id}/{$b->lokasi_id}" => true]),
        ];
    }

    /** Pratinjau sudah tidak cocok: pelanggannya kini terdaftar, atau bon awalnya sudah masuk lewat impor lain. */
    private function berubah(array $baris): bool
    {
        [$menurutHp, $menurutNama, $sidikAda, $bonAwalAda] = $this->yangSudahAda();
        foreach ($baris as $r) {
            try {
                $lama = $this->cari($r, $menurutHp, $menurutNama);
            } catch (\InvalidArgumentException) {
                return true;
            }
            if ($lama?->id !== $r['pelanggan_id'] || ($r['sisa_bon'] > 0 && ($sidikAda->has($r['sidik']) || $bonAwalAda->has("{$lama?->id}/{$r['lokasi_id']}")))) {
                return true;
            }
        }

        return false;
    }

    private function baca(array $d, string $desimal, $lokasi): array
    {
        $nama = preg_replace('/\s+/', ' ', trim((string) ($d['nama'] ?? '')));
        $desa = preg_replace('/\s+/', ' ', trim((string) ($d['desa'] ?? '')));
        if ($nama === '') {
            throw new \InvalidArgumentException('nama wajib diisi');
        }
        if (mb_strtolower($nama) === 'umum') {
            throw new \InvalidArgumentException('nama "Umum" dipakai untuk pembeli tidak terdaftar');
        }
        if (mb_strlen($nama) > 100 || mb_strlen($desa) > 255) {
            throw new \InvalidArgumentException('nama paling panjang 100 huruf dan desa 255 huruf');
        }
        $hp = null;
        if (! Nilai::kosong($d['no_hp'] ?? null)) {
            // Excel membuang 0 di depan kalau selnya bertipe angka.
            $mentah = preg_replace('/^8(?=\d)/', '08', preg_replace('/[^\d+]+/', '', (string) $d['no_hp']));
            $hp = NomorHp::normalkan($mentah) ?? throw new \InvalidArgumentException("no_hp \"{$d['no_hp']}\" tidak valid");
        }
        $tingkat = Nilai::kosong($d['tingkat'] ?? null) ? null : mb_strtolower(trim((string) $d['tingkat']));
        if ($tingkat !== null && Tingkat::tryFrom($tingkat) === null) {
            throw new \InvalidArgumentException("tingkat \"{$d['tingkat']}\" tidak dikenal (eceran, langganan, atau grosir)");
        }
        $batas = Nilai::rupiah($d['batas_bon'] ?? null, $desimal, 'batas_bon');
        $sisa = Nilai::rupiah($d['sisa_bon'] ?? null, $desimal, 'sisa_bon') ?? 0;
        $tanggal = Nilai::tanggal($d['tanggal_bon'] ?? null);
        $l = Nilai::kosong($d['kode_lokasi'] ?? null) ? null
            : $lokasi->get(strtoupper((string) $d['kode_lokasi'])) ?? throw new \InvalidArgumentException("kode_lokasi '{$d['kode_lokasi']}' bukan cabang yang terdaftar");
        if ($sisa > 0) {
            if ($tanggal === null || $l === null) {
                throw new \InvalidArgumentException('tanggal_bon dan kode_lokasi wajib diisi kalau ada sisa_bon');
            }
            if ($tanggal > today()->toDateString()) {
                throw new \InvalidArgumentException("tanggal_bon {$tanggal} belum terjadi");
            }
        }

        return [
            'nama' => $nama, 'no_hp' => $hp, 'desa' => $desa === '' ? null : $desa, 'tingkat' => $tingkat, 'batas_bon' => $batas,
            'sisa_bon' => $sisa, 'tanggal_bon' => $sisa > 0 ? $tanggal : null, 'lokasi_id' => $l?->id,
            'sidik' => hash('sha256', json_encode([$hp, self::identitas($nama, $desa), $sisa, $sisa > 0 ? $tanggal : null, $l?->id])),
        ];
    }

    /** Nomor HP menentukan orangnya; tanpa nomor HP, nama + desa. */
    private function cari(array $r, $menurutHp, $menurutNama): ?Pelanggan
    {
        if ($r['no_hp'] !== null && $p = $menurutHp->get($r['no_hp'])) {
            if (mb_strtolower($p->nama) !== mb_strtolower($r['nama'])) {
                throw new \InvalidArgumentException("no_hp {$r['no_hp']} sudah terdaftar atas nama {$p->nama}, bukan {$r['nama']}");
            }

            return $p;
        }
        $sama = $menurutNama->get(self::identitas($r['nama'], $r['desa']), collect());
        if ($r['no_hp'] !== null) {
            $sama = $sama->whereNull('no_hp');
        }
        if ($sama->count() > 1) {
            throw new \InvalidArgumentException("ada {$sama->count()} pelanggan bernama {$r['nama']} di desa yang sama. Isi no_hp supaya jelas yang mana");
        }

        return $sama->first();
    }

    private static function identitas(string $nama, ?string $desa): string
    {
        return mb_strtolower(trim($nama).'|'.trim((string) $desa));
    }
}
