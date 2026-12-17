<?php

namespace Tests;

use App\Enums\JenisPerangkat;
use App\Enums\Peran;
use App\Models\Kategori;
use App\Models\Lokasi;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Support\Konteks;
use App\Support\Pin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private static int $urutPin = 200000;

    private static int $urutKode = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // Konteks bersih untuk setiap test.
        $this->app->instance(Konteks::class, new Konteks);
    }

    protected function pusat(): Lokasi
    {
        return Lokasi::pusat() ?? Lokasi::create(['kode' => 'PST', 'nama' => 'Gudang Pusat', 'jenis' => 'pusat']);
    }

    protected function cabang(string $kode = 'NGW', string $nama = 'Cabang Ngawi'): Lokasi
    {
        return Lokasi::firstOrCreate(['kode' => $kode], ['nama' => $nama, 'jenis' => 'cabang']);
    }

    protected function pinUnik(): string
    {
        do {
            $pin = (string) (++self::$urutPin);
        } while (Pin::terlaluMudah($pin));

        return $pin;
    }

    protected function pengguna(Peran|string $peran, ?Lokasi $lokasi = null, ?string $pin = null): Pengguna
    {
        $peran = $peran instanceof Peran ? $peran : Peran::from($peran);
        $pin ??= $this->pinUnik();
        $p = Pengguna::create([
            'nama' => ucfirst($peran->value).' '.(++self::$urutKode),
            'peran' => $peran,
            'lokasi_id' => $lokasi?->id,
            'pin_kunci' => Pin::kunci($pin),
        ]);
        $p->pinPolos = $pin;

        return $p;
    }

    protected function perangkat(JenisPerangkat|string $jenis, ?Lokasi $lokasi = null): Perangkat
    {
        $jenis = $jenis instanceof JenisPerangkat ? $jenis : JenisPerangkat::from($jenis);

        return Perangkat::create([
            'nama' => ucfirst($jenis->value).' '.(++self::$urutKode),
            'jenis' => $jenis,
            'lokasi_id' => $jenis === JenisPerangkat::Manajemen ? null : $lokasi?->id,
            'terdaftar_pada' => now(),
        ]);
    }

    /**
     * Masuk sebagai peran tertentu lewat perangkat yang sesuai, mengembalikan pengguna.
     * Request berikutnya otomatis membawa token pengguna.
     */
    protected function masukSebagai(Peran|string $peran, ?Lokasi $lokasi = null, ?JenisPerangkat $jenis = null): Pengguna
    {
        $peran = $peran instanceof Peran ? $peran : Peran::from($peran);
        $pengguna = $this->pengguna($peran, $peran === Peran::Staf ? ($lokasi ?? $this->cabang()) : null);
        $jenis ??= match (true) {
            $peran !== Peran::Staf => JenisPerangkat::Manajemen,
            $pengguna->lokasi->adalahPusat() => JenisPerangkat::Gudang,
            default => JenisPerangkat::Kasir,
        };
        $perangkat = $this->perangkat($jenis, $pengguna->lokasi);
        $token = $pengguna->createToken('test');
        $token->accessToken->forceFill(['perangkat_id' => $perangkat->id])->save();
        $this->withToken($token->plainTextToken);

        return $pengguna;
    }

    /** Konteks layanan tanpa HTTP (untuk test unit layanan). */
    protected function bertindakSebagai(Pengguna $p, ?Perangkat $perangkat = null): void
    {
        $k = Konteks::saat();
        $k->pengguna = $p;
        $k->perangkat = $perangkat;
    }

    protected function kategori(string $nama = 'Insektisida'): Kategori
    {
        return Kategori::firstOrCreate(['nama' => $nama]);
    }

    /**
     * Produk dengan satuan dasar dan satuan tambahan.
     * $satuan: [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000, 'barcode' => ...], ...]
     * Satuan pertama dianggap satuan dasar.
     */
    protected function produk(string $nama = 'Decis 25 EC 100 ml', array $satuan = [], array $atribut = []): Produk
    {
        $produk = Produk::create(array_merge([
            'nama' => $nama,
            'kategori_id' => $this->kategori()->id,
            'status' => 'aktif',
            'punya_kedaluwarsa' => true,
        ], $atribut));
        $satuan = $satuan ?: [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000]];
        foreach ($satuan as $i => $s) {
            SatuanProduk::create(array_merge(['produk_id' => $produk->id, 'adalah_dasar' => $i === 0], $s));
        }

        return $produk->load('satuan');
    }
}
