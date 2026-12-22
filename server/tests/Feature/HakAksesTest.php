<?php

namespace Tests\Feature;

use App\Models\Pelanggan;
use App\Models\Persetujuan;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Matriks hak akses prd.md §5, dicek di server untuk setiap endpoint Tahap 1.
 * Kode: o = owner, a = admin pusat, c = staf cabang, g = staf gudang pusat.
 * Nilai yang diharapkan: true = boleh (bukan 403), false = 403.
 */
class HakAksesTest extends TestCase
{
    public static function matriks(): array
    {
        return [
            // [metode, url, data, o, a, c, g]
            'lihat lokasi' => ['GET', '/api/v1/lokasi', [], true, true, true, true],
            'tambah cabang' => ['POST', '/api/v1/lokasi', ['kode' => 'SNE', 'nama' => 'Cabang Sine', 'jenis' => 'cabang'], true, false, false, false],
            'lihat akun' => ['GET', '/api/v1/pengguna', [], true, false, false, false],
            'tambah akun' => ['POST', '/api/v1/pengguna', ['nama' => 'Rina', 'peran' => 'admin'], true, false, false, false],
            'lihat perangkat' => ['GET', '/api/v1/perangkat', [], true, true, false, false],
            'buat perangkat' => ['POST', '/api/v1/perangkat', ['nama' => 'M', 'jenis' => 'manajemen'], true, true, false, false],
            'lihat produk' => ['GET', '/api/v1/produk', [], true, true, true, true],
            'tambah kategori' => ['POST', '/api/v1/kategori', ['nama' => 'Alat'], true, true, false, false],
            'tambah produk' => ['POST', '/api/v1/produk', ['nama' => 'X', 'kategori_id' => 1, 'satuan' => [['nama' => 'unit', 'faktor' => 1, 'adalah_dasar' => true]]], true, true, false, false],
            'atur harga pusat' => ['PUT', '/api/v1/satuan/{satuan}/harga', ['harga_eceran' => 40000, 'harga_langganan' => null, 'harga_grosir' => null], true, true, false, false],
            'ajukan harga cabang' => ['POST', '/api/v1/pengajuan-harga', ['satuan_produk_id' => '{satuan}', 'tingkat' => 'eceran', 'harga_baru' => 36000, 'alasan' => 'x'], false, false, true, false],
            'lihat persetujuan' => ['GET', '/api/v1/persetujuan', [], true, true, false, false],
            'daftar notifikasi HP' => ['PUT', '/api/v1/perangkat/token-push', ['token' => 'x', 'platform' => 'android'], true, true, false, false],
            'setujui harga cabang' => ['POST', '/api/v1/persetujuan/{persetujuan}/setujui', [], true, false, false, false],
            'lihat stok' => ['GET', '/api/v1/stok', [], true, true, true, true],
            'templat impor' => ['GET', '/api/v1/impor/templat/katalog', [], true, true, false, false],
            'lihat pelanggan' => ['GET', '/api/v1/pelanggan', [], true, true, true, false],
            'tambah pelanggan' => ['POST', '/api/v1/pelanggan', ['nama' => 'Pak Budi'], true, true, true, false],
            'lihat rekening' => ['GET', '/api/v1/rekening', [], true, true, true, false],
            'tambah rekening' => ['POST', '/api/v1/rekening', ['bank' => 'BCA', 'nomor' => '1', 'atas_nama' => 'T'], true, false, false, false],
            'lihat daftar kas' => ['GET', '/api/v1/kas', [], true, true, true, false],
            'kas aktif' => ['GET', '/api/v1/kas/aktif', [], false, false, true, false],
            'buka kas' => ['POST', '/api/v1/kas/buka', ['modal_awal' => 0], false, false, true, false],
            'lihat transaksi' => ['GET', '/api/v1/transaksi', [], true, true, true, false],
            'buat transaksi' => ['POST', '/api/v1/transaksi', [], false, false, true, false],
            'otorisasi PIN' => ['POST', '/api/v1/otorisasi', ['pin' => '999999', 'aksi' => 'batalkan_transaksi'], false, false, true, true],
            'sinkron katalog' => ['GET', '/api/v1/katalog/sinkron', [], false, false, true, false],
            'lihat supplier' => ['GET', '/api/v1/supplier', [], true, true, false, true],
            'tambah supplier' => ['POST', '/api/v1/supplier', ['nama' => 'CV Uji'], true, true, false, true],
            'barang masuk' => ['POST', '/api/v1/penerimaan', [], false, false, false, true],
            'lihat barang masuk' => ['GET', '/api/v1/penerimaan', [], true, true, false, true],
            'produk draft' => ['POST', '/api/v1/produk/draft', [], false, false, false, true],
            'lihat surat jalan' => ['GET', '/api/v1/surat-jalan', [], true, true, true, true],
            'buat surat jalan' => ['POST', '/api/v1/surat-jalan', [], false, true, true, true],
            'lihat permintaan barang' => ['GET', '/api/v1/permintaan-barang', [], true, true, true, true],
            'minta barang' => ['POST', '/api/v1/permintaan-barang', [], false, false, true, false],
            'hampir kedaluwarsa' => ['GET', '/api/v1/stok/hampir-ed', [], true, true, true, true],
            'atur stok minimum' => ['PUT', '/api/v1/stok-minimum', [], true, true, false, false],
            'bon pelanggan' => ['GET', '/api/v1/pelanggan/{pelanggan}/bon', [], true, true, true, false],
            'riwayat poin' => ['GET', '/api/v1/pelanggan/{pelanggan}/poin', [], true, true, true, false],
            'laporan bon terlama' => ['GET', '/api/v1/bon', [], true, true, false, false],
            'ringkasan piutang' => ['GET', '/api/v1/bon/ringkasan', [], true, true, false, false],
            'terima pelunasan' => ['POST', '/api/v1/pelunasan', [], false, false, true, false],
            'lihat pelunasan' => ['GET', '/api/v1/pelunasan', [], true, true, true, false],
            'cari transaksi untuk retur' => ['GET', '/api/v1/retur/cari?nomor=X', [], false, false, true, false],
            'ajukan retur' => ['POST', '/api/v1/retur', [], false, false, true, false],
            'lihat retur' => ['GET', '/api/v1/retur', [], true, true, true, false],
            'minta izin bon' => ['POST', '/api/v1/persetujuan/bon', [], false, false, true, false],
            'beranda' => ['GET', '/api/v1/beranda', [], true, true, false, false],
            'detail cabang' => ['GET', '/api/v1/beranda/cabang/{cabang}', [], true, true, false, false],
            'daftar laporan' => ['GET', '/api/v1/laporan', [], true, true, false, false],
            'laporan penjualan' => ['GET', '/api/v1/laporan/penjualan', [], true, true, false, false],
            'laporan laba' => ['GET', '/api/v1/laporan/laba', [], true, false, false, false],
            'ekspor laporan' => ['GET', '/api/v1/laporan/penjualan/ekspor', [], true, true, false, false],
            'ekspor laba' => ['GET', '/api/v1/laporan/laba/ekspor', [], true, false, false, false],
            'opname lokasi ini' => ['GET', '/api/v1/opname/aktif', [], false, false, true, true],
            'mulai opname' => ['POST', '/api/v1/opname', [], false, false, true, true],
            'laporan opname' => ['GET', '/api/v1/laporan/opname', [], true, true, false, false],
            'lihat pengaturan' => ['GET', '/api/v1/pengaturan', [], true, true, true, true],
            'ubah pengaturan' => ['PATCH', '/api/v1/pengaturan', ['nilai' => ['retur_maks_hari' => 7]], true, false, false, false],
            'log aktivitas' => ['GET', '/api/v1/log-aktivitas', [], true, false, false, false],
        ];
    }

    public static function kasus(): array
    {
        $hasil = [];
        foreach (self::matriks() as $nama => [$metode, $url, $data, $o, $a, $c, $g]) {
            foreach (['owner' => $o, 'admin' => $a, 'cabang' => $c, 'gudang' => $g] as $siapa => $boleh) {
                $hasil["$nama · $siapa"] = [$metode, $url, $data, $siapa, $boleh];
            }
        }

        return $hasil;
    }

    #[DataProvider('kasus')]
    public function test_matriks_hak_akses(string $metode, string $url, array $data, string $siapa, bool $boleh): void
    {
        $ngw = $this->cabang();
        $kategori = $this->kategori();
        $satuan = $this->produk()->satuan[0];
        $persetujuan = Persetujuan::create([
            'jenis' => 'harga_cabang', 'lokasi_id' => $ngw->id, 'diminta_oleh' => $this->pengguna('staf', $ngw)->id,
            'data' => ['satuan_produk_id' => $satuan->id, 'tingkat' => 'eceran', 'harga_baru' => 36000, 'berlaku_sampai' => null],
        ]);
        match ($siapa) {
            'owner' => $this->masukSebagai('owner'),
            'admin' => $this->masukSebagai('admin'),
            'cabang' => $this->masukSebagai('staf', $ngw),
            'gudang' => $this->masukSebagai('staf', $this->pusat()),
        };
        $isi = json_decode(str_replace(['"{satuan}"', '"kategori_id":1'], [(string) $satuan->id, '"kategori_id":'.$kategori->id], json_encode($data)), true);
        $pelanggan = Pelanggan::create(['nama' => 'Pak Uji']);
        $u = str_replace(['{satuan}', '{persetujuan}', '{pelanggan}', '{cabang}'], [$satuan->id, $persetujuan->id, $pelanggan->id, $ngw->id], $url);
        $r = $this->json($metode, $u, $isi, ['Idempotency-Key' => (string) Str::uuid()]);

        if ($boleh) {
            $this->assertNotContains($r->getStatusCode(), [401, 403], "$siapa seharusnya BOLEH $metode $url, dapat {$r->getStatusCode()}: ".$r->getContent());
            $this->assertLessThan(500, $r->getStatusCode(), $r->getContent());
        } else {
            $this->assertSame(403, $r->getStatusCode(), "$siapa seharusnya DITOLAK $metode $url: ".$r->getContent());
            $this->assertSame('Anda tidak punya akses untuk tindakan ini.', $r->json('pesan'));
        }
    }

    public function test_hpp_hanya_terlihat_oleh_owner(): void
    {
        $p = $this->produk();
        $p->update(['hpp_rata' => '31000']);
        foreach (['owner' => true, 'admin' => false, 'staf' => false] as $peran => $lihat) {
            $this->app['auth']->forgetGuards();
            $this->masukSebagai($peran);
            $data = $this->getJson("/api/v1/produk/{$p->id}")->assertOk()->json('data');
            $this->assertSame($lihat, array_key_exists('hpp_rata', $data), $peran);
        }
    }

    public function test_staf_hanya_melihat_pengajuan_harga_lokasinya(): void
    {
        $ngw = $this->cabang();
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $satuan = $this->produk()->satuan[0];
        foreach ([$ngw, $mdn] as $l) {
            Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $l->id, 'diminta_oleh' => $this->pengguna('staf', $l)->id, 'data' => ['satuan_produk_id' => $satuan->id]]);
        }
        $this->masukSebagai('staf', $ngw);
        $data = $this->getJson('/api/v1/pengajuan-harga')->assertOk()->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('NGW', $data[0]['lokasi']['kode']);
    }

    public function test_staf_tidak_bisa_membatalkan_pengajuan_orang_lain(): void
    {
        $ngw = $this->cabang();
        $satuan = $this->produk()->satuan[0];
        $p = Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $ngw->id, 'diminta_oleh' => $this->pengguna('staf', $ngw)->id, 'data' => ['satuan_produk_id' => $satuan->id]]);
        $this->masukSebagai('staf', $ngw);
        $this->postJson("/api/v1/pengajuan-harga/{$p->id}/batalkan")->assertForbidden();
    }

    public function test_akun_yang_dinonaktifkan_langsung_kehilangan_sesi(): void
    {
        $staf = $this->masukSebagai('staf');
        $staf->update(['aktif' => false]);
        $this->getJson('/api/v1/produk')->assertUnauthorized();
    }
}
