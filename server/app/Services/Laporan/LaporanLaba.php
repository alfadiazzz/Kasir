<?php

namespace App\Services\Laporan;

use App\Models\Lokasi;
use App\Models\Produk;
use App\Support\Rupiah;

/** Owner saja. */
class LaporanLaba
{
    private const KOLOM = [['laba', 'Laba kotor', 'rupiah'], ['persen', 'Laba %', 'persen'], ['omzet', 'Omzet', 'rupiah'], ['modal', 'Harga modal', 'rupiah'], ['tanpa_modal', 'Belum ada harga modal', 'rupiah']];

    public function __construct(private LabaService $laba) {}

    public function buat(Saringan $f): array
    {
        $perHari = $this->laba->per('hari', $f);
        $hari = collect($f->hari())->map(fn ($h) => ['tanggal' => $h] + ($perHari[$h] ?? LabaService::baris(0, 0, 0)));
        $lokasi = Lokasi::get()->mapWithKeys(fn ($l) => [$l->id => $l->namaPenjualan()]);
        $cabang = $this->laba->per('lokasi', $f)->map(fn ($x, $id) => ['lokasi' => $lokasi[$id]] + $x)->sortByDesc('laba')->values();
        $perProduk = $this->laba->per('produk', $f);
        $nama = Produk::whereIn('id', $perProduk->keys())->pluck('nama', 'id');
        $produk = $perProduk->map(fn ($x, $id) => ['nama' => $nama[$id]] + $x)->sortByDesc('laba')->values();
        $total = LabaService::baris($perHari->sum('omzet'), $perHari->sum('modal'), $perHari->sum('tanpa_modal'));
        $tanpa = $produk->where('tanpa_modal', '!=', 0)->sortByDesc('tanpa_modal')->values();

        return [
            'ringkasan' => [
                ['label' => 'Laba kotor', 'nilai' => $total['laba'], 'tipe' => 'rupiah'],
                ['label' => 'Persen laba', 'nilai' => $total['persen'], 'tipe' => 'persen'],
                ['label' => 'Omzet', 'nilai' => $total['omzet'], 'tipe' => 'rupiah'],
                ['label' => 'Harga modal', 'nilai' => $total['modal'], 'tipe' => 'rupiah'],
                ['label' => 'Belum ada harga modal', 'nilai' => $total['tanpa_modal'], 'tipe' => 'rupiah'],
            ],
            'grafik' => [['judul' => 'Laba kotor per hari', 'jenis' => 'garis', 'tipe' => 'rupiah', 'data' => $hari->map(fn ($h) => ['label' => $h['tanggal'], 'nilai' => $h['laba']])]],
            'tabel' => array_merge([
                new Tabel('hari', 'Per hari', [['tanggal', 'Tanggal', 'tanggal'], ...self::KOLOM], $hari),
                new Tabel('cabang', 'Per cabang', [['lokasi', 'Cabang', 'teks'], ...self::KOLOM], $cabang),
                new Tabel('produk', 'Per produk', [['nama', 'Produk', 'teks'], ...self::KOLOM], $produk),
            ], $tanpa->isEmpty() ? [] : [
                new Tabel('tanpa_modal', 'Belum ada harga modal', [['nama', 'Produk', 'teks'], ['tanpa_modal', 'Penjualan', 'rupiah']], $tanpa),
            ]),
            'catatan' => array_merge(
                $tanpa->isEmpty() ? [] : [Rupiah::teks($total['tanpa_modal']).' penjualan belum ada harga modalnya, jadi tidak ikut dihitung dalam laba. Daftar barangnya ada di tabel "Belum ada harga modal".'],
                ['Harga modal yang dipakai adalah yang tercatat saat barang dijual. Retur barang rusak dihitung sebagai rugi.'],
            ),
        ];
    }
}
