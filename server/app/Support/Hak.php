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
            'pelanggan.lihat' => $luarGudangPusat,
            'pelanggan.tambah' => $luarGudangPusat,
            'pelanggan.atur_tingkat' => $ownerAdmin,
            'rekening.lihat' => $luarGudangPusat,
            'rekening.kelola' => $owner,
            'kas.kelola' => $stafCabang,
            'kas.lihat' => $luarGudangPusat,
            'katalog.sinkron' => $stafCabang,
        ];
    }
}
