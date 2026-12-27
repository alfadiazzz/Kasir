<?php

namespace Tests\Feature;

use App\Enums\JenisPerangkat;
use App\Models\BatchStok;
use App\Models\Impor;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Produk;
use App\Models\StokMinimum;
use App\Models\Supplier;
use App\Services\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\MengamatiPenomoran;
use Tests\TestCase;

class SuratJalanTest extends TestCase
{
    use MengamatiPenomoran;

    private Lokasi $pst;

    private Lokasi $ngw;

    private Produk $decis;

    private Produk $urea;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->pst = $this->pusat();
        $this->ngw = $this->cabang();
        $this->decis = $this->produk('Decis 25 EC 100 ml', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000], ['nama' => 'dus', 'faktor' => 12]]);
        $this->urea = $this->produk('Urea 50 kg', [['nama' => 'sak', 'faktor' => 1, 'harga_eceran' => 150000]], ['punya_kedaluwarsa' => false]);
        $dok = Impor::create(['jenis' => 'stok_awal', 'nama_file' => 'x.csv', 'pengguna_id' => $this->pengguna('owner')->id]);
        DB::transaction(function () use ($dok) {
            $s = app(StokService::class);
            $s->tambah($this->decis, $this->pst->id, '10', '2027-03-31', 'stok_awal', $dok);
            $s->tambah($this->decis, $this->pst->id, '30', '2027-09-30', 'stok_awal', $dok);
            $s->tambah($this->urea, $this->pst->id, '20', null, 'stok_awal', $dok);
        });
    }

    private function sebagai(string $peran, ?Lokasi $lokasi = null, ?JenisPerangkat $jenis = null): void
    {
        $this->app['auth']->forgetGuards();
        $this->masukSebagai($peran, $lokasi, $jenis);
    }

    private function kunci(): array
    {
        return ['Idempotency-Key' => (string) Str::uuid()];
    }

    private function stok(Produk $p, Lokasi $l, string $kondisi = 'baik'): string
    {
        return (string) BatchStok::where('produk_id', $p->id)->where('lokasi_id', $l->id)->where('kondisi', $kondisi)->sum('jumlah');
    }

    /** Admin membuat draf, staf pusat mengirim 15 botol Decis + 5 sak Urea. */
    private function dikirim(): int
    {
        $this->sebagai('admin');
        $id = $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->ngw->id, 'baris' => [
            ['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => '12'],
        ]])->assertCreated()->assertJsonPath('data.status', 'draf')->json('data.id');
        $this->sebagai('staf', $this->pst);
        $this->postJson("/api/v1/surat-jalan/{$id}/kirim", ['baris' => [
            ['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => '15'],
            ['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '5'],
        ]], $this->kunci())->assertOk()->assertJsonPath('data.status', 'dikirim');

        return $id;
    }

    private function terima(int $id, array $baris)
    {
        $this->sebagai('staf', $this->ngw, JenisPerangkat::Gudang);

        return $this->postJson("/api/v1/surat-jalan/{$id}/terima", ['baris' => $baris], $this->kunci());
    }

    public function test_kirim_memakai_fefo_dan_barang_dalam_perjalanan(): void
    {
        $id = $this->dikirim();
        $this->assertSame('25.000', $this->stok($this->decis, $this->pst));
        $r = $this->getJson("/api/v1/surat-jalan/{$id}")->assertOk();
        $this->assertSame('SJ-261218-001', $r->json('data.nomor'));
        $this->assertSame([['tgl_kedaluwarsa' => '2027-03-31', 'jumlah_dasar' => '10.000'], ['tgl_kedaluwarsa' => '2027-09-30', 'jumlah_dasar' => '5.000']], $r->json('data.baris.0.batch'));
        $this->assertSame('12.000', $r->json('data.baris.0.jumlah_rencana'));
        $this->getJson("/api/v1/stok?produk_id={$this->decis->id}")->assertJsonPath('dalam_perjalanan.0.jumlah', '15.000');
        $this->assertSame(['kirim'], MutasiStok::where('referensi_type', 'surat_jalan')->distinct()->pluck('jenis')->all());
    }

    public function test_baris_penomoran_surat_jalan_dibuat_di_luar_transaksi(): void
    {
        $this->sebagai('admin');
        $this->pastikanPenomoranDisiapkanDiLuarTransaksi(fn () => $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->ngw->id])
            ->assertCreated()->assertJsonPath('data.nomor', 'SJ-261218-001'));
    }

    public function test_terima_cocok_ed_mengikuti_pusat(): void
    {
        $id = $this->dikirim();
        $this->terima($id, [['produk_id' => $this->decis->id, 'baik' => '15'], ['produk_id' => $this->urea->id, 'baik' => '5']])
            ->assertOk()->assertJsonPath('data.status', 'diterima')->assertJsonPath('data.ada_selisih', false);
        $this->assertSame('15.000', $this->stok($this->decis, $this->ngw));
        $this->assertSame(['2027-03-31', '2027-09-30'], BatchStok::where('lokasi_id', $this->ngw->id)->where('produk_id', $this->decis->id)->orderBy('tgl_kedaluwarsa')->get()->map(fn ($b) => $b->tgl_kedaluwarsa->toDateString())->all());
        $this->terima($id, [])->assertStatus(422)->assertJsonPath('pesan', 'Surat jalan SJ-261218-001 sudah diterima.');
    }

    public function test_kurang_dan_rusak_wajib_alasan_rusak_tidak_bisa_dijual(): void
    {
        $id = $this->dikirim();
        $baris = [['produk_id' => $this->decis->id, 'baik' => '12', 'rusak' => '1'], ['produk_id' => $this->urea->id, 'baik' => '5']];
        $this->terima($id, $baris)->assertStatus(422)->assertJsonPath('pesan', 'Catat alasan selisih untuk Decis 25 EC 100 ml.');
        $baris[0]['alasan'] = '1 bocor, 2 tidak ada';
        $r = $this->terima($id, $baris)->assertOk()->assertJsonPath('data.ada_selisih', true);
        $this->assertSame('12.000', $this->stok($this->decis, $this->ngw));
        $this->assertSame('1.000', $this->stok($this->decis, $this->ngw, 'rusak'));
        $this->assertSame('-2.000', $r->json('data.baris.0.selisih_dasar'));
        // ED terdekat dianggap datang dulu (B4): 10 dari batch Maret, 2 baik + 1 rusak dari batch September.
        $this->assertSame('10.000', (string) BatchStok::where('lokasi_id', $this->ngw->id)->where('tgl_kedaluwarsa', '2027-03-31')->value('jumlah'));
        $this->assertSame('25.000', $this->stok($this->decis, $this->pst)); // yang hilang tidak kembali ke pusat
        // Admin menandai sudah dicek.
        $this->sebagai('admin');
        $this->getJson('/api/v1/surat-jalan?selisih=1')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/surat-jalan/{$id}/selisih-dicek")->assertOk()->assertJsonPath('data.selisih_dicek', true);
        $this->getJson('/api/v1/surat-jalan?selisih=1')->assertJsonCount(0, 'data');
    }

    public function test_lebih_mengurangi_stok_pusat_dan_barang_di_luar_surat_jalan(): void
    {
        $id = $this->dikirim();
        $this->terima($id, [
            ['produk_id' => $this->decis->id, 'baik' => '17', 'alasan' => 'Lebih 2'],
            ['produk_id' => $this->urea->id, 'baik' => '5'],
        ])->assertOk();
        $this->assertSame('17.000', $this->stok($this->decis, $this->ngw));
        $this->assertSame('23.000', $this->stok($this->decis, $this->pst));
        $this->assertSame('0.000', (string) MutasiStok::where('referensi_type', 'surat_jalan')->sum('jumlah'));
    }

    public function test_lebih_tanpa_stok_pusat_tetap_diterima(): void
    {
        $id = $this->dikirim();
        $this->terima($id, [['produk_id' => $this->urea->id, 'baik' => '25', 'alasan' => 'Lebih banyak'], ['produk_id' => $this->decis->id, 'baik' => '15']])->assertOk();
        $this->assertSame('25.000', $this->stok($this->urea, $this->ngw));
        $this->assertSame('0.000', $this->stok($this->urea, $this->pst));
    }

    public function test_stok_kurang_ditolak_dengan_nama_barang_dan_tidak_ada_perubahan(): void
    {
        $this->sebagai('staf', $this->pst);
        $id = $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->ngw->id])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/surat-jalan/{$id}/kirim", ['baris' => [
            ['satuan_produk_id' => $this->decis->satuan[1]->id, 'jumlah' => '5'],
            ['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '1'],
        ]], $this->kunci())->assertStatus(422)->assertJsonPath('pesan', 'Stok Decis 25 EC 100 ml tinggal 40 botol, diminta 60 botol.');
        $this->assertSame('40.000', $this->stok($this->decis, $this->pst));
        $this->assertSame('20.000', $this->stok($this->urea, $this->pst));
    }

    public function test_hanya_pda_lokasi_tujuan_yang_menerima(): void
    {
        $id = $this->dikirim();
        $this->sebagai('staf', $this->ngw); // komputer kasir
        $this->postJson("/api/v1/surat-jalan/{$id}/terima", ['baris' => []], $this->kunci())->assertForbidden();
        $this->sebagai('staf', $this->cabang('MDN', 'Cabang Madiun'), JenisPerangkat::Gudang);
        $this->postJson("/api/v1/surat-jalan/{$id}/terima", ['baris' => []], $this->kunci())->assertForbidden();
        $this->getJson("/api/v1/surat-jalan/{$id}")->assertForbidden();
    }

    public function test_kirim_balik_dari_cabang_ke_pusat(): void
    {
        $id = $this->dikirim();
        $this->terima($id, [['produk_id' => $this->decis->id, 'baik' => '15'], ['produk_id' => $this->urea->id, 'baik' => '5']])->assertOk();
        // Draf kembali dari PDA cabang: tujuan otomatis pusat.
        $kb = $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->cabang('MDN', 'Cabang Madiun')->id])->assertCreated();
        $this->assertSame(['kembali', $this->pst->id], [$kb->json('data.arah'), $kb->json('data.tujuan.id')]);
        $this->postJson("/api/v1/surat-jalan/{$kb->json('data.id')}/kirim", ['baris' => [['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => '3']]], $this->kunci())->assertOk();
        $this->assertSame('2027-03-31', BatchStok::find(MutasiStok::where('referensi_id', $kb->json('data.id'))->where('referensi_type', 'surat_jalan')->value('batch_id'))->tgl_kedaluwarsa->toDateString());
        $this->sebagai('staf', $this->pst);
        $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.retur_masuk', 1);
        $this->postJson("/api/v1/surat-jalan/{$kb->json('data.id')}/terima", ['baris' => [['produk_id' => $this->decis->id, 'baik' => '3']]], $this->kunci())->assertOk();
        $this->assertSame('28.000', $this->stok($this->decis, $this->pst));
    }

    public function test_draf_bisa_diubah_dan_dibatalkan_tapi_tidak_setelah_dikirim(): void
    {
        $this->sebagai('admin');
        $id = $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->ngw->id])->json('data.id');
        $this->patchJson("/api/v1/surat-jalan/{$id}", ['baris' => [['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '2']]])->assertOk()->assertJsonCount(1, 'data.baris');
        $this->postJson("/api/v1/surat-jalan/{$id}/batal")->assertOk()->assertJsonPath('data.status', 'batal');
        $id2 = $this->dikirim();
        $this->sebagai('admin');
        $this->postJson("/api/v1/surat-jalan/{$id2}/batal")->assertStatus(422);
        $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->pst->id])->assertStatus(422);
    }

    public function test_permintaan_cabang_diproses_jadi_draf_dan_selesai_saat_diterima(): void
    {
        $this->sebagai('staf', $this->ngw, JenisPerangkat::Gudang);
        $pid = $this->postJson('/api/v1/permintaan-barang', ['baris' => [['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '4']]], $this->kunci())
            ->assertCreated()->assertJsonPath('data.status', 'disetujui')->json('data.id'); // Toko Pusat belum aktif: langsung ke gudang
        $this->sebagai('staf', $this->pst);
        $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.permintaan_menunggu', 1);
        $sj = $this->postJson("/api/v1/permintaan-barang/{$pid}/proses")->assertCreated();
        $this->assertSame([$this->ngw->id, '4.000'], [$sj->json('data.tujuan.id'), $sj->json('data.baris.0.jumlah_rencana')]);
        $this->postJson("/api/v1/permintaan-barang/{$pid}/tolak", ['alasan' => 'Stok habis'])->assertStatus(422);
        $this->postJson("/api/v1/surat-jalan/{$sj->json('data.id')}/kirim", ['baris' => [['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '4']]], $this->kunci())->assertOk();
        $this->terima($sj->json('data.id'), [['produk_id' => $this->urea->id, 'baik' => '4']])->assertOk();
        $this->getJson('/api/v1/permintaan-barang')->assertJsonPath('data.0.status', 'selesai');
    }

    public function test_hampir_ed_dan_stok_menipis(): void
    {
        $this->sebagai('owner');
        $this->putJson('/api/v1/stok-minimum', ['lokasi_id' => $this->pst->id, 'produk_id' => $this->urea->id, 'jumlah_dasar' => '25'])->assertOk();
        $this->putJson('/api/v1/stok-minimum', ['lokasi_id' => $this->pst->id, 'produk_id' => $this->decis->id, 'jumlah_dasar' => '5'])->assertOk();
        $this->getJson("/api/v1/stok/menipis?lokasi={$this->pst->id}")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nama', 'Urea 50 kg')->assertJsonPath('data.0.status', 'menipis');
        $this->putJson('/api/v1/stok-minimum', ['lokasi_id' => $this->pst->id, 'produk_id' => $this->urea->id, 'jumlah_dasar' => '0'])->assertOk();
        $this->assertSame(1, StokMinimum::count());

        Carbon::setTestNow('2027-01-15 09:00:00'); // batch Maret 2027 masuk ≤ 90 hari
        $this->sebagai('staf', $this->pst);
        $r = $this->getJson('/api/v1/stok/hampir-ed')->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(['2027-03-31', 'hampir', 75], [$r->json('data.0.tgl_kedaluwarsa'), $r->json('data.0.status'), $r->json('data.0.sisa_hari')]);
        $this->getJson('/api/v1/stok/ringkasan-gudang')->assertJsonPath('data.hampir_ed', 1);
    }

    public function test_batal_barang_masuk_ditolak_bila_sudah_terkirim(): void
    {
        $this->sebagai('staf', $this->pst);
        $s = Supplier::create(['nama' => 'PT A']);
        $pid = $this->postJson('/api/v1/penerimaan', ['supplier_id' => $s->id, 'no_faktur' => 'X1', 'baris' => [
            ['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '5'],
        ]], $this->kunci())->assertCreated()->json('data.id');
        $id = $this->postJson('/api/v1/surat-jalan', ['tujuan_lokasi_id' => $this->ngw->id])->json('data.id');
        $this->postJson("/api/v1/surat-jalan/{$id}/kirim", ['baris' => [['satuan_produk_id' => $this->urea->satuan[0]->id, 'jumlah' => '22']]], $this->kunci())->assertOk();
        $this->sebagai('admin');
        $this->postJson("/api/v1/penerimaan/{$pid}/batalkan", ['alasan' => 'x'])->assertStatus(422)
            ->assertJsonPath('pesan', 'Urea 50 kg dari barang masuk ini sudah terjual atau terkirim, jadi tidak bisa dibatalkan. Koreksi lewat stok opname.');
        $this->assertSame('selesai', Penerimaan::find($pid)->status);
    }
}
