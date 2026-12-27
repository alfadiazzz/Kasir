<?php

namespace App\Services\Online;

use App\Models\Produk;
use Illuminate\Support\Str;

/** Gambar pengganti selama foto produk belum ada: dipilih dari nama, kategori, dan kemasannya. */
final class GambarProduk
{
    private const DARI_NAMA = [
        'urea' => 'pupuk-1kg-hijau', 'npk' => 'pupuk-1kg-biru', 'kcl' => 'pupuk-1kg-bata', 'za ' => 'pupuk-1kg-cokelat',
        'jagung' => 'benih-jagung', 'cabai' => 'benih-cabai', 'elektrik' => 'sprayer-elektrik', 'nozzle' => 'nozzle', 'sprayer' => 'sprayer',
        'masker' => 'masker', 'sabit' => 'sabit', 'sarung tangan' => 'sarung-tangan', 'roundup' => 'jerigen-hijau', 'curacron' => 'botol-merah',
        'antracol' => 'bungkus-biru', 'decis' => 'botol-hijau',
    ];

    public static function untuk(Produk $p): string
    {
        $nama = Str::lower($p->nama).' ';
        $cocok = collect(self::DARI_NAMA)->first(fn ($_, $kata) => str_contains($nama, $kata));
        $bungkus = $p->satuan->first()?->nama === 'bungkus';

        return asset('toko/gambar/'.($cocok ?? match ($p->kategori?->nama) {
            'Insektisida' => $bungkus ? 'bungkus-krem' : 'botol-biru',
            'Fungisida' => $bungkus ? 'bungkus-krem' : 'botol-cokelat',
            'Herbisida' => $bungkus ? 'bungkus-krem' : 'jerigen-merah',
            'Pupuk' => $p->dijual_curah ? 'pupuk-1kg-hijau' : 'bungkus-biru',
            'Benih' => 'benih-padi',
            'Alat' => 'cangkul',
            default => 'bungkus-krem',
        }).'.svg');
    }
}
