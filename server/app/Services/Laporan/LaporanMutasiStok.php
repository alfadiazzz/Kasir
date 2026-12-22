<?php

namespace App\Services\Laporan;

use App\Models\MutasiStok;
use App\Models\Pengguna;

class LaporanMutasiStok
{
    private const JENIS = ['stok_awal' => 'Stok awal', 'penjualan' => 'Penjualan', 'void' => 'Pembatalan penjualan', 'penerimaan' => 'Barang masuk',
        'kirim' => 'Kirim', 'terima' => 'Terima', 'opname' => 'Stok opname', 'retur' => 'Retur', 'rusak' => 'Rusak'];

    public function buat(Saringan $f): array
    {
        $q = MutasiStok::where('mutasi_stok.dibuat_pada', '>=', $f->dari)->where('mutasi_stok.dibuat_pada', '<', $f->sebelum)
            ->when($f->lokasi, fn ($q) => $q->where('mutasi_stok.lokasi_id', $f->lokasi))
            ->when($f->kategori, fn ($q) => $q->whereHas('produk', fn ($p) => $p->where('kategori_id', $f->kategori)));
        $jenis = (clone $q)->groupBy('jenis')->selectRaw('jenis, COUNT(*) AS n')->pluck('n', 'jenis');
        $petugas = Pengguna::pluck('nama', 'id');

        return [
            'ringkasan' => [
                ['label' => 'Jumlah mutasi', 'nilai' => (int) $jenis->sum(), 'tipe' => 'angka'],
                ...collect(self::JENIS)->filter(fn ($_, $k) => isset($jenis[$k]))->map(fn ($judul, $k) => ['label' => $judul, 'nilai' => (int) $jenis[$k], 'tipe' => 'angka'])->values(),
            ],
            'grafik' => [],
            'tabel' => [new Tabel('mutasi', 'Mutasi stok', [
                ['waktu', 'Waktu', 'waktu'], ['nama', 'Barang', 'teks'], ['jenis', 'Jenis', 'teks'], ['jumlah', 'Jumlah', 'jumlah'], ['satuan_dasar', 'Satuan', 'teks'],
                ['saldo', 'Saldo batch', 'jumlah'], ['kedaluwarsa', 'Kedaluwarsa', 'tanggal'], ['lokasi', 'Lokasi', 'teks'], ['dokumen', 'Dokumen', 'teks'], ['petugas', 'Petugas', 'teks'], ['catatan', 'Catatan', 'teks'],
            ], (clone $q)->with(['produk.satuanDasar', 'lokasi', 'batch', 'referensi'])->orderByDesc('mutasi_stok.dibuat_pada')->orderByDesc('mutasi_stok.id'), fn (MutasiStok $m) => [
                'waktu' => $m->dibuat_pada->toIso8601String(), 'nama' => $m->produk->nama, 'jenis' => self::JENIS[$m->jenis], 'jumlah' => (string) $m->jumlah,
                'satuan_dasar' => $m->produk->satuanDasar?->nama, 'saldo' => (string) $m->saldo_setelah, 'kedaluwarsa' => $m->batch->tgl_kedaluwarsa?->toDateString(),
                'lokasi' => $m->lokasi->nama, 'dokumen' => $m->referensi?->getAttribute('nomor') ?? $m->referensi?->getAttribute('nama_file'),
                'petugas' => $petugas[$m->pengguna_id] ?? null, 'catatan' => $m->catatan,
            ])],
            'catatan' => ['Tanda minus berarti barang keluar. Saldo adalah sisa batch itu di lokasi itu setelah mutasi.'],
        ];
    }
}
