<?php

namespace App\Services\Laporan;

use App\Services\PengaturanService;

class LaporanProduk
{
    public function __construct(private ProdukTerjualService $produk, private PengaturanService $pengaturan) {}

    public function buat(Saringan $f): array
    {
        $produk = $this->produk->hitung($f->dari, $f->sebelum, $f->lokasi, $f->kategori);
        $kategori = $produk->groupBy('kategori_id')->map(fn ($p) => [
            'kategori' => $p[0]['kategori'], 'omzet' => $p->sum('omzet'), 'penjualan' => $p->sum('penjualan'), 'retur' => $p->sum('retur'),
        ])->sortByDesc('omzet')->values();
        $n = (int) $this->pengaturan->get('beranda_terlaris_jumlah');
        $uang = [['omzet', 'Omzet', 'rupiah'], ['penjualan', 'Penjualan', 'rupiah'], ['retur', 'Retur', 'rupiah']];

        return [
            'ringkasan' => [
                ['label' => 'Omzet', 'nilai' => $produk->sum('omzet'), 'tipe' => 'rupiah'],
                ['label' => 'Retur', 'nilai' => $produk->sum('retur'), 'tipe' => 'rupiah'],
                ['label' => 'Jenis barang terjual', 'nilai' => $produk->where('penjualan', '>', 0)->count(), 'tipe' => 'angka'],
            ],
            'grafik' => [['judul' => "$n produk terlaris", 'jenis' => 'batang', 'tipe' => 'rupiah', 'data' => $produk->take($n)->map(fn ($p) => ['label' => $p['nama'], 'nilai' => $p['omzet']])->values()]],
            'tabel' => [
                new Tabel('produk', 'Per produk', [['nama', 'Produk', 'teks'], ['kategori', 'Kategori', 'teks'], ['jumlah', 'Terjual', 'jumlah'], ['satuan_dasar', 'Satuan', 'teks'], ...$uang], $produk),
                new Tabel('kategori', 'Per kategori', [['kategori', 'Kategori', 'teks'], ...$uang], $kategori),
            ],
            'catatan' => ['Urut omzet terbesar. Jumlah terjual sudah dikurangi retur. Kategori mengikuti kategori produk saat ini.'],
        ];
    }
}
