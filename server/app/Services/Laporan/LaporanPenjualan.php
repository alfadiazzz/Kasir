<?php

namespace App\Services\Laporan;

use App\Models\Lokasi;

class LaporanPenjualan
{
    private const KOLOM = [['omzet', 'Omzet', 'rupiah'], ['penjualan', 'Penjualan', 'rupiah'], ['retur', 'Retur', 'rupiah'], ['transaksi', 'Transaksi', 'angka'], ['rata', 'Rata-rata per transaksi', 'rupiah']];

    public function __construct(private OmzetService $omzet) {}

    public function buat(Saringan $f): array
    {
        $rentang = [$f->dari, $f->sebelum, $f->lokasi, $f->kategori];
        $perHari = $this->omzet->per('hari', ...$rentang);
        $perLokasi = $this->omzet->per('lokasi', ...$rentang);
        $nama = Lokasi::get()->mapWithKeys(fn ($l) => [$l->id => $l->namaPenjualan()]);
        $kosong = array_fill_keys(['penjualan', 'transaksi', 'bon', 'retur', 'omzet'], 0);
        $hari = collect($f->hari())->map(fn ($h) => ['tanggal' => $h] + $this->baris($perHari[$h] ?? $kosong));
        $cabang = $perLokasi->map(fn ($x, $id) => ['lokasi' => $nama[$id]] + $this->baris($x))->sortByDesc('omzet')->values();
        $total = $this->baris(OmzetService::jumlahkan($perLokasi));
        $metode = $f->kategori ? null : $this->omzet->metode($f->dari, $f->sebelum, $f->lokasi);

        return [
            'ringkasan' => array_merge([
                ['label' => 'Omzet', 'nilai' => $total['omzet'], 'tipe' => 'rupiah'],
                ['label' => 'Transaksi', 'nilai' => $total['transaksi'], 'tipe' => 'angka'],
                ['label' => 'Rata-rata per transaksi', 'nilai' => $total['rata'], 'tipe' => 'rupiah'],
                ['label' => 'Penjualan', 'nilai' => $total['penjualan'], 'tipe' => 'rupiah'],
                ['label' => 'Retur', 'nilai' => $total['retur'], 'tipe' => 'rupiah'],
            ], $metode ? [
                ['label' => 'Tunai', 'nilai' => $metode['tunai'], 'tipe' => 'rupiah'],
                ['label' => 'Transfer', 'nilai' => $metode['transfer'], 'tipe' => 'rupiah'],
                ['label' => 'Bon', 'nilai' => $metode['bon'], 'tipe' => 'rupiah'],
            ] : []),
            'grafik' => [
                ['judul' => 'Omzet per hari', 'jenis' => 'garis', 'tipe' => 'rupiah', 'data' => $hari->map(fn ($h) => ['label' => $h['tanggal'], 'nilai' => $h['omzet']])],
                ['judul' => 'Omzet per cabang', 'jenis' => 'batang', 'tipe' => 'rupiah', 'data' => $cabang->map(fn ($c) => ['label' => $c['lokasi'], 'nilai' => $c['omzet']])],
            ],
            'tabel' => [
                new Tabel('hari', 'Per hari', [['tanggal', 'Tanggal', 'tanggal'], ...self::KOLOM], $hari),
                new Tabel('cabang', 'Per cabang', [['lokasi', 'Cabang', 'teks'], ...self::KOLOM], $cabang),
            ],
            'catatan' => $f->kategori ? ['Metode bayar tidak ditampilkan karena dicatat per transaksi, bukan per kategori.'] : [],
        ];
    }

    private function baris(array $x): array
    {
        return ['omzet' => $x['omzet'], 'penjualan' => $x['penjualan'], 'retur' => $x['retur'], 'transaksi' => $x['transaksi'],
            'rata' => $x['transaksi'] ? (int) round($x['penjualan'] / $x['transaksi']) : 0];
    }
}
