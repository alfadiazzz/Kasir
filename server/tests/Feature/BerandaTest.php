<?php

namespace Tests\Feature;

use App\Models\Bon;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Services\Bon\PelunasanService;
use App\Services\Retur\ReturService;
use App\Services\TransaksiService;
use Illuminate\Support\Carbon;
use Tests\Tahap4TestCase;

/** Beranda owner dan detail cabang (rencana Tahap 5 B2, C1, C5). "Sekarang" = Selasa 22 Des 2026 14.00. */
class BerandaTest extends Tahap4TestCase
{
    private const SEKARANG = '2026-12-22 14:00:00';

    protected function setUp(): void
    {
        Carbon::setTestNow(self::SEKARANG);
        parent::setUp();
    }

    /** Jual Decis pada waktu tertentu lewat layanan yang sama dengan Kasir. */
    private function jualPada(string $waktu, int $botol, ?Perangkat $kasir = null, array $lain = []): Transaksi
    {
        $kasir ??= $this->kasir;
        Carbon::setTestNow($waktu);
        SesiKas::where('perangkat_id', $kasir->id)->whereDate('tanggal', today())->exists() || $this->bukaKas($kasir);
        $t = app(TransaksiService::class)->simpan($this->stafDi($kasir), $kasir, $lain + [
            'pelanggan_id' => null, 'pembayaran' => $this->tunai($botol * 38000),
            'baris' => [['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => (string) $botol, 'harga_satuan' => 38000]],
        ]);
        Carbon::setTestNow(self::SEKARANG);

        return $t;
    }

    private function returPada(string $waktu, Transaksi $t, string $jumlah, string $kondisi = 'baik'): void
    {
        Carbon::setTestNow($waktu);
        SesiKas::where('perangkat_id', $this->kasir->id)->whereDate('tanggal', today())->exists() || $this->bukaKas($this->kasir);
        $r = app(ReturService::class)->ajukan($this->staf, $this->kasir, ['transaksi_id' => $t->id, 'tersegel' => true,
            'baris' => [['transaksi_baris_id' => $t->baris()->first()->id, 'jumlah' => $jumlah, 'kondisi' => $kondisi]]]);
        $this->assertSame('selesai', $r->status);
        Carbon::setTestNow(self::SEKARANG);
    }

    private function stafDi(Perangkat $kasir): Pengguna
    {
        return $kasir->is($this->kasir) ? $this->staf : Pengguna::where('peran', 'staf')->where('lokasi_id', $kasir->lokasi_id)->firstOrFail();
    }

    private function kasirMadiun(): Perangkat
    {
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->pengguna('staf', $mdn);
        $this->isiStok($this->decis, $mdn, '100', '2027-06-30');

        return $this->perangkat('kasir', $mdn);
    }

    public function test_omzet_menghitung_bon_dikurangi_retur_tanpa_void_dan_tanpa_pelunasan(): void
    {
        $tunai = $this->jualPada('2026-12-22 09:00:00', 5);                       // 190.000
        $this->jualPada('2026-12-22 10:00:00', 3, null, ['pelanggan_id' => $this->budi->id, 'bon' => true, 'pembayaran' => $this->tunai(14000)]); // 114.000, bon 100.000
        $batal = $this->jualPada('2026-12-22 11:00:00', 2);
        $batal->update(['status' => 'batal']);
        $this->returPada('2026-12-22 12:00:00', $tunai, '1');                      // −38.000
        Carbon::setTestNow('2026-12-22 13:00:00');
        app(PelunasanService::class)->buat($this->staf, $this->kasir, ['pelanggan_id' => $this->budi->id, 'jumlah' => 40000, 'metode' => 'tunai', 'uang_diterima' => 40000]);
        Carbon::setTestNow(self::SEKARANG);

        $this->ganti('owner');
        $this->getJson('/api/v1/beranda')->assertOk()
            ->assertJsonPath('data.tanggal', '2026-12-22')->assertJsonPath('data.sampai_jam', '14.00')
            ->assertJsonPath('data.omzet', 190000 + 114000 - 38000)->assertJsonPath('data.penjualan', 304000)->assertJsonPath('data.retur', 38000)
            ->assertJsonPath('data.transaksi', 2)->assertJsonPath('data.bon_baru', 100000)->assertJsonPath('data.pelunasan', 40000)
            ->assertJsonPath('data.kemarin.omzet', 0)->assertJsonPath('data.kemarin.persen', null)
            ->assertJsonPath('data.piutang', 60000);
        $this->assertSame(60000, (int) Bon::sole()->sisa);
    }

    public function test_hari_berjalan_dibandingkan_sampai_jam_yang_sama(): void
    {
        $this->jualPada('2026-12-22 09:00:00', 3);  // 114.000
        $this->jualPada('2026-12-21 13:59:59', 2);  // kemarin sebelum jam 14
        $this->jualPada('2026-12-21 16:00:00', 9);  // kemarin sesudah jam 14: tidak ikut
        $this->jualPada('2026-12-15 08:00:00', 4);  // Selasa lalu
        $this->jualPada('2026-12-15 14:00:00', 1);  // tepat batas: tidak ikut
        $this->ganti('admin');
        $this->getJson('/api/v1/beranda')->assertOk()
            ->assertJsonPath('data.kemarin.omzet', 76000)->assertJsonPath('data.kemarin.persen', 50)
            ->assertJsonPath('data.minggu_lalu.omzet', 152000)->assertJsonPath('data.minggu_lalu.persen', -25)
            ->assertJsonPath('data.cabang.0.persen_kemarin', 50);
        // Tanggal lampau: satu hari penuh melawan satu hari penuh.
        $this->jualPada('2026-12-20 20:00:00', 10);
        $this->getJson('/api/v1/beranda?tanggal=2026-12-21')->assertOk()
            ->assertJsonPath('data.sampai_jam', null)->assertJsonPath('data.omzet', 11 * 38000)
            ->assertJsonPath('data.kemarin.omzet', 380000)->assertJsonPath('data.kemarin.persen', 10);
    }

    public function test_retur_atas_penjualan_hari_lain_mengurangi_hari_diproses_dan_bisa_negatif(): void
    {
        $t = $this->jualPada('2026-12-21 10:00:00', 5);
        $this->returPada('2026-12-22 10:00:00', $t, '2', 'rusak');
        $this->ganti('owner');
        $this->getJson('/api/v1/beranda')->assertJsonPath('data.omzet', -76000)->assertJsonPath('data.transaksi', 0)->assertJsonPath('data.cabang.0.omzet', -76000);
        $this->getJson('/api/v1/beranda?tanggal=2026-12-21')->assertJsonPath('data.omzet', 190000);
        // Pembanding negatif tidak menghasilkan persen.
        Carbon::setTestNow('2026-12-23 14:00:00');
        $this->getJson('/api/v1/beranda')->assertJsonPath('data.kemarin.omzet', -76000)->assertJsonPath('data.kemarin.persen', null);
    }

    public function test_jumlah_cabang_sama_dengan_total_urut_terbesar_dengan_status_kas(): void
    {
        $mdn = $this->kasirMadiun();
        $crb = $this->cabang('CRB', 'Cabang Caruban');
        $this->jualPada('2026-12-22 09:00:00', 2);
        $this->jualPada('2026-12-22 09:30:00', 6, $mdn);
        $tutup = fn (Perangkat $p, int $selisih) => SesiKas::where('perangkat_id', $p->id)->whereDate('tanggal', '2026-12-22')->sole()->update(['status' => 'tutup', 'selisih' => $selisih]);
        $tutup($mdn, 5000);

        $this->ganti('owner');
        $d = $this->getJson('/api/v1/beranda')->assertOk()->json('data');
        $this->assertSame(['MDN', 'NGW', 'CRB'], array_map(fn ($c) => $c['lokasi']['kode'], $d['cabang']));
        $this->assertSame($d['omzet'], array_sum(array_column($d['cabang'], 'omzet')));
        $this->assertSame(['tutup', 'belum_tutup', 'belum_buka'], array_map(fn ($c) => $c['kas']['status'], $d['cabang']));
        $this->assertFalse($d['cabang'][0]['kas']['selisih_besar']);

        // Dua komputer: sudah tutup hanya kalau semuanya tutup; selisih yang ditampilkan yang terbesar.
        $kedua = $this->perangkat('kasir', $mdn->lokasi);
        $this->bukaKas($kedua);
        $this->assertSame('belum_tutup', $this->getJson('/api/v1/beranda')->json('data.cabang.0.kas.status'));
        $tutup($kedua, -45000);
        $this->getJson('/api/v1/beranda')->assertJsonPath('data.cabang.0.kas', ['status' => 'tutup', 'selisih' => -45000, 'selisih_besar' => true]);

        // Cabang nonaktif yang masih punya penjualan hari itu tetap tampil supaya jumlahnya cocok.
        $mdn->lokasi->update(['aktif' => false]);
        $crb->update(['aktif' => false]);
        $d = $this->getJson('/api/v1/beranda')->json('data');
        $this->assertSame(['MDN', 'NGW'], array_map(fn ($c) => $c['lokasi']['kode'], $d['cabang']));
    }

    public function test_tiga_angka_bawah(): void
    {
        Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $this->ngw->id, 'diminta_oleh' => $this->staf->id, 'data' => []]);
        Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $this->ngw->id, 'diminta_oleh' => $this->staf->id, 'data' => [], 'status' => 'ditolak']);
        $this->isiStok($this->decis, $this->cabang('MDN', 'Cabang Madiun'), '3', '2027-02-15'); // produk sama di cabang lain dihitung sekali
        $this->ganti('admin');
        $this->getJson('/api/v1/beranda')->assertJsonPath('data.menunggu', 1)->assertJsonPath('data.piutang', 0)->assertJsonPath('data.hampir_ed', 1);
    }

    public function test_detail_cabang_per_jam_metode_terlaris_dan_kas(): void
    {
        $t = $this->jualPada('2026-12-22 08:10:00', 5);
        $this->jualPada('2026-12-22 10:20:00', 3, null, ['pelanggan_id' => $this->budi->id, 'bon' => true, 'pembayaran' => $this->tunai(14000)]);
        $this->returPada('2026-12-22 11:00:00', $t, '1');
        $mdn = $this->kasirMadiun();
        $this->jualPada('2026-12-22 09:00:00', 9, $mdn); // cabang lain tidak ikut
        $this->ganti('owner');
        $d = $this->getJson("/api/v1/beranda/cabang/{$this->ngw->id}?tanggal=2026-12-22")->assertOk()->json('data');
        $this->assertSame('NGW', $d['lokasi']['kode']);
        $this->assertSame(266000, $d['omzet']);
        $this->assertSame([8, 9, 10, 11], array_column($d['per_jam'], 'jam'));
        $this->assertSame([190000, 0, 114000, -38000], array_column($d['per_jam'], 'omzet'));
        $this->assertSame(['tunai' => 204000, 'transfer' => 0, 'bon' => 100000], $d['metode']);
        $this->assertSame($d['penjualan'], array_sum($d['metode']));
        $this->assertSame([['produk_id' => $this->decis->id, 'nama' => 'Decis 25 EC 100 ml', 'satuan_dasar' => 'botol', 'jumlah' => '7.000', 'omzet' => 266000]], $d['terlaris']);
        $this->assertCount(1, $d['kas']);
        $this->assertSame(204000 - 38000, $d['kas'][0]['uang_seharusnya']);
        $this->assertStringNotContainsString('hpp', json_encode($d));
    }

    public function test_jumlah_terlaris_mengikuti_pengaturan(): void
    {
        $lain = $this->produk('Regent', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 10000]]);
        $this->isiStok($lain, $this->ngw, '5', '2027-06-30');
        $this->jualPada('2026-12-22 08:00:00', 1, null, ['pembayaran' => $this->tunai(20000), 'baris' => [['satuan_produk_id' => $lain->satuan[0]->id, 'jumlah' => '2', 'harga_satuan' => 10000]]]);
        $this->jualPada('2026-12-22 08:30:00', 1);
        $this->ganti('owner');
        $url = "/api/v1/beranda/cabang/{$this->ngw->id}";
        $this->assertSame(['Decis 25 EC 100 ml', 'Regent'], array_column($this->getJson($url)->json('data.terlaris'), 'nama'));
        $this->patchJson('/api/v1/pengaturan', ['nilai' => ['beranda_terlaris_jumlah' => 1]])->assertOk();
        $this->assertCount(1, $this->getJson($url)->json('data.terlaris'));
    }

    public function test_tanggal_depan_dan_gudang_pusat_ditolak(): void
    {
        $this->ganti('owner');
        $this->getJson('/api/v1/beranda?tanggal=2026-12-23')->assertStatus(422);
        $this->getJson('/api/v1/beranda/cabang/'.$this->pusat()->id)->assertNotFound();
    }
}
