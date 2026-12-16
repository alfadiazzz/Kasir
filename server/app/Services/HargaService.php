<?php

namespace App\Services;

use App\Enums\Tingkat;
use App\Models\HargaCabang;
use App\Models\SatuanProduk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Menentukan harga jual yang berlaku (prd.md §7.4, keputusan K-001 & K-116).
 *
 * Urutan: harga cabang tingkat itu → harga pusat tingkat itu → (kalau kosong) harga Eceran
 * yang berlaku di cabang itu (harga cabang Eceran → harga pusat Eceran).
 * Satuan tanpa harga Eceran, satuan nonaktif, atau produk yang bukan `aktif` tidak punya harga jual.
 */
class HargaService
{
    public function efektif(SatuanProduk $satuan, int $lokasiId, Tingkat $tingkat, ?Carbon $waktu = null): ?int
    {
        return $this->rincian($satuan, $lokasiId, $tingkat, $waktu)['harga'];
    }

    /**
     * @param  ?Collection  $cabangDimuat  harga cabang berlaku untuk satuan ini, sudah dikelompokkan per tingkat
     *                                     (dipakai sinkron katalog supaya tidak query per satuan); kosong = query sendiri
     * @return array{harga: ?int, sumber: ?string, tingkat_dipakai: ?string, berlaku_sampai: ?string}
     */
    public function rincian(SatuanProduk $satuan, int $lokasiId, Tingkat $tingkat, ?Carbon $waktu = null, ?Collection $cabangDimuat = null): array
    {
        $waktu ??= now();
        $kosong = ['harga' => null, 'sumber' => null, 'tingkat_dipakai' => null, 'berlaku_sampai' => null];

        if (! $satuan->aktif || $satuan->harga_eceran === null || $satuan->produk->status !== 'aktif') {
            return $kosong;
        }

        $cabang = $cabangDimuat ?? self::kelompokkanPerTingkat(
            HargaCabang::where('satuan_produk_id', $satuan->id)
                ->where('lokasi_id', $lokasiId)
                ->berlakuPada($waktu)
                ->orderByDesc('berlaku_mulai')->orderByDesc('id')
                ->get()
        );

        $dari = function (Tingkat $t) use ($cabang, $satuan): ?array {
            if ($c = $cabang->get($t->value)) {
                return ['harga' => $c->harga, 'sumber' => 'cabang', 'tingkat_dipakai' => $t->value, 'berlaku_sampai' => $c->berlaku_sampai?->toDateString()];
            }
            if (($h = $satuan->hargaPusat($t)) !== null) {
                return ['harga' => $h, 'sumber' => 'pusat', 'tingkat_dipakai' => $t->value, 'berlaku_sampai' => null];
            }

            return null;
        };

        return $dari($tingkat) ?? $dari(Tingkat::Eceran) ?? $kosong;
    }

    /** Baris harga cabang (urut terbaru dulu) → satu baris per tingkat. */
    public static function kelompokkanPerTingkat(Collection $baris): Collection
    {
        return $baris->unique('tingkat')->keyBy('tingkat');
    }
}
