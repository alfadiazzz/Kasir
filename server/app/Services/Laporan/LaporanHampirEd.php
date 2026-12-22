<?php

namespace App\Services\Laporan;

use App\Models\BatchStok;
use App\Services\Gudang\StokInfoService;
use App\Services\PengaturanService;

class LaporanHampirEd
{
    public function __construct(private StokInfoService $stok, private PengaturanService $pengaturan) {}

    public function buat(Saringan $f): array
    {
        $batch = $this->stok->queryHampirEd()->with(['produk.satuanDasar', 'lokasi'])->when($f->lokasi, fn ($q) => $q->where('lokasi_id', $f->lokasi))
            ->when($f->kategori, fn ($q) => $q->whereHas('produk', fn ($p) => $p->where('kategori_id', $f->kategori)))
            ->orderBy('tgl_kedaluwarsa')->orderBy('lokasi_id')->orderBy('id')->get();

        return [
            'ringkasan' => [
                ['label' => 'Barang', 'nilai' => $batch->unique('produk_id')->count(), 'tipe' => 'angka'],
                ['label' => 'Batch', 'nilai' => $batch->count(), 'tipe' => 'angka'],
                ['label' => 'Sudah lewat', 'nilai' => $batch->filter(fn ($b) => $b->tgl_kedaluwarsa->lt(today()))->count(), 'tipe' => 'angka'],
            ],
            'grafik' => [],
            'tabel' => [new Tabel('batch', 'Hampir kedaluwarsa', [
                ['nama', 'Barang', 'teks'], ['kedaluwarsa', 'Kedaluwarsa', 'tanggal'], ['sisa_hari', 'Sisa hari', 'angka'], ['lokasi', 'Lokasi', 'teks'], ['jumlah', 'Jumlah', 'jumlah'], ['satuan_dasar', 'Satuan', 'teks'],
            ], $batch, fn (BatchStok $b) => [
                'nama' => $b->produk->nama, 'kedaluwarsa' => $b->tgl_kedaluwarsa->toDateString(), 'sisa_hari' => (int) today()->diffInDays($b->tgl_kedaluwarsa, false),
                'lokasi' => $b->lokasi->nama, 'jumlah' => (string) $b->jumlah, 'satuan_dasar' => $b->produk->satuanDasar?->nama, 'penting' => $b->tgl_kedaluwarsa->lt(today()),
            ])],
            'catatan' => ['Keadaan sekarang, sampai '.(int) $this->pengaturan->get('ed_peringatan_gudang_hari').' hari ke depan. Barang yang sudah lewat tidak bisa dijual.'],
        ];
    }
}
