<?php

namespace App\Providers;

use App\Models;
use App\Models\Pengguna;
use App\Models\TokenAkses;
use App\Services\Online\KatalogOnlineService;
use App\Services\PengaturanService;
use App\Support\Hak;
use App\Support\Konteks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Konteks::class);
        $this->app->scoped(PengaturanService::class);
        $this->app->scoped(KatalogOnlineService::class);
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(TokenAkses::class);
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Nama pendek untuk kolom *_type (referensi mutasi, subjek log).
        Relation::enforceMorphMap([
            'lokasi' => Models\Lokasi::class,
            'pengguna' => Pengguna::class,
            'perangkat' => Models\Perangkat::class,
            'kategori' => Models\Kategori::class,
            'produk' => Models\Produk::class,
            'satuan_produk' => Models\SatuanProduk::class,
            'harga_cabang' => Models\HargaCabang::class,
            'persetujuan' => Models\Persetujuan::class,
            'pengaturan' => Models\Pengaturan::class,
            'impor' => Models\Impor::class,
            'pelanggan' => Models\Pelanggan::class,
            'rekening' => Models\Rekening::class,
            'sesi_kas' => Models\SesiKas::class,
            'transaksi' => Models\Transaksi::class,
            'supplier' => Models\Supplier::class,
            'penerimaan' => Models\Penerimaan::class,
            'surat_jalan' => Models\SuratJalan::class,
            'permintaan_barang' => Models\PermintaanBarang::class,
            'stok_minimum' => Models\StokMinimum::class,
            'bon' => Models\Bon::class,
            'pelunasan' => Models\Pelunasan::class,
            'retur' => Models\Retur::class,
            'opname' => Models\Opname::class,
            'pesanan_online' => Models\PesananOnline::class,
        ]);

        foreach (Hak::daftar() as $hak => $cek) {
            Gate::define($hak, fn ($user) => $user instanceof Pengguna && $user->aktif && $cek($user));
        }
    }
}
