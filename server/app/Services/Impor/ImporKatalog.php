<?php

namespace App\Services\Impor;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Support\Barcode;
use App\Support\Jumlah;

/**
 * Impor katalog: satu baris per satuan, dikelompokkan per kode_produk (docs/rencana Tahap 1 §C6).
 * Produk dicocokkan lewat kode_produk; satuan lewat nama satuan. Impor ulang memperbarui, tidak menggandakan.
 */
class ImporKatalog
{
    public const KOLOM = [
        'kode_produk', 'nama', 'merek', 'kategori', 'bahan_aktif', 'punya_kedaluwarsa', 'dijual_curah',
        'satuan', 'faktor', 'satuan_dasar', 'barcode', 'harga_eceran', 'harga_langganan', 'harga_grosir', 'aktif',
    ];

    public const WAJIB = ['kode_produk', 'nama', 'kategori', 'satuan', 'faktor'];

    public const CONTOH = [
        ['DEC100', 'Decis 25 EC 100 ml', 'Bayer', 'Insektisida', 'Deltametrin 25 g/l', 'ya', 'tidak', 'botol', '1', 'ya', '8992761111014', '38.000', '36.500', '', 'ya'],
        ['DEC100', 'Decis 25 EC 100 ml', 'Bayer', 'Insektisida', 'Deltametrin 25 g/l', 'ya', 'tidak', 'dus', '40', 'tidak', '', '1.480.000', '', '1.440.000', 'ya'],
        ['UREA', 'Urea Non-Subsidi', 'Pupuk Indonesia', 'Pupuk', '', 'ya', 'ya', 'kg', '1', 'ya', '', '9.000', '', '', 'ya'],
        ['UREA', 'Urea Non-Subsidi', 'Pupuk Indonesia', 'Pupuk', '', 'ya', 'ya', 'sak', '50', 'tidak', '', '425.000', '', '415.000', 'ya'],
    ];

    /** @return array{baris: list<array>, galat: list<array>, peringatan: list<array>, ringkasan: array} */
    public function periksa(array $baris, string $desimal): array
    {
        $galat = [];
        $peringatan = [];
        $g = function (int $no, string $pesan) use (&$galat) {
            $galat[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$pesan}"];
        };
        $kategori = Kategori::pluck('id', 'nama')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => ['id' => $id, 'nama' => $n]]);

        // Kelompokkan per kode produk
        $grup = [];
        foreach ($baris as $b) {
            $d = $b['data'];
            $no = $b['no'];
            foreach (self::WAJIB as $k) {
                if (Nilai::kosong($d[$k] ?? null)) {
                    $g($no, "kolom {$k} wajib diisi.");

                    continue 2;
                }
            }
            $grup[(string) $d['kode_produk']][] = $b;
        }

        $barcodeFile = [];
        $hasil = [];
        foreach ($grup as $kode => $isi) {
            $pertama = $isi[0]['data'];
            $noP = $isi[0]['no'];
            $produk = [
                'kode' => (string) $kode,
                'nama' => (string) $pertama['nama'],
                'merek' => Nilai::kosong($pertama['merek'] ?? null) ? null : (string) $pertama['merek'],
                'bahan_aktif' => Nilai::kosong($pertama['bahan_aktif'] ?? null) ? null : (string) $pertama['bahan_aktif'],
                'satuan' => [],
            ];
            try {
                $produk['punya_kedaluwarsa'] = Nilai::yaTidak($pertama['punya_kedaluwarsa'] ?? null, true);
                $produk['dijual_curah'] = Nilai::yaTidak($pertama['dijual_curah'] ?? null, false);
                $produk['status'] = Nilai::yaTidak($pertama['aktif'] ?? null, true) ? 'aktif' : 'nonaktif';
            } catch (\InvalidArgumentException $e) {
                $g($noP, $e->getMessage().'.');
            }

            $kat = $kategori->get(mb_strtolower((string) $pertama['kategori']));
            if (! $kat) {
                $saran = $this->saran((string) $pertama['kategori'], $kategori->pluck('nama')->all());
                $g($noP, "kategori '{$pertama['kategori']}' tidak dikenal".($saran ? " (maksud Anda '{$saran}'?)" : '').'. Tambahkan kategorinya dulu di Data › Kategori.');
            } else {
                $produk['kategori_id'] = $kat['id'];
            }

            foreach ($isi as $b) {
                $d = $b['data'];
                $no = $b['no'];
                if ((string) $d['nama'] !== $produk['nama']) {
                    $g($no, "nama produk '{$d['nama']}' berbeda dengan baris lain berkode {$kode} ('{$produk['nama']}').");
                }
                try {
                    $s = [
                        'nama' => (string) $d['satuan'],
                        'faktor' => Nilai::jumlah($d['faktor'], $desimal, 'faktor'),
                        'adalah_dasar' => Nilai::yaTidak($d['satuan_dasar'] ?? null, false),
                        'barcode' => Nilai::kosong($d['barcode'] ?? null) ? null : (string) $d['barcode'],
                        'harga_eceran' => Nilai::rupiah($d['harga_eceran'] ?? null, $desimal),
                        'harga_langganan' => Nilai::rupiah($d['harga_langganan'] ?? null, $desimal),
                        'harga_grosir' => Nilai::rupiah($d['harga_grosir'] ?? null, $desimal),
                    ];
                } catch (\InvalidArgumentException $e) {
                    $g($no, $e->getMessage().'.');

                    continue;
                }
                if (! Jumlah::positif($s['faktor'])) {
                    $g($no, 'faktor harus lebih dari 0.');
                }
                if ($s['adalah_dasar'] && Jumlah::banding($s['faktor'], '1') !== 0) {
                    $g($no, "satuan dasar {$s['nama']} harus berfaktor 1.");
                }
                foreach (['harga_eceran', 'harga_langganan', 'harga_grosir'] as $k) {
                    if ($s[$k] === 0) {
                        $g($no, "{$k} tidak boleh 0 (kosongkan kalau belum ada).");
                    }
                }
                if ($s['harga_eceran'] === null && ($s['harga_langganan'] !== null || $s['harga_grosir'] !== null)) {
                    $g($no, 'harga_eceran wajib diisi kalau harga Langganan/Grosir diisi.');
                }
                if ($s['barcode'] !== null) {
                    if (! Barcode::sah($s['barcode'])) {
                        $g($no, "barcode {$s['barcode']} ".(preg_match('/^\d{8}$|^\d{13}$/', $s['barcode']) ? 'digit ceknya salah.' : 'tidak sah.'));
                    } elseif (isset($barcodeFile[$s['barcode']])) {
                        $g($no, "barcode {$s['barcode']} sudah dipakai di baris {$barcodeFile[$s['barcode']]}.");
                    } else {
                        $barcodeFile[$s['barcode']] = $no;
                        $pakai = SatuanProduk::with('produk')->where('barcode', $s['barcode'])->first();
                        if ($pakai && ($pakai->produk->kode !== (string) $kode || $pakai->nama !== $s['nama'])) {
                            $g($no, "barcode {$s['barcode']} sudah dipakai oleh {$pakai->produk->nama} ({$pakai->nama}).");
                        }
                    }
                }
                if (collect($produk['satuan'])->contains(fn ($x) => mb_strtolower($x['nama']) === mb_strtolower($s['nama']))) {
                    $g($no, "satuan {$s['nama']} ditulis dua kali untuk produk {$kode}.");
                }
                if ($s['harga_eceran'] === null) {
                    $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$produk['nama']} ({$s['nama']}) belum punya harga Eceran, jadi belum bisa dijual."];
                }
                $s['baris'] = $no;
                $produk['satuan'][] = $s;
            }

            $dasar = collect($produk['satuan'])->where('adalah_dasar', true);
            if ($dasar->count() !== 1) {
                $g($noP, "produk {$kode} harus punya tepat satu satuan dasar (kolom satuan_dasar = ya), sekarang {$dasar->count()}.");
            }
            $lama = Produk::with('satuanDasar')->where('kode', $kode)->first();
            if ($lama && $dasar->count() === 1 && $lama->satuanDasar && $lama->satuanDasar->nama !== $dasar->first()['nama']) {
                $g($noP, "produk {$kode} sudah ada dengan satuan dasar '{$lama->satuanDasar->nama}'; satuan dasar tidak bisa diganti lewat impor.");
            }
            $produk['baru'] = $lama === null;
            $hasil[] = $produk;
        }

        usort($galat, fn ($a, $b) => $a['baris'] <=> $b['baris']);

        return [
            'baris' => $hasil,
            'galat' => $galat,
            'peringatan' => $peringatan,
            'ringkasan' => [
                'jumlah_baris' => count($baris),
                'produk_baru' => collect($hasil)->where('baru', true)->count(),
                'produk_diperbarui' => collect($hasil)->where('baru', false)->count(),
                'satuan' => collect($hasil)->sum(fn ($p) => count($p['satuan'])),
            ],
        ];
    }

    public function terapkan(array $produkList): void
    {
        foreach ($produkList as $p) {
            $produk = Produk::firstOrNew(['kode' => $p['kode']]);
            $produk->fill([
                'nama' => $p['nama'], 'merek' => $p['merek'], 'kategori_id' => $p['kategori_id'], 'bahan_aktif' => $p['bahan_aktif'],
                'punya_kedaluwarsa' => $p['punya_kedaluwarsa'], 'dijual_curah' => $p['dijual_curah'], 'status' => $p['status'],
            ])->save();

            foreach ($p['satuan'] as $s) {
                $satuan = SatuanProduk::firstOrNew(['produk_id' => $produk->id, 'nama' => $s['nama']]);
                $satuan->fill([
                    'faktor' => $s['faktor'], 'adalah_dasar' => $s['adalah_dasar'], 'barcode' => $s['barcode'],
                    'harga_eceran' => $s['harga_eceran'], 'harga_langganan' => $s['harga_langganan'], 'harga_grosir' => $s['harga_grosir'],
                    'aktif' => true,
                ])->save();
            }
        }
    }

    private function saran(string $teks, array $pilihan): ?string
    {
        $terbaik = null;
        $jarak = PHP_INT_MAX;
        foreach ($pilihan as $p) {
            $j = levenshtein(mb_strtolower($teks), mb_strtolower($p));
            if ($j < $jarak) {
                [$terbaik, $jarak] = [$p, $j];
            }
        }

        return $jarak <= 3 ? $terbaik : null;
    }
}
