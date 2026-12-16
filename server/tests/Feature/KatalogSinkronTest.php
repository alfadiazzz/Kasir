<?php

namespace Tests\Feature;

use App\Models\HargaCabang;
use App\Models\Impor;
use App\Models\Persetujuan;
use App\Services\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KatalogSinkronTest extends TestCase
{
    private $ngw;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->ngw = $this->cabang();
        $this->masukSebagai('staf', $this->ngw);
    }

    private function stok($produk, string $jumlah, ?string $ed, $lokasi = null): void
    {
        $dok = Impor::firstOrCreate(['jenis' => 'stok_awal', 'nama_file' => 'x.csv'], ['pengguna_id' => $this->pengguna('owner')->id]);
        DB::transaction(fn () => app(StokService::class)->tambah($produk, ($lokasi ?? $this->ngw)->id, $jumlah, $ed, 'stok_awal', $dok));
    }

    private function hargaCabang($satuan, $lokasi, string $tingkat, int $harga, array $lain = []): HargaCabang
    {
        $setuju = Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $lokasi->id, 'diminta_oleh' => $this->pengguna('staf', $lokasi)->id, 'data' => [], 'status' => 'disetujui']);

        return HargaCabang::create($lain + ['satuan_produk_id' => $satuan->id, 'lokasi_id' => $lokasi->id, 'tingkat' => $tingkat, 'harga' => $harga, 'berlaku_mulai' => now()->subDay(), 'persetujuan_id' => $setuju->id]);
    }

    private function sinkron(string $query = '')
    {
        return $this->getJson('/api/v1/katalog/sinkron'.$query)->assertOk();
    }

    private function decis()
    {
        return $this->produk('Decis 25 EC 100 ml', [
            ['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000, 'harga_langganan' => 36500, 'barcode' => '8991234567890'],
            ['nama' => 'dus', 'faktor' => 12, 'harga_eceran' => 432000],
        ]);
    }

    public function test_sinkron_penuh_memuat_produk_satuan_harga_per_tingkat_dan_stok(): void
    {
        $p = $this->decis();
        $this->stok($p, '10', '2027-06-30');
        $this->stok($p, '4', '2027-01-31');

        $r = $this->sinkron();
        $r->assertJsonPath('data.penuh', true)->assertJsonPath('data.waktu_server', now()->toIso8601String())->assertJsonCount(1, 'data.produk');
        $x = $r->json('data.produk.0');
        $this->assertSame([$p->id, 'Decis 25 EC 100 ml', '14.000', '2027-01-31', $p->kode_internal], [$x['id'], $x['nama'], $x['stok'], $x['ed_terdekat'], $x['kode_internal']]);
        $botol = collect($x['satuan'])->firstWhere('nama', 'botol');
        $this->assertSame('8991234567890', $botol['barcode']);
        $this->assertTrue($botol['adalah_dasar']);
        $this->assertEquals(['eceran' => 38000, 'langganan' => 36500, 'grosir' => 38000], array_map(fn ($h) => $h['harga'], $botol['harga'])); // grosir kosong → eceran
        $this->assertSame('pusat', $botol['harga']['langganan']['sumber']);
        $dus = collect($x['satuan'])->firstWhere('nama', 'dus');
        $this->assertSame(12, (int) $dus['faktor']);
        $this->assertSame(432000, $dus['harga']['langganan']['harga']);
        $this->assertStringNotContainsString('hpp', json_encode($r->json()));
    }

    public function test_hanya_produk_aktif_dengan_harga_dan_satuan_aktif(): void
    {
        $this->decis();
        $this->produk('Draft', [['nama' => 'pcs', 'faktor' => 1, 'harga_eceran' => 5000]], ['status' => 'draft']);
        $this->produk('Nonaktif', [['nama' => 'pcs', 'faktor' => 1, 'harga_eceran' => 5000]], ['status' => 'nonaktif']);
        $this->produk('Tanpa Harga', [['nama' => 'pcs', 'faktor' => 1]]);
        $dua = $this->produk('Satuan Mati', [['nama' => 'pcs', 'faktor' => 1, 'harga_eceran' => 5000], ['nama' => 'pak', 'faktor' => 10, 'harga_eceran' => 45000, 'aktif' => false]]);

        $nama = collect($this->sinkron()->json('data.produk'))->pluck('nama')->sort()->values()->all();
        $this->assertSame(['Decis 25 EC 100 ml', 'Satuan Mati'], $nama);
        $mati = collect($this->sinkron()->json('data.produk'))->firstWhere('id', $dua->id);
        $this->assertSame(['pcs'], collect($mati['satuan'])->pluck('nama')->all());
        $this->sinkron()->assertJsonPath('data.jumlah_produk', 2)->assertJsonPath('data.jumlah_satuan', 3);
    }

    public function test_harga_cabang_hanya_untuk_cabang_perangkat_dan_sumbernya_ditandai(): void
    {
        $p = $this->decis();
        $lain = $this->cabang('SNE', 'Cabang Sine');
        $this->hargaCabang($p->satuan[0], $this->ngw, 'eceran', 36000);
        $this->hargaCabang($p->satuan[0], $lain, 'eceran', 30000);
        $botol = collect($this->sinkron()->json('data.produk.0.satuan'))->firstWhere('nama', 'botol');
        $this->assertSame([36000, 'cabang'], [$botol['harga']['eceran']['harga'], $botol['harga']['eceran']['sumber']]);
        $this->assertSame(36000, $botol['harga']['grosir']['harga']); // tingkat kosong mengikuti eceran cabang
    }

    public function test_segarkan_pada_adalah_batas_terdekat_harga_cabang_berubah(): void
    {
        $p = $this->decis();
        $this->sinkron()->assertJsonPath('data.segarkan_pada', null);
        $this->hargaCabang($p->satuan[0], $this->ngw, 'eceran', 36000, ['berlaku_sampai' => '2026-12-20']);
        $this->sinkron()->assertJsonPath('data.segarkan_pada', Carbon::parse('2026-12-21 00:00:00')->toIso8601String());
        $this->hargaCabang($p->satuan[1], $this->ngw, 'eceran', 400000, ['berlaku_mulai' => '2026-12-18 08:00:00']);
        $this->sinkron()->assertJsonPath('data.segarkan_pada', Carbon::parse('2026-12-18 08:00:00')->toIso8601String());
    }

    public function test_stok_hanya_batch_baik_belum_kedaluwarsa(): void
    {
        $p = $this->decis();
        $this->stok($p, '5', '2026-12-01'); // sudah lewat ED
        $this->stok($p, '3', '2027-03-01');
        $x = $this->sinkron()->json('data.produk.0');
        $this->assertSame(['3.000', '2027-03-01'], [$x['stok'], $x['ed_terdekat']]);
    }

    public function test_sinkron_sejak_hanya_yang_berubah(): void
    {
        Carbon::setTestNow('2026-12-17 09:00:00'); // data dibuat sebelum sinkron pertama
        $a = $this->decis();
        $b = $this->produk('Gramoxone', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 90000]]);
        $this->stok($a, '10', '2027-06-30');
        $this->stok($b, '10', '2027-06-30');
        Carbon::setTestNow('2026-12-17 10:00:00');
        $waktu = $this->sinkron()->json('data.waktu_server');

        Carbon::setTestNow('2026-12-17 10:05:00');
        $this->sinkron('?sejak='.urlencode($waktu).'')->assertJsonPath('data.penuh', false)->assertJsonCount(0, 'data.produk')->assertJsonCount(0, 'data.dihapus');

        // harga pusat berubah → hanya produk itu
        Carbon::setTestNow('2026-12-17 10:03:00');
        $b->satuan[0]->update(['harga_eceran' => 95000]);
        Carbon::setTestNow('2026-12-17 10:05:00');
        $r = $this->sinkron('?sejak='.urlencode($waktu));
        $this->assertSame([$b->id], collect($r->json('data.produk'))->pluck('id')->all());
        $this->assertSame(95000, $r->json('data.produk.0.satuan.0.harga.eceran.harga'));

        // stok berubah (mutasi di cabang ini)
        $waktu2 = $r->json('data.waktu_server');
        Carbon::setTestNow('2026-12-17 10:10:00');
        $this->stok($a, '2', '2027-06-30');
        $r2 = $this->sinkron('?sejak='.urlencode($waktu2));
        $this->assertSame([$a->id], collect($r2->json('data.produk'))->pluck('id')->all());
        $this->assertSame('12.000', $r2->json('data.produk.0.stok'));

        // stok di cabang LAIN tidak memicu
        Carbon::setTestNow('2026-12-17 10:12:00');
        $waktu3 = $this->sinkron('?sejak='.urlencode($waktu2))->json('data.waktu_server');
        Carbon::setTestNow('2026-12-17 10:15:00');
        $this->stok($b, '7', '2027-06-30', $this->cabang('SNE', 'Cabang Sine'));
        $this->sinkron('?sejak='.urlencode($waktu3))->assertJsonCount(0, 'data.produk');
    }

    public function test_produk_dinonaktifkan_muncul_di_dihapus(): void
    {
        $a = $this->decis();
        $waktu = $this->sinkron()->json('data.waktu_server');
        Carbon::setTestNow('2026-12-17 10:05:00');
        $a->update(['status' => 'nonaktif']);
        $r = $this->sinkron('?sejak='.urlencode($waktu));
        $this->assertSame([$a->id], $r->json('data.dihapus'));
        $r->assertJsonCount(0, 'data.produk')->assertJsonPath('data.jumlah_produk', 0);
    }

    public function test_perubahan_harga_cabang_memicu_produk_terkait(): void
    {
        $a = $this->decis();
        $waktu = $this->sinkron()->json('data.waktu_server');
        Carbon::setTestNow('2026-12-17 10:05:00');
        $this->hargaCabang($a->satuan[0], $this->ngw, 'eceran', 36000);
        $this->assertSame([$a->id], collect($this->sinkron('?sejak='.urlencode($waktu))->json('data.produk'))->pluck('id')->all());
    }

    public function test_hanya_staf_cabang_di_perangkat_kasir(): void
    {
        $this->masukSebagai('owner');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/katalog/sinkron')->assertStatus(403);
        $this->masukSebagai('staf', $this->pusat());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/katalog/sinkron')->assertStatus(403);
    }

    public function test_halaman_berkursor_menelusuri_semua_produk_tanpa_duplikat(): void
    {
        foreach (['A', 'B', 'C', 'D', 'E'] as $n) {
            $this->produk("Produk $n", [['nama' => 'pcs', 'faktor' => 1, 'harga_eceran' => 1000]]);
        }
        $ids = [];
        $setelah = 0;
        do {
            $r = $this->sinkron("?batas=2&setelah=$setelah");
            $ids = array_merge($ids, collect($r->json('data.produk'))->pluck('id')->all());
            $setelah = $r->json('data.lanjut');
        } while ($setelah !== null);
        $this->assertCount(5, $ids);
        $this->assertSame($ids, array_values(array_unique($ids)));
        $this->assertSame($ids, collect($ids)->sort()->values()->all());
        $this->sinkron('?batas=5')->assertJsonPath('data.lanjut', null);
    }

    public function test_sepuluh_ribu_produk_jumlah_query_tetap_memori_kecil_dan_ukuran_wajar(): void
    {
        $kat = $this->kategori()->id;
        $t = now();
        foreach (array_chunk(range(1, 10000), 1000) as $potong) {
            DB::table('produk')->insert(array_map(fn ($i) => ['kode' => 'X'.$i, 'kode_internal' => '20'.str_pad((string) $i, 11, '0', STR_PAD_LEFT), 'nama' => "Produk contoh nomor $i", 'merek' => 'Merek', 'kategori_id' => $kat, 'status' => 'aktif', 'punya_kedaluwarsa' => 0, 'created_at' => $t, 'updated_at' => $t], $potong));
        }
        $ids = DB::table('produk')->pluck('id');
        foreach ($ids->chunk(1000) as $potong) {
            DB::table('satuan_produk')->insert($potong->map(fn ($id) => ['produk_id' => $id, 'nama' => 'pcs', 'faktor' => 1, 'adalah_dasar' => 1, 'barcode' => '89'.str_pad((string) $id, 11, '0', STR_PAD_LEFT), 'harga_eceran' => 10000, 'harga_langganan' => 9500, 'aktif' => 1, 'created_at' => $t, 'updated_at' => $t])->all());
        }

        unset($ids);
        gc_collect_cycles();
        $dasar = memory_get_usage(true);
        $total = 0;
        $byte = 0;
        $halaman = 0;
        $puncak = 0;
        $maksQuery = 0;
        $setelah = 0;
        $mulai = microtime(true);
        do {
            DB::flushQueryLog();
            DB::enableQueryLog();
            memory_reset_peak_usage();
            $r = $this->sinkron("?batas=2000&setelah=$setelah");
            $puncak = max($puncak, memory_get_peak_usage(true));
            $maksQuery = max($maksQuery, count(DB::getQueryLog()));
            $isi = $r->getContent();
            $total += substr_count($isi, '"kode_internal"');
            $byte += strlen($isi);
            $halaman++;
            $setelah = $r->json('data.lanjut');
        } while ($setelah !== null);
        $detik = microtime(true) - $mulai;

        $this->assertSame(10000, $total);
        $this->assertSame(5, $halaman);
        $this->assertLessThan(25, $maksQuery, "terlalu banyak query per halaman: $maksQuery");
        $this->assertLessThan(10 * 1024 * 1024, $byte, 'sinkron penuh > 10 MB');
        $this->assertLessThan(32 * 1024 * 1024, $puncak - $dasar, 'tambahan memori per halaman terlalu besar (dasar '.round($dasar / 1048576).' MB, puncak '.round($puncak / 1048576).' MB)');
        $this->assertLessThan(10.0, $detik, "sinkron penuh 10.000 produk $detik detik");
    }
}
