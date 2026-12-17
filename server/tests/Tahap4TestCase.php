<?php

namespace Tests;

use App\Models\Impor;
use App\Models\Lokasi;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Produk;
use App\Models\SesiKas;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Persiapan bersama test Tahap 4: staf Ngawi di komputer kasir dengan kas terbuka, Decis Rp38.000, pelanggan Pak Budi. */
abstract class Tahap4TestCase extends TestCase
{
    protected Lokasi $ngw;

    protected Perangkat $kasir;

    protected Pengguna $staf;

    protected Pengguna $owner;

    protected Pengguna $admin;

    protected Produk $decis;

    protected Pelanggan $budi;

    protected SesiKas $sesi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ngw = $this->cabang();
        $this->staf = $this->masukSebagai('staf', $this->ngw);
        $this->kasir = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
        $this->owner = $this->pengguna('owner');
        $this->admin = $this->pengguna('admin');
        $this->sesi = $this->bukaKas($this->kasir);
        $this->decis = $this->produk('Decis 25 EC 100 ml', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000]]);
        $this->isiStok($this->decis, $this->ngw, '5', '2027-01-31');
        $this->isiStok($this->decis, $this->ngw, '50', '2027-06-30');
        $this->budi = Pelanggan::create(['nama' => 'Pak Budi', 'tingkat' => 'eceran', 'batas_bon' => 1000000])->fresh();
    }

    protected function bukaKas(Perangkat $p, int $modal = 0): SesiKas
    {
        return SesiKas::create(['lokasi_id' => $p->lokasi_id, 'perangkat_id' => $p->id, 'tanggal' => today(), 'dibuka_oleh' => $this->staf->id, 'dibuka_pada' => now(), 'modal_awal' => $modal, 'status' => 'buka']);
    }

    protected function isiStok(Produk $p, Lokasi $l, string $jumlah, ?string $ed): void
    {
        $dok = Impor::firstOrCreate(['jenis' => 'stok_awal', 'nama_file' => 'x.csv'], ['pengguna_id' => $this->pengguna('owner')->id]);
        DB::transaction(fn () => app(StokService::class)->tambah($p, $l->id, $jumlah, $ed, 'stok_awal', $dok));
    }

    protected function stokNgw(): string
    {
        return app(StokService::class)->tersedia($this->decis, $this->ngw->id);
    }

    protected function kunci(): array
    {
        return ['Idempotency-Key' => (string) Str::uuid()];
    }

    /** Jual Decis. $bayar = daftar pembayaran; $tambahan mis. ['bon' => true]. */
    protected function jual(int $botol, array $bayar, ?int $pelanggan = null, array $tambahan = [])
    {
        return $this->postJson('/api/v1/transaksi', [
            'pelanggan_id' => $pelanggan, 'pembayaran' => $bayar,
            'baris' => [['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => (string) $botol, 'harga_satuan' => 38000]],
        ] + $tambahan, $this->kunci());
    }

    protected function tunai(int $uang): array
    {
        return [['metode' => 'tunai', 'uang_diterima' => $uang]];
    }

    /** Transaksi bon untuk Pak Budi; mengembalikan id transaksi. */
    protected function jualBon(int $botol, int $dp = 0, array $tambahan = []): int
    {
        return $this->jual($botol, $dp ? $this->tunai($dp) : [], $this->budi->id, ['bon' => true] + $tambahan)->assertCreated()->json('data.id');
    }

    protected function token(Pengguna $pemilik, string $aksi, ?string $subjek = null): string
    {
        return $this->postJson('/api/v1/otorisasi', array_filter(['pin' => $pemilik->pinPolos, 'aksi' => $aksi, 'subjek' => $subjek]))->assertCreated()->json('data.token');
    }

    /** Pindah pengguna dalam satu test (token baru, guard dilupakan). */
    protected function ganti(string $peran, ?Lokasi $lokasi = null): Pengguna
    {
        $this->app['auth']->forgetGuards();

        return $this->masukSebagai($peran, $lokasi);
    }

    /** Kembali sebagai staf kasir Ngawi di komputer kasir yang sama. */
    protected function kembaliKeKasir(): void
    {
        $this->app['auth']->forgetGuards();
        $t = $this->staf->createToken('test');
        $t->accessToken->forceFill(['perangkat_id' => $this->kasir->id])->save();
        $this->withToken($t->plainTextToken);
    }
}
