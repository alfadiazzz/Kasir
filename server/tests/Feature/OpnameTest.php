<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\Impor;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\Opname;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\Produk;
use App\Models\StokMinimum;
use App\Services\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MengamatiPenomoran;
use Tests\TestCase;

/** Stok opname (prd.md §7.10d, rencana Tahap 6 B1–B3). */
class OpnameTest extends TestCase
{
    use MengamatiPenomoran;

    private Lokasi $ngw;

    private Produk $decis;

    private Produk $cangkul;

    private Pengguna $staf;

    private Perangkat $pda;

    private Pengguna $owner;

    private Pengguna $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 09:00:00');
        $this->ngw = $this->cabang();
        $this->pda = $this->perangkat('gudang', $this->ngw);
        $this->staf = $this->pengguna('staf', $this->ngw);
        $this->owner = $this->pengguna('owner');
        $this->admin = $this->pengguna('admin');
        $this->decis = $this->produk('Decis', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000], ['nama' => 'dus', 'faktor' => 12]], ['hpp_rata' => '30000']);
        $this->cangkul = $this->produk('Cangkul', [['nama' => 'buah', 'faktor' => 1, 'harga_eceran' => 90000]], ['punya_kedaluwarsa' => false, 'kategori_id' => $this->kategori('Alat')->id, 'hpp_rata' => '71234']);
        $this->isi($this->decis, '10', '2027-03-31');
        $this->isi($this->cangkul, '4', null);
        $this->diPda();
    }

    protected function tearDown(): void
    {
        // Berlaku di setiap skenario: stok = jumlah mutasinya, dan tidak pernah negatif.
        foreach (BatchStok::all() as $b) {
            $this->assertEquals((float) $b->jumlah, (float) MutasiStok::where('batch_id', $b->id)->sum('jumlah'), "batch {$b->id}");
            $this->assertGreaterThanOrEqual(0, (float) $b->jumlah);
        }
        parent::tearDown();
    }

    private function isi(Produk $p, string $jumlah, ?string $ed, string $kondisi = 'baik', ?Lokasi $l = null): void
    {
        $dok = Impor::firstOrCreate(['jenis' => 'stok_awal', 'nama_file' => 'x.csv'], ['pengguna_id' => $this->owner->id]);
        DB::transaction(fn () => app(StokService::class)->tambah($p, ($l ?? $this->ngw)->id, $jumlah, $ed, 'stok_awal', $dok, $kondisi));
    }

    /** Penjualan di kasir, cukup di tingkat stok. */
    private function terjual(Produk $p, string $jumlah): void
    {
        DB::transaction(fn () => app(StokService::class)->kurangiFefo($p, $this->ngw->id, $jumlah, 'penjualan', Impor::first()));
    }

    private function masukDi(Pengguna $p, Perangkat $d): void
    {
        $this->app['auth']->forgetGuards();
        $t = $p->createToken('test');
        $t->accessToken->forceFill(['perangkat_id' => $d->id])->save();
        $this->withToken($t->plainTextToken);
    }

    private function diPda(): void
    {
        $this->masukDi($this->staf, $this->pda);
    }

    private function di(Pengguna $p): void
    {
        $this->masukDi($p, $this->perangkat('manajemen'));
    }

    private function kirim(string $url, array $isi = []): TestResponse
    {
        return $this->postJson("/api/v1/$url", $isi, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function mulai(array $isi = ['cakupan' => 'semua']): int
    {
        return $this->kirim('opname', $isi)->assertCreated()->json('data.id');
    }

    private function penanda(int $id, Produk $p): int
    {
        return $this->getJson("/api/v1/opname/$id/barang/{$p->id}")->assertOk()->json('data.penanda');
    }

    /** @param list<array{0: ?string, 1: string, 2?: string}> $tanggal [ED, baik, rusak] */
    private function hitung(int $id, Produk $p, array $tanggal, string $mode = 'baru', ?int $penanda = null): TestResponse
    {
        return $this->kirim("opname/$id/hitung", [
            'produk_id' => $p->id, 'penanda' => $penanda ?? $this->penanda($id, $p), 'mode' => $mode,
            'tanggal' => array_map(fn ($t) => ['tgl_kedaluwarsa' => $t[0], 'baik' => $t[1]] + (isset($t[2]) ? ['rusak' => $t[2]] : []), $tanggal),
        ]);
    }

    /** Beri alasan yang sama untuk semua selisih lalu kirim ke pusat. */
    private function kirimSelisih(int $id, string $alasan = 'hilang'): int
    {
        $baris = collect($this->getJson("/api/v1/opname/$id/selisih")->assertOk()->json('data.barang'))->flatMap(fn ($b) => $b['selisih'])
            ->map(fn ($s) => ['id' => $s['id'], 'alasan' => (float) $s['selisih'] > 0 ? 'salah_hitung' : $alasan])->all();
        $this->kirim("opname/$id/alasan", ['baris' => $baris])->assertOk();
        $this->kirim("opname/$id/kirim")->assertOk()->assertJsonPath('data.status', 'menunggu');

        return Persetujuan::where('jenis', 'opname')->latest('id')->firstOrFail()->id;
    }

    private function stok(Produk $p, ?string $ed, string $kondisi = 'baik'): float
    {
        return (float) BatchStok::where('produk_id', $p->id)->where('lokasi_id', $this->ngw->id)->where('ed_kunci', $ed ?? '9999-12-31')->where('kondisi', $kondisi)->value('jumlah');
    }

    /** Sesi dengan Decis 7 dari 10 dan cangkul cocok, sudah dikirim ke pusat. @return array{0: int, 1: int} [opname, persetujuan] */
    private function menunggu(): array
    {
        $id = $this->mulai();
        $this->hitung($id, $this->decis, [['2027-03-31', '7']])->assertOk();
        $this->hitung($id, $this->cangkul, [[null, '4']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'ditutup');

        return [$id, $this->kirimSelisih($id)];
    }

    public function test_contoh_rencana_selisih_diterapkan_bukan_angka_fisik(): void
    {
        [$id, $z] = $this->menunggu();
        $this->terjual($this->decis, '2'); // sistem 8
        $this->di($this->admin);
        $this->postJson("/api/v1/persetujuan/$z/setujui")->assertOk()->assertJsonPath('data.status', 'disetujui');

        $this->assertSame(5.0, $this->stok($this->decis, '2027-03-31'));
        $m = MutasiStok::where('jenis', 'opname')->sole();
        $this->assertSame(['-3.000', 'opname', $id, $this->admin->id], [(string) $m->jumlah, $m->referensi_type, $m->referensi_id, $m->pengguna_id]);
        $this->assertSame('SO-NGW-261223-001', Opname::sole()->nomor);
        $this->assertSame('selesai', Opname::sole()->status);
        $this->assertSame('30000.0000', (string) $this->decis->refresh()->hpp_rata, 'HPP rata-rata tidak berubah');
    }

    public function test_persetujuan_ganda_hanya_mengubah_stok_sekali(): void
    {
        [, $z] = $this->menunggu();
        $this->di($this->owner);
        $this->postJson("/api/v1/persetujuan/$z/setujui")->assertOk();
        $this->postJson("/api/v1/persetujuan/$z/setujui")->assertStatus(409);
        $this->di($this->admin);
        $this->postJson("/api/v1/persetujuan/$z/setujui")->assertStatus(409);
        $this->assertSame(7.0, $this->stok($this->decis, '2027-03-31'));
        $this->assertSame(1, MutasiStok::where('jenis', 'opname')->count());
    }

    public function test_angka_sistem_tidak_terkirim_sebelum_sesi_ditutup(): void
    {
        $id = $this->mulai();
        $r = $this->getJson("/api/v1/opname/$id/barang/{$this->decis->id}")->assertOk();
        $this->assertSame([['tgl_kedaluwarsa' => '2027-03-31', 'ada_baik' => true, 'ada_rusak' => false]], $r->json('data.tanggal'));
        $isi = $r->getContent()
            .$this->hitung($id, $this->decis, [['2027-03-31', '7']])->assertOk()->getContent()
            .$this->getJson("/api/v1/opname/$id")->assertOk()->getContent()
            .$this->getJson("/api/v1/opname/$id/belum")->assertOk()->getContent()
            .$this->getJson('/api/v1/opname/aktif')->assertOk()->getContent();
        $this->assertStringNotContainsString('sistem', $isi);
        $this->assertStringNotContainsString('selisih', $isi);
        $this->assertStringNotContainsString('10.000', $isi);
        $this->getJson("/api/v1/opname/$id/selisih")->assertStatus(422)->assertJsonPath('pesan', 'Selisih baru bisa dilihat setelah sesi ditutup.');
    }

    /** K-613: Cek stok, Hampir ED, Stok menipis, katalog, dan galat kirim di PDA. */
    public function test_angka_stok_disembunyikan_di_pda_selama_dihitung(): void
    {
        $mgt = $this->cabang('MGT', 'Magetan');
        $this->isi($this->decis, '25', '2027-05-31', 'baik', $mgt);
        $this->isi($this->decis, '2', '2027-01-15');
        $this->isi($this->decis, '1', '2027-03-31', 'rusak');
        StokMinimum::create(['lokasi_id' => $this->ngw->id, 'produk_id' => $this->decis->id, 'jumlah_dasar' => '50']);
        $cek = fn () => $this->getJson("/api/v1/stok?produk_id={$this->decis->id}")->assertOk();
        $tampil = function () use ($cek) {
            $r = $cek();
            $this->assertSame([], $r->json('disembunyikan'));
            $this->assertEqualsCanonicalizing(['2.000', '10.000', '1.000', '25.000'], $r->json('data.*.jumlah'));
            $this->getJson('/api/v1/stok/hampir-ed')->assertJsonPath('disembunyikan', false)->assertJsonPath('data.0.jumlah', '2.000');
            $this->getJson('/api/v1/stok/menipis')->assertJsonPath('disembunyikan', false)->assertJsonPath('data.0.jumlah', '12.000');
        };
        $sembunyi = function () use ($cek, $mgt) {
            $r = $cek();
            $this->assertSame([['id' => $this->ngw->id, 'nama' => $this->ngw->nama]], $r->json('disembunyikan'));
            $this->assertSame([$mgt->id], $r->json('data.*.lokasi.id'));
            $this->assertSame(['25.000'], $r->json('data.*.jumlah'));
            $this->getJson("/api/v1/stok?lokasi_id={$this->ngw->id}")->assertOk()->assertJsonPath('data', []);
            $this->getJson("/api/v1/stok?lokasi_id={$mgt->id}")->assertOk()->assertJsonPath('disembunyikan', []);
            $this->getJson('/api/v1/stok/hampir-ed')->assertJsonPath('disembunyikan', true)->assertJsonPath('data.0.tgl_kedaluwarsa', '2027-01-15')->assertJsonPath('data.0.jumlah', null);
            $this->getJson('/api/v1/stok/menipis')->assertJsonPath('disembunyikan', true)->assertJsonPath('data', []);
            $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.menipis', 0);
            foreach ($this->getJson('/api/v1/katalog/sinkron')->assertOk()->json('data.produk') as $p) {
                $this->assertNull($p['stok']);
            }
        };

        $tampil();
        $id = $this->mulai(['cakupan' => 'pilihan']);
        $sembunyi();

        // Kasir di lokasi yang sama dan Manajemen tidak berubah; PDA cabang lain juga tidak melihat angkanya.
        $this->masukDi($this->staf, $this->perangkat('kasir', $this->ngw));
        $tampil();
        $this->di($this->admin);
        $this->assertCount(4, $cek()->json('data'));
        $this->masukDi($this->pengguna('staf', $mgt), $this->perangkat('gudang', $mgt));
        $this->assertSame(['25.000'], $cek()->json('data.*.jumlah'));
        $this->getJson('/api/v1/stok/menipis')->assertJsonPath('disembunyikan', false);
        $this->diPda();

        $this->hitung($id, $this->decis, [['2027-01-15', '2'], ['2027-03-31', '7', '1']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'ditutup');
        $tampil();
        $z = $this->kirimSelisih($id);
        $tampil();

        // Dikembalikan pusat: kembali dihitung, jadi disembunyikan lagi.
        $this->di($this->admin);
        $this->postJson("/api/v1/persetujuan/$z/tolak", ['barang' => [$this->decis->id]])->assertOk();
        $this->diPda();
        $sembunyi();
        $this->hitung($id, $this->decis, [['2027-01-15', '2'], ['2027-03-31', '10', '1']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'selesai');
        $tampil();

        $batal = $this->mulai();
        $sembunyi();
        $this->kirim("opname/$batal/batalkan")->assertOk();
        $tampil();
    }

    public function test_galat_kirim_barang_tidak_menyebut_stok_selama_opname(): void
    {
        $this->pusat();
        $sj = $this->kirim('surat-jalan')->assertCreated()->json('data.id');
        $isi = ['baris' => [['satuan_produk_id' => $this->decis->satuan->firstWhere('nama', 'botol')->id, 'jumlah' => '99']]];
        $this->kirim("surat-jalan/$sj/kirim", $isi)->assertStatus(422)->assertJsonPath('pesan', 'Stok Decis tinggal 10 botol, diminta 99 botol.');

        $this->mulai();
        $r = $this->kirim("surat-jalan/$sj/kirim", $isi)->assertStatus(422)->assertJsonPath('pesan', 'Stok Decis tidak cukup untuk dikirim. Angka stok disembunyikan selama opname berjalan.');
        $this->assertStringNotContainsString('10', $r->getContent());
    }

    public function test_sesi_tidak_bisa_ditutup_selama_ada_barang_belum_dihitung(): void
    {
        $id = $this->mulai();
        $this->assertSame([0, 2], [$this->getJson("/api/v1/opname/$id")->json('data.dihitung'), $this->getJson("/api/v1/opname/$id")->json('data.total')]);
        $this->hitung($id, $this->decis, [['2027-03-31', '10']])->assertOk()->assertJsonPath('data.dihitung', 1)->assertJsonPath('data.total', 2);
        $this->kirim("opname/$id/tutup")->assertStatus(422)->assertJsonPath('pesan', 'Masih ada 1 barang yang belum dihitung.');
        $belum = $this->getJson("/api/v1/opname/$id/belum")->assertOk()->json('data');
        $this->assertSame([$this->cangkul->id], array_column($belum, 'produk_id'));

        $isi = ['produk_id' => $this->cangkul->id, 'penanda' => $belum[0]['penanda']];
        $this->kirim("opname/$id/tidak-ada", $isi)->assertOk()->assertJsonPath('data.dihitung', 2);
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'ditutup');
        $s = $this->getJson("/api/v1/opname/$id/selisih")->assertOk()->json('data.barang');
        $this->assertSame(['Cangkul', '4.000', '0.000', '-4.000'], [$s[0]['nama'], $s[0]['selisih'][0]['sistem'], $s[0]['selisih'][0]['fisik'], $s[0]['selisih'][0]['selisih']]);
        $this->assertSame(4.0, $this->stok($this->cangkul, null), 'belum disetujui, stok belum berubah');
    }

    public function test_tanpa_selisih_langsung_selesai(): void
    {
        $id = $this->mulai();
        $this->hitung($id, $this->decis, [['2027-03-31', '10']])->assertOk();
        $this->hitung($id, $this->cangkul, [[null, '4']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'selesai');
        $this->assertSame(0, Persetujuan::count());
        $this->assertSame(0, MutasiStok::where('jenis', 'opname')->count());
        $this->mulai(); // sesi berikutnya boleh dimulai
    }

    public function test_penjualan_antara_scan_dan_simpan_ditolak(): void
    {
        $id = $this->mulai();
        $penanda = $this->penanda($id, $this->decis);
        $this->terjual($this->decis, '1');
        $this->hitung($id, $this->decis, [['2027-03-31', '10']], 'baru', $penanda)->assertStatus(409)
            ->assertJsonPath('data.kode', 'stok_berubah')->assertJsonPath('pesan', 'Stok Decis baru saja berubah (terjual, diterima, atau dikirim). Hitung ulang barang ini.');
        // Mutasi barang lain atau di lokasi lain tidak mengganggu.
        $penanda = $this->penanda($id, $this->decis);
        $this->terjual($this->cangkul, '1');
        $this->isi($this->decis, '5', '2027-03-31', 'baik', $this->cabang('MDN', 'Cabang Madiun'));
        $this->hitung($id, $this->decis, [['2027-03-31', '9']], 'baru', $penanda)->assertOk();
    }

    public function test_dua_pda_menghitung_barang_yang_sama(): void
    {
        $id = $this->mulai();
        $penanda = $this->penanda($id, $this->decis);
        $this->masukDi($this->pengguna('staf', $this->ngw), $this->perangkat('gudang', $this->ngw));
        $this->assertSame($id, $this->getJson('/api/v1/opname/aktif')->json('data.id'));
        $this->hitung($id, $this->decis, [['2027-03-31', '6']])->assertOk();

        $this->diPda();
        $this->hitung($id, $this->decis, [['2027-03-31', '3']], 'baru', $penanda)->assertStatus(409)->assertJsonPath('data.kode', 'sudah_dihitung');
        $lihat = $this->getJson("/api/v1/opname/$id/barang/{$this->decis->id}")->assertOk();
        $this->assertSame([['tgl_kedaluwarsa' => '2027-03-31', 'baik' => '6.000', 'rusak' => '0.000']], $lihat->json('data.hitungan.tanggal'));
        $this->hitung($id, $this->decis, [['2027-03-31', '3'], ['2027-09-30', '1']], 'tambah')->assertOk();

        $this->hitung($id, $this->cangkul, [[null, '4']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk();
        $s = $this->getJson("/api/v1/opname/$id/selisih")->json('data.barang.0.selisih');
        $this->assertSame([['2027-03-31', '-1.000'], ['2027-09-30', '1.000']], array_map(fn ($x) => [$x['tgl_kedaluwarsa'], $x['selisih']], $s), 'tertukar tanggal dicatat apa adanya');
    }

    public function test_tambah_ditolak_kalau_ada_penjualan_sejak_hitungan_pertama(): void
    {
        $id = $this->mulai();
        $this->hitung($id, $this->decis, [['2027-03-31', '6']])->assertOk();
        $this->terjual($this->decis, '2');
        $this->hitung($id, $this->decis, [['2027-03-31', '4']], 'tambah')->assertStatus(409)->assertJsonPath('data.kode', 'stok_berubah');
        // Ganti = hitungan baru yang lengkap, dibandingkan dengan stok sekarang.
        $this->hitung($id, $this->decis, [['2027-03-31', '8']], 'ganti')->assertOk();
        $this->hitung($id, $this->cangkul, [[null, '4']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertJsonPath('data.status', 'selesai');
    }

    public function test_tanggal_yang_tercatat_wajib_diisi(): void
    {
        $this->isi($this->decis, '5', '2027-06-30');
        $this->isi($this->decis, '2', '2027-06-30', 'rusak');
        $id = $this->mulai();
        $this->hitung($id, $this->decis, [['2027-03-31', '10']])->assertStatus(422)->assertJsonPath('pesan', 'Isi juga jumlah Decis untuk kedaluwarsa 06/2027 (0 kalau tidak ada).');
        $this->hitung($id, $this->decis, [['2027-03-31', '10'], ['2027-06-30', '5']])->assertStatus(422)->assertJsonPath('pesan', 'Isi juga jumlah rusak Decis untuk kedaluwarsa 06/2027 (0 kalau tidak ada).');
        $this->hitung($id, $this->decis, [['2027-03-31', '10'], ['2027-06-30', '5', '2']])->assertOk();
        $this->hitung($id, $this->decis, [['2027-03-31', '10'], ['2027-06-30', '5', '2'], [null, '1']], 'ganti')->assertStatus(422)->assertJsonPath('pesan', 'Decis wajib punya tanggal kedaluwarsa.');
        $this->hitung($id, $this->cangkul, [[null, '4'], ['2027-06-30', '1']])->assertStatus(422)->assertJsonPath('pesan', 'Cangkul tidak memakai tanggal kedaluwarsa.');
    }

    public function test_rusak_pindah_dan_dimusnahkan(): void
    {
        $this->isi($this->decis, '3', '2026-11-30'); // lewat tanggal
        $id = $this->mulai();
        $this->hitung($id, $this->decis, [['2027-03-31', '8', '2'], ['2026-11-30', '0']])->assertOk();
        $this->hitung($id, $this->cangkul, [[null, '3']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk();
        $s = collect($this->getJson("/api/v1/opname/$id/selisih")->json('data.barang'))->flatMap(fn ($b) => array_map(fn ($x) => $x + ['nama' => $b['nama']], $b['selisih']));
        $cari = fn ($nama, $ed, $kondisi) => $s->first(fn ($x) => $x['nama'] === $nama && $x['tgl_kedaluwarsa'] === $ed && $x['kondisi'] === $kondisi)['id'];
        $alasan = [
            ['id' => $cari('Decis', '2027-03-31', 'baik'), 'alasan' => 'rusak'], ['id' => $cari('Decis', '2027-03-31', 'rusak'), 'alasan' => 'rusak'],
            ['id' => $cari('Decis', '2026-11-30', 'baik'), 'alasan' => 'dimusnahkan'],
        ];
        $this->kirim("opname/$id/alasan", ['baris' => [['id' => $cari('Cangkul', null, 'baik'), 'alasan' => 'dimusnahkan']]])
            ->assertStatus(422)->assertJsonPath('pesan', 'Cangkul: "Dimusnahkan" hanya untuk barang rusak atau lewat kedaluwarsa.');
        $this->kirim("opname/$id/alasan", ['baris' => $alasan])->assertOk();
        $this->kirim("opname/$id/kirim")->assertStatus(422)->assertJsonPath('pesan', 'Pilih alasan selisih untuk Cangkul.');
        $this->kirim("opname/$id/alasan", ['baris' => [['id' => $cari('Cangkul', null, 'baik'), 'alasan' => 'lainnya']]])
            ->assertStatus(422)->assertJsonPath('pesan', 'Cangkul: tulis keterangannya kalau memilih "Lainnya".');
        $this->kirim("opname/$id/alasan", ['baris' => [['id' => $cari('Cangkul', null, 'baik'), 'alasan' => 'lainnya', 'catatan' => 'dipinjam']]])->assertOk();
        $this->kirim("opname/$id/kirim")->assertOk();

        $this->di($this->admin);
        $this->postJson('/api/v1/persetujuan/'.Persetujuan::sole()->id.'/setujui')->assertOk();
        $this->assertSame([8.0, 2.0, 0.0, 3.0], [$this->stok($this->decis, '2027-03-31'), $this->stok($this->decis, '2027-03-31', 'rusak'), $this->stok($this->decis, '2026-11-30'), $this->stok($this->cangkul, null)]);
        $this->assertSame('Lainnya: dipinjam', MutasiStok::where('jenis', 'opname')->where('produk_id', $this->cangkul->id)->sole()->catatan);
    }

    public function test_stok_kurang_saat_disetujui_mengembalikan_barang_tanpa_mengubah_stok(): void
    {
        $id = $this->mulai();
        $this->hitung($id, $this->decis, [['2027-03-31', '2']])->assertOk(); // −8
        $this->hitung($id, $this->cangkul, [[null, '3']])->assertOk(); // −1, stoknya cukup
        $this->kirim("opname/$id/tutup")->assertOk();
        $z = $this->kirimSelisih($id);
        $this->terjual($this->decis, '5'); // sisa 5 < 8

        $this->di($this->admin);
        $this->postJson("/api/v1/persetujuan/$z/setujui")->assertStatus(409)
            ->assertJsonPath('pesan', 'Stok Decis sudah berubah dan tidak cukup untuk dikoreksi. Barang itu dikembalikan untuk dihitung ulang; belum ada stok yang berubah.');
        $this->assertSame([5.0, 4.0], [$this->stok($this->decis, '2027-03-31'), $this->stok($this->cangkul, null)]);
        $this->assertSame('ditolak', Persetujuan::find($z)->status);
        $this->assertSame('berjalan', Opname::find($id)->status);

        $this->diPda();
        $this->assertSame([$this->decis->id], array_column($this->getJson("/api/v1/opname/$id/belum")->json('data'), 'produk_id'));
        $this->hitung($id, $this->decis, [['2027-03-31', '2']])->assertOk(); // −3 dari 5
        $this->kirim("opname/$id/tutup")->assertOk();
        $z2 = $this->kirimSelisih($id);
        $this->di($this->admin);
        $this->postJson("/api/v1/persetujuan/$z2/setujui")->assertOk();
        $this->assertSame([2.0, 3.0], [$this->stok($this->decis, '2027-03-31'), $this->stok($this->cangkul, null)]);
    }

    public function test_pusat_mengembalikan_barang_tertentu(): void
    {
        [$id, $z] = $this->menunggu();
        $this->di($this->admin);
        $this->postJson("/api/v1/persetujuan/$z/tolak", ['catatan' => 'x'])->assertStatus(422)->assertJsonPath('pesan', 'Pilih barang yang harus dihitung ulang.');
        $this->postJson("/api/v1/persetujuan/$z/tolak", ['barang' => [$this->cangkul->id]])->assertStatus(422); // tidak punya selisih
        $this->postJson("/api/v1/persetujuan/$z/tolak", ['barang' => [$this->decis->id], 'catatan' => 'cek rak belakang'])->assertOk()->assertJsonPath('data.status', 'ditolak');

        $this->diPda();
        $r = $this->getJson('/api/v1/opname/aktif')->assertOk();
        $this->assertSame(['berjalan', 1, 'cek rak belakang'], [$r->json('data.status'), $r->json('data.hitung_ulang'), $r->json('data.catatan_pusat')]);
        $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.opname_ulang', 1);
        // Angka sistem sudah pernah tampil di ringkasan, jadi hanya barang yang dikembalikan yang boleh dihitung lagi.
        $this->hitung($id, $this->cangkul, [[null, '3']], 'ganti', 0)->assertStatus(422)->assertJsonPath('pesan', 'Cangkul tidak diminta dihitung ulang.');
        $this->kirim("opname/$id/tutup")->assertStatus(422);
        $this->hitung($id, $this->decis, [['2027-03-31', '10']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'selesai');
        $this->assertSame(10.0, $this->stok($this->decis, '2027-03-31'));
    }

    public function test_harga_modal_hanya_untuk_owner_dan_nilai_tidak_untuk_staf(): void
    {
        [$id, $z] = $this->menunggu();
        $url = "/api/v1/opname/$id/selisih";
        $staf = $this->getJson($url)->assertOk();
        $this->assertArrayNotHasKey('nilai', $staf->json('data.barang.0'));
        $this->assertArrayNotHasKey('nilai', $staf->json('data'));
        $this->di($this->admin);
        $admin = $this->getJson($url)->assertOk()->assertJsonPath('data.barang.0.nilai', -3 * 38000)->assertJsonPath('data.dasar_nilai', 'harga eceran');
        $daftar = $this->getJson('/api/v1/persetujuan')->assertOk();
        $this->di($this->owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.barang.0.nilai', -3 * 30000)->assertJsonPath('data.dasar_nilai', 'harga modal');
        $this->di($this->admin);
        $putus = $this->postJson("/api/v1/persetujuan/$z/setujui")->assertOk();
        foreach ([$staf, $admin, $daftar, $putus] as $r) {
            $this->assertStringNotContainsString('30000', $r->getContent());
            $this->assertStringNotContainsString('90000', str_replace('38000', '', $r->getContent()));
            $this->assertStringNotContainsString('hpp', $r->getContent());
            $this->assertStringNotContainsString('harga_modal', $r->getContent());
        }
    }

    public function test_laporan_selisih_per_bulan_alasan_dan_barang(): void
    {
        $this->isi($this->decis, '5', '2027-06-30');
        $id = $this->mulai();
        // Decis: 10 → 7 (−3) dan 5 → 6 (+1), bersih −2. Cangkul 4 → 5 (+1).
        $this->hitung($id, $this->decis, [['2027-03-31', '7'], ['2027-06-30', '6']])->assertOk();
        $this->hitung($id, $this->cangkul, [[null, '5']])->assertOk();
        $this->kirim("opname/$id/tutup")->assertOk();
        $z = $this->kirimSelisih($id);
        $this->di($this->owner);
        $url = '/api/v1/laporan/opname?dari=2026-12-01&sampai=2026-12-23';
        $this->assertSame(0, $this->getJson($url)->assertOk()->json('data.ringkasan.0.nilai'), 'yang belum disetujui tidak dihitung');
        $this->postJson("/api/v1/persetujuan/$z/setujui")->assertOk();
        $this->decis->update(['hpp_rata' => '99000']); // harga sesudahnya tidak mengubah laporan

        $r = $this->getJson($url)->assertOk();
        $this->assertSame([2, -60000, 71234], array_column($r->json('data.ringkasan'), 'nilai'));
        $this->assertSame([['label' => 'Cabang Ngawi', 'nilai' => 60000]], $r->json('data.grafik.0.data'));
        $t = collect($r->json('data.tabel'))->keyBy('kunci');
        $this->assertSame(['bulan' => 'Desember 2026', 'lokasi' => 'Cabang Ngawi', 'barang' => 2, 'kurang' => -60000, 'lebih' => 71234, 'nilai' => 11234], $t['bulanan']['baris'][0]);
        $this->assertSame([['Hilang', -90000], ['Salah hitung sebelumnya', 101234]], array_map(fn ($a) => [$a['alasan'], $a['nilai']], $t['alasan']['baris']));
        $this->assertSame(3, $t['barang']['jumlah_baris']);
        $this->getJson("$url&kategori={$this->cangkul->kategori_id}")->assertJsonPath('data.ringkasan.0.nilai', 1);
        $this->get('/api/v1/laporan/opname/ekspor?dari=2026-12-01&sampai=2026-12-23')->assertOk();
        $this->getJson('/api/v1/laporan/mutasi-stok?dari=2026-12-23&sampai=2026-12-23')->assertOk()->assertJsonFragment(['dokumen' => 'SO-NGW-261223-001', 'jenis' => 'Stok opname']);

        $this->di($this->admin);
        $a = $this->getJson($url)->assertOk();
        $this->assertSame([2, -76000, 90000], array_column($a->json('data.ringkasan'), 'nilai'));
        $this->assertStringNotContainsString('71234', $a->getContent());
    }

    public function test_cakupan_kategori_dan_pilihan(): void
    {
        $id = $this->mulai(['cakupan' => 'kategori', 'kategori_id' => $this->cangkul->kategori_id]);
        $this->assertSame(1, $this->getJson("/api/v1/opname/$id")->json('data.total'));
        $this->getJson("/api/v1/opname/$id/barang/{$this->decis->id}")->assertStatus(422)->assertJsonPath('pesan', 'Decis bukan kategori Alat.');
        $this->kirim("opname/$id/batalkan")->assertOk()->assertJsonPath('data.status', 'batal');

        $id = $this->mulai(['cakupan' => 'pilihan']);
        $this->kirim("opname/$id/tutup")->assertStatus(422)->assertJsonPath('pesan', 'Belum ada barang yang dihitung.');
        $this->hitung($id, $this->decis, [['2027-03-31', '9']])->assertOk()->assertJsonPath('data.total', null);
        $this->kirim("opname/$id/tutup")->assertOk()->assertJsonPath('data.status', 'ditutup'); // cangkul tidak ikut
        $this->kirim("opname/$id/batalkan")->assertStatus(422); // angka sistem sudah tampil
        $this->kirim('opname', ['cakupan' => 'kategori'])->assertStatus(422);
    }

    public function test_satu_sesi_per_lokasi_dan_hanya_dari_pda_lokasinya(): void
    {
        $id = $this->mulai();
        $this->kirim('opname', ['cakupan' => 'semua'])->assertStatus(409)->assertJsonPath('pesan', 'Masih ada sesi opname SO-NGW-261223-001 yang belum selesai di lokasi ini.');

        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->masukDi($this->pengguna('staf', $mdn), $this->perangkat('gudang', $mdn));
        $this->getJson("/api/v1/opname/$id")->assertForbidden();
        $this->getJson("/api/v1/opname/$id/barang/{$this->decis->id}")->assertForbidden();
        $this->kirim("opname/$id/hitung", ['produk_id' => $this->decis->id, 'penanda' => 0, 'mode' => 'baru', 'tanggal' => [['tgl_kedaluwarsa' => null, 'baik' => '1']]])->assertForbidden();
        $this->kirim("opname/$id/tutup")->assertForbidden();
        $this->getJson('/api/v1/opname/aktif')->assertOk()->assertJsonPath('data', null);
        $this->mulai(); // cabang lain tidak terhalang

        $this->masukDi($this->staf, $this->perangkat('kasir', $this->ngw));
        $this->kirim("opname/$id/tutup")->assertForbidden();
    }

    public function test_nomor_disiapkan_di_luar_transaksi_dan_kunci_idempotensi_wajib(): void
    {
        $this->pastikanPenomoranDisiapkanDiLuarTransaksi(fn () => $this->mulai());
        $id = Opname::sole()->id;
        foreach (['hitung', 'tidak-ada', 'tutup', 'alasan', 'kirim', 'batalkan'] as $aksi) {
            $this->postJson("/api/v1/opname/$id/$aksi")->assertStatus(400);
        }
        // Kiriman ulang dengan kunci sama tidak menambah hitungan dua kali.
        $this->hitung($id, $this->decis, [['2027-03-31', '4']])->assertOk();
        $isi = ['produk_id' => $this->decis->id, 'penanda' => $this->penanda($id, $this->decis), 'mode' => 'tambah', 'tanggal' => [['tgl_kedaluwarsa' => '2027-03-31', 'baik' => '6']]];
        $kunci = ['Idempotency-Key' => (string) Str::uuid()];
        $this->postJson("/api/v1/opname/$id/hitung", $isi, $kunci)->assertOk();
        $this->postJson("/api/v1/opname/$id/hitung", $isi, $kunci)->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame('10.000', $this->getJson("/api/v1/opname/$id/barang/{$this->decis->id}")->json('data.hitungan.tanggal.0.baik'));
    }
}
