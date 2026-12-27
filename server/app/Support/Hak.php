<?php

namespace App\Support;

use App\Models\Pengguna;

/**
 * Matriks hak akses dari prd.md §5 di satu tempat. Didaftarkan sebagai Gate di AppServiceProvider,
 * dipakai di rute lewat middleware `can:<hak>`. Pembatasan lokasi dicek di controller/layanan
 * dengan Pengguna::bolehLokasi().
 */
final class Hak
{
    /** @return array<string, callable(Pengguna): bool> */
    public static function daftar(): array
    {
        $owner = fn (Pengguna $p) => $p->adalahOwner();
        $ownerAdmin = fn (Pengguna $p) => $p->adalahOwner() || $p->adalahAdmin();
        $semua = fn (Pengguna $p) => true;
        $stafCabang = fn (Pengguna $p) => $p->stafCabang();
        // Penjualan: staf cabang, dan staf pusat selama Toko Pusat aktif (prd.md §5).
        $kasir = fn (Pengguna $p) => $p->stafPenjualan();
        $stafPusat = fn (Pengguna $p) => $p->stafPusat();
        $staf = fn (Pengguna $p) => $p->adalahStaf();
        $penjualan = fn (Pengguna $p) => $p->adalahOwner() || $p->adalahAdmin() || $p->stafPenjualan();

        return [
            'lokasi.kelola' => $owner,
            'pengguna.kelola' => $owner,
            'perangkat.kelola' => $ownerAdmin,
            'katalog.lihat' => $semua,
            'katalog.kelola' => $ownerAdmin,
            'harga.kelola' => $ownerAdmin,
            'harga.ajukan' => $kasir,
            'harga.putuskan' => $owner,
            'persetujuan.lihat' => $ownerAdmin,
            'hpp.lihat' => $owner,
            'stok.lihat' => $semua,
            'impor.kelola' => $ownerAdmin,
            'pengaturan.kelola' => $owner,
            'log.lihat' => $owner,
            'transaksi.buat' => $kasir,
            'transaksi.lihat' => $penjualan,
            'transaksi.batalkan' => $kasir,
            // Token PIN Owner/Admin diminta dari perangkat staf (void kasir, batal barang masuk di PDA pusat).
            'otorisasi.minta' => $staf,
            'pelanggan.lihat' => $penjualan,
            'pelanggan.tambah' => $penjualan,
            'pelanggan.atur_tingkat' => $ownerAdmin,
            'rekening.lihat' => $penjualan,
            'rekening.kelola' => $owner,
            'kas.kelola' => $kasir,
            'kas.lihat' => $penjualan,
            'katalog.sinkron' => $kasir,
            // Tahap 3 (Gudang). Aksi stok hanya dari PDA di lokasi staf itu (dicek di layanan, K-104).
            'supplier.lihat' => fn (Pengguna $p) => ! $p->stafCabang(), // juga tambah supplier dari layar barang masuk
            'supplier.kelola' => $ownerAdmin,
            'penerimaan.buat' => $stafPusat,
            'penerimaan.lihat' => fn (Pengguna $p) => ! $p->stafCabang(),
            'penerimaan.batalkan' => fn (Pengguna $p) => ! $p->stafCabang(), // staf pusat wajib token PIN Owner/Admin
            'produk.draft' => $stafPusat,
            'suratjalan.lihat' => $semua,
            'suratjalan.buat' => fn (Pengguna $p) => $p->adalahAdmin() || $p->adalahStaf(), // staf cabang hanya arah kembali
            'suratjalan.kirim' => $staf,
            'suratjalan.terima' => $staf,
            'suratjalan.cek_selisih' => $ownerAdmin,
            'permintaan.lihat' => $semua,
            'permintaan.buat' => $stafCabang,
            // Staf pusat memutuskan dari Kasir dan memproses dari PDA (dicek di PermintaanService).
            'permintaan.putuskan' => fn (Pengguna $p) => $p->adalahAdmin() || $p->stafPusat(),
            'permintaan.proses' => fn (Pengguna $p) => $p->adalahAdmin() || $p->stafPusat(),
            'stok.atur_minimum' => $ownerAdmin,
            // Tahap 4 (Bon, retur, poin). Bon bisa dilunasi di cabang mana pun.
            'bon.lihat' => $penjualan,
            'bon.laporan' => $ownerAdmin,
            'pelunasan.buat' => $kasir,
            'pelunasan.batalkan' => $kasir, // wajib token PIN Owner/Admin
            'retur.ajukan' => $kasir,
            'retur.batalkan' => $kasir, // wajib token PIN Owner/Admin
            'retur.lihat' => $penjualan,
            'pelanggan.atur_batas_bon' => $owner,
            'persetujuan.minta' => $kasir,
            'persetujuan.bon' => $owner, // izin bon lewat batas (prd.md §7.6)
            'persetujuan.retur' => $ownerAdmin, // retur di luar syarat (prd.md §7.8)
            // Tahap 5 (Manajemen). Laba dan harga modal memakai hpp.lihat.
            'beranda.lihat' => $ownerAdmin,
            'laporan.lihat' => $ownerAdmin,
            // Tahap 6 (Stok opname). Menghitung hanya dari PDA di lokasi staf itu (dicek di layanan).
            'opname.kelola' => $staf,
            'opname.lihat' => $semua, // staf hanya lokasinya, tanpa nilai rupiah
            'persetujuan.opname' => $ownerAdmin,
            // Toko Online: semua pesanannya disiapkan di pusat (K-805).
            'pesanan_online.kelola' => fn (Pengguna $p) => $p->adalahOwner() || $p->adalahAdmin() || $p->stafPusat(),
        ];
    }
}
