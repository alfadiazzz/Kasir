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
        // Owner, admin, dan staf cabang (staf gudang pusat tidak, prd.md §5).
        $stafPusat = fn (Pengguna $p) => $p->stafPusat();
        $staf = fn (Pengguna $p) => $p->adalahStaf();
        $luarGudangPusat = fn (Pengguna $p) => $p->adalahOwner() || $p->adalahAdmin() || $p->stafCabang();

        return [
            'lokasi.kelola' => $owner,
            'pengguna.kelola' => $owner,
            'perangkat.kelola' => $ownerAdmin,
            'katalog.lihat' => $semua,
            'katalog.kelola' => $ownerAdmin,
            'harga.kelola' => $ownerAdmin,
            'harga.ajukan' => fn (Pengguna $p) => $p->stafCabang(),
            'harga.putuskan' => $owner,
            'persetujuan.lihat' => $ownerAdmin,
            'hpp.lihat' => $owner,
            'stok.lihat' => $semua,
            'impor.kelola' => $ownerAdmin,
            'pengaturan.kelola' => $owner,
            'log.lihat' => $owner,
            'transaksi.buat' => $stafCabang,
            'transaksi.lihat' => $luarGudangPusat,
            'transaksi.batalkan' => $stafCabang,
            // Token PIN Owner/Admin diminta dari perangkat staf (void kasir, batal barang masuk di PDA pusat).
            'otorisasi.minta' => $staf,
            'pelanggan.lihat' => $luarGudangPusat,
            'pelanggan.tambah' => $luarGudangPusat,
            'pelanggan.atur_tingkat' => $ownerAdmin,
            'rekening.lihat' => $luarGudangPusat,
            'rekening.kelola' => $owner,
            'kas.kelola' => $stafCabang,
            'kas.lihat' => $luarGudangPusat,
            'katalog.sinkron' => $stafCabang,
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
            'permintaan.proses' => fn (Pengguna $p) => $p->adalahAdmin() || $p->stafPusat(),
            'stok.atur_minimum' => $ownerAdmin,
            // Tahap 4 (Bon, retur, poin). Bon bisa dilunasi di cabang mana pun.
            'bon.lihat' => $luarGudangPusat,
            'bon.laporan' => $ownerAdmin,
            'pelunasan.buat' => $stafCabang,
            'pelunasan.batalkan' => $stafCabang, // wajib token PIN Owner/Admin
            'retur.ajukan' => $stafCabang,
            'retur.batalkan' => $stafCabang, // wajib token PIN Owner/Admin
            'retur.lihat' => $luarGudangPusat,
            'pelanggan.atur_batas_bon' => $owner,
            'persetujuan.minta' => $stafCabang,
            'persetujuan.bon' => $owner, // izin bon lewat batas (prd.md §7.6)
            'persetujuan.retur' => $ownerAdmin, // retur di luar syarat (prd.md §7.8)
            // Tahap 5 (Manajemen). Laba dan harga modal memakai hpp.lihat.
            'beranda.lihat' => $ownerAdmin,
            'laporan.lihat' => $ownerAdmin,
            // Tahap 6 (Stok opname). Menghitung hanya dari PDA di lokasi staf itu (dicek di layanan).
            'opname.kelola' => $staf,
            'opname.lihat' => $semua, // staf hanya lokasinya, tanpa nilai rupiah
            'persetujuan.opname' => $ownerAdmin,
        ];
    }
}
