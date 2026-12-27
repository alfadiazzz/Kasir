<?php

namespace Tests\Feature;

use App\Enums\JenisPerangkat;
use App\Models\BatchStok;
use App\Models\Impor;
use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\PermintaanBarang;
use App\Models\Persetujuan;
use App\Models\Produk;
use App\Models\SuratJalan;
use App\Models\Transaksi;
use App\Services\StokService;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kasir Toko Pusat: stok menyatu dengan gudang pusat, permintaan cabang disetujui dulu, jatahnya dikunci. */
class TokoPusatTest extends TestCase
{
    private Lokasi $pst;

    private Lokasi $ngw;

    private Produk $urea;

    private Produk $decis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pst = $this->pusat();
        $this->pst->update(['melayani_penjualan' => true, 'nama_toko' => 'Toko Pusat']);
        $this->ngw = $this->cabang();
        $this->urea = $this->produk('Urea 50 kg', [
            ['nama' => 'sak', 'faktor' => 1, 'harga_eceran' => 100000],
            ['nama' => 'palet', 'faktor' => 4, 'harga_eceran' => 400000],
        ], ['punya_kedaluwarsa' => false]);
        $this->decis = $this->produk();
        $this->isi($this->urea, '10', null);
        $this->isi($this->decis, '5', '2027-12-31');
        $this->isi($this->decis, '3', '2027-06-30');
    }

    private function isi(Produk $p, string $jumlah, ?string $ed): void
    {
        $dok = Impor::firstOrCreate(['jenis' => 'stok_awal', 'nama_file' => 'x.csv'], ['pengguna_id' => $this->pengguna('owner')->id]);
        DB::transaction(fn () => app(StokService::class)->tambah($p, $this->pst->id, $jumlah, $ed, 'stok_awal', $dok));
    }

    private function kunci(): array
    {
        return ['Idempotency-Key' => (string) Str::uuid()];
    }

    private function sebagai(string $peran, ?Lokasi $l = null, ?JenisPerangkat $jenis = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->masukSebagai($peran, $l, $jenis);
    }

    private function kasirPusat(bool $bukaKas = true): void
    {
        $this->sebagai('staf', $this->pst, JenisPerangkat::Kasir);
        if ($bukaKas) {
            $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0], $this->kunci())->assertSuccessful();
        }
    }

    private function jual(Produk $p, string $jumlah, int $satuan = 0)
    {
        $s = $p->satuan[$satuan];

        return $this->postJson('/api/v1/transaksi', [
            'baris' => [['satuan_produk_id' => $s->id, 'jumlah' => $jumlah, 'harga_satuan' => $s->harga_eceran]],
            'pembayaran' => [['metode' => 'tunai', 'uang_diterima' => (int) ($jumlah * $s->harga_eceran)]],
        ], $this->kunci());
    }

    private function minta(array $jumlah): int
    {
        $this->sebagai('staf', $this->ngw, JenisPerangkat::Gudang);

        return $this->postJson('/api/v1/permintaan-barang', [
            'baris' => array_map(fn ($x) => ['satuan_produk_id' => $x[0]->satuan[$x[2] ?? 0]->id, 'jumlah' => $x[1]], $jumlah),
        ], $this->kunci())->assertCreated()->json('data.id');
    }

    private function setujui(int $id, array $jumlah)
    {
        $baris = PermintaanBarang::find($id)->baris->values()->map(fn ($b, $i) => ['id' => $b->id, 'jumlah' => $jumlah[$i]])->all();

        return $this->postJson("/api/v1/permintaan-barang/$id/setujui", ['baris' => $baris]);
    }

    private function stok(Produk $p): string
    {
        return app(StokService::class)->tersedia($p, $this->pst->id);
    }

    public function test_penjualan_memotong_stok_gudang_pusat_secara_fefo_dengan_mutasi(): void
    {
        $this->kasirPusat();
        $r = $this->jual($this->decis, '4');
        $r->assertCreated();
        $this->assertStringStartsWith('T99-PST-', $r->json('data.nomor'));
        $this->assertSame('Toko Pusat', $r->json('data.lokasi.nama'));
        $this->assertSame('4.000', $this->stok($this->decis));
        $m = MutasiStok::where('referensi_type', (new Transaksi)->getMorphClass())->where('referensi_id', $r->json('data.id'))->orderBy('id')->get();
        $this->assertSame(['2027-06-30', '2027-12-31'], $m->map(fn ($x) => BatchStok::find($x->batch_id)->tgl_kedaluwarsa->toDateString())->all());
        $this->assertSame([-3.0, -1.0], $m->map(fn ($x) => (float) $x->jumlah)->all());
    }

    public function test_tanpa_toko_pusat_staf_pusat_tidak_bisa_berjualan_dan_komputer_kasir_ditolak(): void
    {
        $this->pst->update(['melayani_penjualan' => false]);
        $this->sebagai('staf', $this->pst, JenisPerangkat::Kasir);
        $this->jual($this->urea, '1')->assertForbidden();
        $this->getJson('/api/v1/katalog/sinkron')->assertForbidden();
        $this->sebagai('owner');
        $this->postJson('/api/v1/perangkat', ['nama' => 'Kasir Pusat', 'jenis' => 'kasir', 'lokasi_id' => $this->pst->id])->assertStatus(422);
        $this->pst->update(['melayani_penjualan' => true]);
        $this->postJson('/api/v1/perangkat', ['nama' => 'Kasir Pusat', 'jenis' => 'kasir', 'lokasi_id' => $this->pst->id])->assertSuccessful();
    }

    public function test_permintaan_menunggu_tidak_terlihat_dan_tidak_bisa_diproses_di_gudang(): void
    {
        $id = $this->minta([[$this->urea, '4']]);
        $this->getJson('/api/v1/permintaan-barang')->assertJsonPath('data.0.status', 'menunggu');
        $this->setujui($id, ['4'])->assertForbidden(); // cabang

        $this->sebagai('staf', $this->pst); // PDA
        $this->getJson('/api/v1/permintaan-barang')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.permintaan_menunggu', 0);
        $this->setujui($id, ['4'])->assertForbidden();
        $this->getJson("/api/v1/permintaan-barang/$id")->assertForbidden();
        $this->postJson("/api/v1/permintaan-barang/$id/tolak", ['alasan' => 'x'])->assertForbidden();
        $this->postJson("/api/v1/permintaan-barang/$id/proses")->assertStatus(422)->assertJsonPath('pesan', 'Permintaan ini belum disetujui Toko Pusat.');

        $this->sebagai('owner');
        $this->setujui($id, ['4'])->assertForbidden();
        $this->sebagai('admin');
        $this->setujui($id, ['4'])->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->sebagai('staf', $this->pst);
        $this->getJson('/api/v1/permintaan-barang')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.permintaan_menunggu', 1);
    }

    public function test_disetujui_sebagian_sampai_selesai_tanpa_mutasi_sebelum_dikirim(): void
    {
        $id = $this->minta([[$this->urea, '2', 1], [$this->decis, '6']]); // 2 palet = 8 sak
        $mutasi = MutasiStok::count();
        $this->kasirPusat(false);
        $this->getJson('/api/v1/permintaan-barang/menunggu')->assertOk()->assertJsonPath('data.jumlah', 1);
        $this->getJson("/api/v1/permintaan-barang/$id")->assertOk()
            ->assertJsonPath('data.baris.0.stok_cabang', '0.000')->assertJsonPath('data.baris.0.sisa_pusat', '10.000')->assertJsonPath('data.baris.0.faktor', '4.000');

        $this->setujui($id, ['0', '0'])->assertStatus(422);
        $this->postJson("/api/v1/permintaan-barang/$id/setujui", ['baris' => [['id' => PermintaanBarang::find($id)->baris[0]->id, 'jumlah' => '1']]])->assertStatus(422);
        $this->setujui($id, ['-1', '1'])->assertStatus(422);
        $r = $this->setujui($id, ['1', '0'])->assertOk();
        $this->assertSame(['1.000', '0.000'], array_column($r->json('data.baris'), 'jumlah_disetujui'));
        $this->assertNotNull($r->json('data.diputuskan_oleh'));
        $this->setujui($id, ['2', '1'])->assertStatus(422); // keputusan kedua kalah
        $this->postJson("/api/v1/permintaan-barang/$id/tolak", ['alasan' => 'x'])->assertStatus(422);
        $this->postJson("/api/v1/permintaan-barang/$id/proses")->assertForbidden(); // dari Kasir
        $this->assertSame($mutasi, MutasiStok::count());
        $this->assertTrue(LogAktivitas::where('aksi', 'permintaan_barang.disetujui')->exists());

        $this->sebagai('staf', $this->pst);
        $sj = $this->postJson("/api/v1/permintaan-barang/$id/proses")->assertCreated()->assertJsonCount(1, 'data.baris')->assertJsonPath('data.baris.0.jumlah_rencana', '1.000')->json('data.id');
        $this->postJson("/api/v1/surat-jalan/$sj/kirim", ['baris' => [['satuan_produk_id' => $this->urea->satuan[1]->id, 'jumlah' => '1']]], $this->kunci())->assertOk();
        $this->assertSame('6.000', $this->stok($this->urea));
        $this->sebagai('staf', $this->ngw, JenisPerangkat::Gudang);
        $this->postJson("/api/v1/surat-jalan/$sj/terima", ['baris' => [['produk_id' => $this->urea->id, 'baik' => '4']]], $this->kunci())->assertOk();
        $this->getJson('/api/v1/permintaan-barang')->assertJsonPath('data.0.status', 'selesai');
    }

    public function test_jatah_cabang_tidak_bisa_dijual_sampai_dikirim_atau_dilepas(): void
    {
        $id = $this->minta([[$this->urea, '2', 1]]); // 8 sak
        $this->kasirPusat();
        $this->jual($this->urea, '1')->assertCreated(); // belum disetujui: belum dikunci, sisa 9
        $this->setujui($id, ['2'])->assertOk();
        $this->jual($this->urea, '2')->assertStatus(422)
            ->assertJsonPath('pesan', 'Urea 50 kg yang bisa dijual tinggal 1 sak karena 8 sudah disetujui untuk cabang, keranjang berisi 2.')
            ->assertJsonPath('data.kurang.0.jatah_cabang', '8.000');
        $this->assertSame('9.000', $this->stok($this->urea));
        $this->jual($this->urea, '1')->assertCreated();
        $this->jual($this->urea, '1')->assertStatus(422);

        // Berpindah ke draf surat jalan: tetap terkunci dan tidak terhitung dua kali.
        $this->sebagai('admin');
        $sj = $this->postJson("/api/v1/permintaan-barang/$id/proses")->assertCreated()->json('data.id');
        $this->kasirPusat(false);
        $this->assertSame(['8.000'], array_values($this->getJson('/api/v1/katalog/sinkron')->json('data.jatah_cabang')));

        // Draf dibatalkan → disetujui lagi dan masih terkunci; dikembalikan → menunggu dan lepas.
        $this->sebagai('admin');
        $this->postJson("/api/v1/surat-jalan/$sj/batal")->assertOk();
        $this->getJson('/api/v1/permintaan-barang')->assertJsonPath('data.0.status', 'disetujui')->assertJsonPath('data.0.surat_jalan_id', null);
        $this->sebagai('staf', $this->pst);
        $this->postJson("/api/v1/permintaan-barang/$id/kembalikan")->assertStatus(422);
        $this->postJson("/api/v1/permintaan-barang/$id/kembalikan", ['catatan' => 'Barang rusak'])->assertOk()
            ->assertJsonPath('data.status', 'menunggu')->assertJsonPath('data.catatan_gudang', 'Barang rusak')->assertJsonPath('data.baris.0.jumlah_disetujui', null);
        $this->kasirPusat(false);
        $this->assertSame([], $this->getJson('/api/v1/katalog/sinkron')->json('data.jatah_cabang'));
    }

    public function test_draf_pengiriman_rutin_juga_mengunci_dan_cabang_tidak_menerima_peta_jatah(): void
    {
        $this->sebagai('admin');
        $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->ngw->id, 'baris' => [['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '7']]])->assertCreated();
        $this->kasirPusat();
        $this->jual($this->urea, '4')->assertStatus(422);
        $this->jual($this->urea, '3')->assertCreated();
        $r = $this->getJson('/api/v1/katalog/sinkron');
        $this->assertSame([$this->urea->id => '7.000'], $r->json('data.jatah_cabang'));
        $this->assertSame('7.000', collect($r->json('data.produk'))->firstWhere('id', $this->urea->id)['stok']); // stok tetap apa adanya
        $this->sebagai('staf', $this->ngw);
        $this->assertSame([], $this->getJson('/api/v1/katalog/sinkron')->json('data.jatah_cabang'));
    }

    public function test_kunci_jatah_adalah_perintah_pertama_di_dalam_transaksi(): void
    {
        $id = $this->minta([[$this->urea, '1']]);
        $this->kasirPusat();
        $urut = [];
        $this->app['events']->listen(TransactionBeginning::class, function () use (&$urut) {
            $urut[] = 'mulai';
        });
        DB::listen(function ($q) use (&$urut) {
            $urut[] = str_contains($q->sql, 'kunci_proses') && str_contains($q->sql, 'for update') ? 'kunci' : 'lain';
        });
        foreach ([fn () => $this->jual($this->urea, '1')->assertCreated(), fn () => $this->setujui($id, ['1'])->assertOk()] as $aksi) {
            $urut = [];
            $aksi();
            $i = array_search('kunci', $urut, true);
            $this->assertNotFalse($i);
            $this->assertSame('mulai', $urut[$i - 1], 'pembacaan sebelum kunci memakai data lama');
        }
    }

    public function test_tolak_wajib_alasan_dan_staf_pusat_tidak_bisa_melihat_data_cabang(): void
    {
        $id = $this->minta([[$this->urea, '1']]);
        $this->sebagai('staf', $this->ngw);
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0], $this->kunci())->assertSuccessful();
        DB::transaction(fn () => app(StokService::class)->tambah($this->urea, $this->ngw->id, '5', null, 'stok_awal', Impor::first()));
        $t = $this->jual($this->urea, '1')->assertCreated()->json('data.id');

        $this->kasirPusat();
        $this->postJson("/api/v1/permintaan-barang/$id/tolak")->assertStatus(422);
        $this->postJson("/api/v1/permintaan-barang/$id/tolak", ['alasan' => 'Stok habis'])->assertOk()->assertJsonPath('data.alasan_tolak', 'Stok habis');
        $this->assertContains($this->getJson("/api/v1/transaksi/$t")->status(), [403, 404]);
        $this->assertNotContains($t, array_column($this->getJson('/api/v1/transaksi')->assertOk()->json('data'), 'id'));
        $this->getJson('/api/v1/beranda')->assertForbidden();
        $this->postJson('/api/v1/permintaan-barang', ['baris' => [['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '1']]], $this->kunci())->assertForbidden();
        $this->assertStringNotContainsString('harga_modal', $this->getJson('/api/v1/katalog/sinkron')->getContent());
    }

    public function test_owner_mengaktifkan_dan_menonaktifkan_toko_pusat(): void
    {
        $id = $this->minta([[$this->urea, '1']]);
        $this->kasirPusat();
        $url = "/api/v1/lokasi/{$this->pst->id}";
        $this->sebagai('admin');
        $this->patchJson($url, ['melayani_penjualan' => false])->assertForbidden();
        $this->sebagai('owner');
        $this->patchJson($url, ['nama_toko' => ''])->assertStatus(422);
        $this->patchJson($url, ['melayani_penjualan' => false])->assertStatus(422)->assertJsonPath('pesan', 'Kas Toko Pusat masih terbuka. Tutup kas dulu.');
        DB::table('sesi_kas')->update(['status' => 'tutup']);
        $this->patchJson($url, ['melayani_penjualan' => false])->assertStatus(422)->assertJsonPath('pesan', 'Masih ada 1 permintaan cabang yang menunggu. Setujui atau tolak dulu.');
        PermintaanBarang::find($id)->update(['status' => 'ditolak']);
        $this->patchJson($url, ['melayani_penjualan' => false])->assertOk()->assertJsonPath('data.melayani_penjualan', false);
        $this->patchJson($url, ['melayani_penjualan' => true, 'nama_toko' => 'Tani 99 Pusat'])->assertOk()->assertJsonPath('data.nama_toko', 'Tani 99 Pusat');
        $this->patchJson("/api/v1/lokasi/{$this->ngw->id}", ['nama_toko' => 'X', 'melayani_penjualan' => false])->assertOk()->assertJsonPath('data.nama_toko', null)->assertJsonPath('data.melayani_penjualan', true);
    }

    public function test_omzet_toko_pusat_masuk_beranda_dan_laporan(): void
    {
        $this->kasirPusat();
        $this->jual($this->urea, '2')->assertCreated();
        $this->sebagai('owner');
        $baris = collect($this->getJson('/api/v1/beranda')->assertOk()->json('data.cabang'))->first(fn ($c) => ($c['lokasi']['nama'] ?? $c['nama'] ?? null) === 'Toko Pusat');
        $this->assertNotNull($baris);
        $this->getJson("/api/v1/beranda/cabang/{$this->pst->id}")->assertOk();
        $hari = today()->toDateString();
        $this->assertStringContainsString('Toko Pusat', $this->getJson("/api/v1/laporan/penjualan?dari=$hari&sampai=$hari")->assertOk()->getContent());
        $this->assertStringContainsString('Toko Pusat', $this->getJson('/api/v1/bon/ringkasan')->assertOk()->getContent());
    }

    public function test_tanpa_toko_pusat_permintaan_langsung_ke_gudang_dan_bisa_ditolak_di_sana(): void
    {
        $this->pst->update(['melayani_penjualan' => false]);
        $id = $this->minta([[$this->urea, '3']]);
        $this->assertSame(['disetujui', '3.000'], [PermintaanBarang::find($id)->status, (string) PermintaanBarang::find($id)->baris[0]->jumlah_disetujui]);
        $this->sebagai('staf', $this->pst);
        $this->postJson("/api/v1/permintaan-barang/$id/kembalikan", ['catatan' => 'x'])->assertStatus(422);
        $this->postJson("/api/v1/permintaan-barang/$id/tolak", ['alasan' => 'Stok habis'])->assertOk();
        $this->assertSame(0, SuratJalan::count());
    }

    public function test_opname_pusat_tetap_benar_saat_toko_berjualan(): void
    {
        $kirim = fn (string $url, array $isi = []) => $this->postJson("/api/v1/$url", $isi, $this->kunci())->assertSuccessful();
        $this->sebagai('staf', $this->pst);
        $id = $kirim('opname', ['cakupan' => 'semua'])->json('data.id');
        foreach ([[$this->urea, [[null, '9']]], [$this->decis, [['2027-06-30', '3'], ['2027-12-31', '5']]]] as [$p, $hitungan]) {
            $kirim("opname/$id/hitung", [
                'produk_id' => $p->id, 'mode' => 'baru', 'penanda' => $this->getJson("/api/v1/opname/$id/barang/{$p->id}")->json('data.penanda'),
                'tanggal' => array_map(fn ($t) => ['tgl_kedaluwarsa' => $t[0], 'baik' => $t[1]], $hitungan),
            ]);
        }
        $kirim("opname/$id/tutup");
        $selisih = $this->getJson("/api/v1/opname/$id/selisih")->json('data.barang.0.selisih.0.id');
        $kirim("opname/$id/alasan", ['baris' => [['id' => $selisih, 'alasan' => 'hilang']]]);
        $kirim("opname/$id/kirim");

        $this->kasirPusat();
        $this->jual($this->urea, '3')->assertCreated();
        $this->sebagai('admin');
        $kirim('persetujuan/'.Persetujuan::where('jenis', 'opname')->sole()->id.'/setujui');
        $this->assertSame('6.000', $this->stok($this->urea)); // 10 - 3 terjual - 1 hilang
    }
}
