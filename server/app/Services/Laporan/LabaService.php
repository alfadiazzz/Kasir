<?php

namespace App\Services\Laporan;

use Illuminate\Support\Collection;

/**
 * Laba kotor (B3, C5), memakai harga modal yang dipotret saat barang dijual. Baris tanpa harga modal tidak ikut:
 * nilainya (dikurangi returnya) dilaporkan sebagai `tanpa_modal`. Retur baik membatalkan labanya, retur rusak = rugi sebesar
 * nilai yang dikembalikan. Selalu berlaku: omzet = modal + laba + tanpa_modal. HANYA untuk yang boleh `hpp.lihat`.
 */
class LabaService
{
    private const MODAL_JUAL = 'ROUND(b.jumlah_dasar * b.hpp_dasar)';

    /**
     * @param  string  $kelompok  hari | lokasi | produk
     * @return Collection<int|string, array{omzet: int, modal: int, laba: int, persen: ?int, tanpa_modal: int}>
     */
    public function per(string $kelompok, Saringan $f): Collection
    {
        $kunci = fn (string $dok, string $waktu) => match ($kelompok) {
            'hari' => "DATE($waktu)", 'lokasi' => "$dok.lokasi_id", 'produk' => 'b.produk_id'
        };
        $jual = OmzetService::penjualan($f->dari, $f->sebelum, $f->lokasi)->join('transaksi_baris AS b', 'b.transaksi_id', '=', 't.id')
            ->selectRaw($kunci('t', 't.dibuat_pada').' AS kunci, SUM(b.subtotal) AS nilai, SUM('.self::MODAL_JUAL.') AS modal, SUM(IF(b.hpp_dasar IS NULL, b.subtotal, 0)) AS tanpa_modal');
        $retur = OmzetService::retur($f->dari, $f->sebelum, $f->lokasi)->join('retur_baris AS rb', 'rb.retur_id', '=', 'r.id')->join('transaksi_baris AS b', 'b.id', '=', 'rb.transaksi_baris_id')
            ->selectRaw($kunci('r', 'r.diproses_pada')." AS kunci, SUM(rb.nilai) AS nilai, SUM(IF(rb.kondisi = 'baik', ROUND(rb.jumlah_dasar * b.hpp_dasar), 0)) AS modal, SUM(IF(b.hpp_dasar IS NULL, rb.nilai, 0)) AS tanpa_modal");
        [$jual, $retur] = array_map(fn ($q) => $q->when($f->kategori, fn ($q) => $q->join('produk AS p', 'p.id', '=', 'b.produk_id')->where('p.kategori_id', $f->kategori))
            ->groupBy('kunci')->get()->keyBy('kunci'), [$jual, $retur]);

        return $jual->keys()->merge($retur->keys())->unique()->sort()->mapWithKeys(function ($k) use ($jual, $retur) {
            $selisih = fn (string $x) => (int) ($jual[$k]->$x ?? 0) - (int) ($retur[$k]->$x ?? 0);

            return [$k => self::baris($selisih('nilai'), $selisih('modal'), $selisih('tanpa_modal'))];
        });
    }

    public static function baris(int $omzet, int $modal, int $tanpaModal): array
    {
        $dihitung = $omzet - $tanpaModal;
        $laba = $dihitung - $modal;

        return ['omzet' => $omzet, 'modal' => $modal, 'laba' => $laba, 'persen' => $dihitung > 0 ? (int) round($laba * 100 / $dihitung) : null, 'tanpa_modal' => $tanpaModal];
    }
}
