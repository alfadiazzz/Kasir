<?php

namespace App\Services\Impor;

use App\Models\Impor;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Services\StokService;
use App\Support\Jumlah;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Impor stok awal per lokasi. Setiap baris menjadi mutasi `stok_awal` yang merujuk ke dokumen impor.
 * Harga modal (opsional, K-002) menjadi HPP awal produk, rata-rata tertimbang.
 */
class ImporStokAwal
{
    public const KOLOM = ['kode_lokasi', 'kode_produk', 'barcode', 'satuan', 'jumlah', 'tgl_kedaluwarsa', 'harga_modal_per_satuan'];

    public const CONTOH = [
        ['NGW', 'DEC100', '', 'botol', '24', '30-06-2027', '31.000'],
        ['NGW', '', '8992761111014', '', '12', '31-01-2027', '31.000'],
        ['NGW', 'UREA', '', 'kg', '137,5', '12-2027', '8.200'],
    ];

    public function __construct(private StokService $stok) {}

    public function periksa(array $baris, string $desimal): array
    {
        $galat = [];
        $peringatan = [];
        $g = function (int $no, string $pesan) use (&$galat) {
            $galat[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$pesan}"];
        };
        $lokasi = Lokasi::all()->keyBy(fn ($l) => strtoupper($l->kode));
        $hasil = [];
        $lokasiDipakai = [];

        foreach ($baris as $b) {
            $d = $b['data'];
            $no = $b['no'];
            $l = $lokasi->get(strtoupper((string) ($d['kode_lokasi'] ?? '')));
            if (! $l) {
                $g($no, Nilai::kosong($d['kode_lokasi'] ?? null) ? 'kode_lokasi wajib diisi.' : "lokasi '{$d['kode_lokasi']}' tidak dikenal.");

                continue;
            }
            if (! $l->aktif) {
                $g($no, "lokasi {$l->nama} sedang nonaktif.");

                continue;
            }

            // Cari produk & satuan
            $satuan = null;
            if (! Nilai::kosong($d['barcode'] ?? null)) {
                $satuan = SatuanProduk::with('produk')->where('barcode', (string) $d['barcode'])->first();
                if (! $satuan && ($p = Produk::where('kode_internal', (string) $d['barcode'])->first())) {
                    $satuan = $p->satuanDasar()->with('produk')->first();
                }
                if (! $satuan) {
                    $g($no, "barcode {$d['barcode']} tidak terdaftar di katalog.");

                    continue;
                }
            }
            $produk = $satuan?->produk;
            if (! Nilai::kosong($d['kode_produk'] ?? null)) {
                $byKode = Produk::where('kode', (string) $d['kode_produk'])->first();
                if (! $byKode) {
                    $g($no, "kode_produk {$d['kode_produk']} tidak ada di katalog. Impor katalog dulu.");

                    continue;
                }
                if ($produk && $produk->id !== $byKode->id) {
                    $g($no, "barcode {$d['barcode']} milik {$produk->nama}, bukan {$byKode->nama}.");

                    continue;
                }
                $produk = $byKode;
            }
            if (! $produk) {
                $g($no, 'isi kode_produk atau barcode.');

                continue;
            }
            if (! Nilai::kosong($d['satuan'] ?? null)) {
                $s2 = $produk->satuan()->where('nama', (string) $d['satuan'])->first();
                if (! $s2) {
                    $g($no, "{$produk->nama} tidak punya satuan '{$d['satuan']}'.");

                    continue;
                }
                if ($satuan && $satuan->id !== $s2->id) {
                    $g($no, "barcode {$d['barcode']} adalah satuan {$satuan->nama}, bukan {$s2->nama}.");

                    continue;
                }
                $satuan = $s2;
            }
            $satuan ??= $produk->satuanDasar;
            if (! $satuan) {
                $g($no, "{$produk->nama} belum punya satuan dasar.");

                continue;
            }

            try {
                $jumlah = Nilai::jumlah($d['jumlah'] ?? null, $desimal);
                $ed = Nilai::tanggal($d['tgl_kedaluwarsa'] ?? null);
                $harga = Nilai::rupiah($d['harga_modal_per_satuan'] ?? null, $desimal);
            } catch (\InvalidArgumentException $e) {
                $g($no, $e->getMessage().'.');

                continue;
            }
            if ($jumlah === null || ! Jumlah::positif($jumlah)) {
                $g($no, 'jumlah wajib diisi dan lebih dari 0.');

                continue;
            }
            $dasar = Jumlah::keDasar($jumlah, $satuan->faktor);
            if (! $produk->dijual_curah && ! preg_match('/\.000$/', $dasar)) {
                $g($no, "{$produk->nama} tidak dijual curah, jadi jumlahnya harus bulat (sekarang ".Jumlah::teks($dasar).' '.($produk->satuanDasar?->nama ?? '').').');

                continue;
            }
            if ($produk->punya_kedaluwarsa && $ed === null) {
                $g($no, "{$produk->nama} wajib punya tanggal kedaluwarsa.");

                continue;
            }
            if (! $produk->punya_kedaluwarsa && $ed !== null) {
                $ed = null;
                $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$produk->nama} tidak memakai tanggal kedaluwarsa, tanggalnya diabaikan."];
            }
            if ($ed !== null && $ed < today()->toDateString()) {
                $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: {$produk->nama} sudah kedaluwarsa ({$ed}); stok tercatat tapi tidak bisa dijual."];
            }
            if ($harga === null) {
                $peringatan[] = ['baris' => $no, 'pesan' => "Baris {$no}: harga modal {$produk->nama} kosong; laporan laba akan menandai \"HPP belum ada\"."];
            }

            $lokasiDipakai[$l->id] = $l;
            $hasil[] = [
                'baris' => $no, 'lokasi_id' => $l->id, 'produk_id' => $produk->id, 'satuan_produk_id' => $satuan->id,
                'jumlah' => $jumlah, 'jumlah_dasar' => $dasar, 'tgl_kedaluwarsa' => $ed,
                'hpp_dasar' => $harga === null ? null : (string) BigDecimal::of($harga)->dividedBy($satuan->faktor, 4, RoundingMode::HalfUp),
            ];
        }

        foreach ($lokasiDipakai as $l) {
            if (MutasiStok::where('lokasi_id', $l->id)->where('jenis', '!=', 'stok_awal')->exists()) {
                $galat[] = ['baris' => 0, 'pesan' => "Lokasi {$l->nama} sudah punya transaksi stok. Stok awal hanya untuk lokasi yang baru mulai; pakai stok opname untuk koreksi."];
            } elseif (MutasiStok::where('lokasi_id', $l->id)->where('jenis', 'stok_awal')->exists()) {
                $peringatan[] = ['baris' => 0, 'pesan' => "Lokasi {$l->nama} sudah pernah diimpor stok awalnya. Impor ini akan MENAMBAH stok, bukan mengganti."];
            }
        }
        usort($galat, fn ($a, $b) => $a['baris'] <=> $b['baris']);

        return [
            'baris' => $hasil,
            'galat' => $galat,
            'peringatan' => $peringatan,
            'ringkasan' => [
                'jumlah_baris' => count($baris),
                'lokasi' => array_values(array_map(fn ($l) => $l->kode, $lokasiDipakai)),
                'produk' => count(array_unique(array_column($hasil, 'produk_id'))),
            ],
        ];
    }

    public function terapkan(array $baris, Impor $impor): void
    {
        // HPP awal: rata-rata tertimbang (stok lama ber-HPP + baris baru yang punya harga modal).
        $hppBaru = [];
        foreach ($baris as $r) {
            if ($r['hpp_dasar'] !== null) {
                $hppBaru[$r['produk_id']][] = [$r['jumlah_dasar'], $r['hpp_dasar']];
            }
        }
        foreach ($hppBaru as $produkId => $daftar) {
            $produk = Produk::lockForUpdate()->find($produkId);
            $totalQty = BigDecimal::zero();
            $totalNilai = BigDecimal::zero();
            if ($produk->hpp_rata !== null) {
                $stokLama = (string) ($produk->batch()->sum('jumlah') ?: '0');
                $totalQty = BigDecimal::of($stokLama);
                $totalNilai = $totalQty->multipliedBy($produk->hpp_rata);
            }
            foreach ($daftar as [$qty, $hpp]) {
                $totalQty = $totalQty->plus($qty);
                $totalNilai = $totalNilai->plus(BigDecimal::of($qty)->multipliedBy($hpp));
            }
            if ($totalQty->isPositive()) {
                $produk->update(['hpp_rata' => (string) $totalNilai->dividedBy($totalQty, 4, RoundingMode::HalfUp)]);
            }
        }

        foreach ($baris as $r) {
            $produk = Produk::find($r['produk_id']);
            $this->stok->tambah($produk, $r['lokasi_id'], $r['jumlah_dasar'], $r['tgl_kedaluwarsa'], 'stok_awal', $impor, 'baik', "Impor stok awal baris {$r['baris']}");
        }
    }
}
