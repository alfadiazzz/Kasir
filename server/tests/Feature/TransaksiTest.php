<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\HargaCabang;
use App\Models\KunciIdempotensi;
use App\Models\Impor;
use App\Models\LogAktivitas;
use App\Models\MutasiStok;
use App\Models\Pelanggan;
use App\Models\Penomoran;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\Produk;
use App\Models\Rekening;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Models\TransaksiBaris;
use App\Services\Penomoran as Nomor;
use App\Services\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\MengamatiPenomoran;
use Tests\TestCase;

class TransaksiTest extends TestCase
{
    use MengamatiPenomoran;

    private $ngw;

    private Perangkat $kasir;

    private Produk $decis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ngw = $this->cabang();
        $this->masukSebagai('staf', $this->ngw);
        $this->kasir = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
        $this->buka();
        $this->decis = $this->produk('Decis 25 EC 100 ml', [
            ['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000, 'harga_langganan' => 36500],
            ['nama' => 'dus', 'faktor' => 12, 'harga_eceran' => 432000],
        ]);
        $this->stok($this->decis, '24', '2027-06-30');
    }

    private function buka(): SesiKas
    {
        return SesiKas::create([
            'lokasi_id' => $this->ngw->id, 'perangkat_id' => $this->kasir->id, 'tanggal' => today(),
            'dibuka_oleh' => $this->pengguna('staf', $this->ngw)->id, 'dibuka_pada' => now(), 'modal_awal' => 0, 'status' => 'buka',
        ]);
    }

    private function stok(Produk $p, string $jumlah, ?string $ed): void
    {
        $dok = Impor::firstOrCreate(['jenis' => 'stok_awal', 'nama_file' => 'x.csv'], ['pengguna_id' => $this->pengguna('owner')->id]);
        DB::transaction(fn () => app(StokService::class)->tambah($p, $this->ngw->id, $jumlah, $ed, 'stok_awal', $dok));
    }

    private function dasar(Produk $p): string
    {
        return app(StokService::class)->tersedia($p, $this->ngw->id);
    }

    private function baris(Produk $p, string $jumlah, ?int $harga = null, int $satuan = 0): array
    {
        $s = $p->satuan[$satuan];

        return ['satuan_produk_id' => $s->id, 'jumlah' => $jumlah, 'harga_satuan' => $harga ?? $s->harga_eceran];
    }

    private function kirim(array $baris, array $bayar, ?int $pelanggan = null, ?string $kunci = null)
    {
        return $this->postJson('/api/v1/transaksi', ['pelanggan_id' => $pelanggan, 'baris' => $baris, 'pembayaran' => $bayar], ['Idempotency-Key' => $kunci ?? (string) Str::uuid()]);
    }

    private function tunai(int $diterima): array
    {
        return [['metode' => 'tunai', 'uang_diterima' => $diterima]];
    }

    private function rekening(bool $aktif = true): Rekening
    {
        return Rekening::create(['bank' => 'BCA', 'nomor' => '123', 'atas_nama' => 'Tani 99', 'aktif' => $aktif]);
    }

    public function test_penjualan_tunai_menyimpan_transaksi_mengurangi_stok_dan_mencatat_mutasi(): void
    {
        $r = $this->kirim([$this->baris($this->decis, '2')], $this->tunai(100000))->assertCreated();
        $r->assertJsonPath('data.total', 76000)->assertJsonPath('data.dibayar', 100000)->assertJsonPath('data.kembalian', 24000)
            ->assertJsonPath('data.status', 'selesai')->assertJsonPath('data.baris.0.subtotal', 76000)->assertJsonPath('data.baris.0.nama_satuan', 'botol');
        $this->assertSame('T99-NGW-'.today()->format('ymd').'-001', $r->json('data.nomor'));
        $this->assertSame('22.000', $this->dasar($this->decis));

        $t = Transaksi::sole();
        $m = MutasiStok::where('jenis', 'penjualan')->sole();
        $this->assertSame('-2.000', $m->jumlah);
        $this->assertSame('transaksi', $m->referensi_type);
        $this->assertSame($t->id, $m->referensi_id);
        $p = $t->pembayaran->sole();
        $this->assertSame([76000, 100000], [$p->jumlah, $p->uang_diterima]);
        $this->assertTrue(LogAktivitas::where('aksi', 'transaksi.dibuat')->exists());
        $r->assertJsonPath('data.stok_terbaru.0.produk_id', $this->decis->id)->assertJsonPath('data.stok_terbaru.0.tersedia', '22.000');
    }

    public function test_nomor_urut_per_cabang_per_hari_tanpa_loncat_walau_transaksi_gagal(): void
    {
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated()->assertJsonPath('data.nomor', 'T99-NGW-'.today()->format('ymd').'-001');
        $this->kirim([$this->baris($this->decis, '999')], $this->tunai(999999999))->assertStatus(422); // stok kurang, tidak memakai nomor
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated()->assertJsonPath('data.nomor', 'T99-NGW-'.today()->format('ymd').'-002');
        $this->assertSame(2, Penomoran::sole()->terakhir);
    }

    public function test_penomoran_terpisah_per_lokasi_jenis_dan_tanggal(): void
    {
        $n = app(Nomor::class);
        $lain = $this->cabang('SNE', 'Cabang Sine');
        $hari = Carbon::parse('2026-12-17');
        $this->assertSame([1, 2], [$n->berikut($this->ngw->id, 'transaksi', $hari), $n->berikut($this->ngw->id, 'transaksi', $hari)]);
        $this->assertSame(1, $n->berikut($lain->id, 'transaksi', $hari));
        $this->assertSame(1, $n->berikut($this->ngw->id, 'transaksi', $hari->copy()->addDay()));
        $this->assertSame(1, $n->berikut($this->ngw->id, 'lain', $hari));
    }

    /**
     * K-318: baris penomoran hari itu dibuat dengan INSERT IGNORE SEBELUM transaksi database dibuka.
     * Kalau dibuat di dalam transaksi (SELECT ... FOR UPDATE lalu INSERT), transaksi pertama hari itu
     * yang datang bersamaan bisa deadlock (uji paralel 17 Des 2026: 33 dari 102 gagal 500).
     */
    public function test_baris_penomoran_dibuat_di_luar_transaksi_database(): void
    {
        $this->pastikanPenomoranDisiapkanDiLuarTransaksi(function () {
            $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated();
            $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated()
                ->assertJsonPath('data.nomor', 'T99-NGW-'.today()->format('ymd').'-002');
        }, 2);
        $this->assertSame(2, Penomoran::sole()->terakhir);
    }

    public function test_siapkan_penomoran_aman_diulang_dan_tidak_mengubah_nomor_terakhir(): void
    {
        $n = app(Nomor::class);
        $hari = Carbon::parse('2026-12-17');
        $n->siapkan($this->ngw->id, 'transaksi', $hari);
        $n->siapkan($this->ngw->id, 'transaksi', $hari);
        $this->assertSame(1, $n->berikut($this->ngw->id, 'transaksi', $hari));
        $n->siapkan($this->ngw->id, 'transaksi', $hari);
        $this->assertSame(2, $n->berikut($this->ngw->id, 'transaksi', $hari));
        $this->assertSame(1, Penomoran::count());
    }

    /** K-319: 409 "sedang diproses" membawa data.kode supaya aplikasi Kasir menunggu, bukan menolak penjualan. */
    public function test_kunci_yang_masih_diproses_dijawab_409_dengan_kode_sedang_diproses(): void
    {
        $kunci = (string) Str::uuid();
        $b = [$this->baris($this->decis, '1')];
        $this->kirim($b, $this->tunai(38000), null, $kunci)->assertCreated();
        // Tiru request pertama yang belum selesai: catatan kunci ada tetapi responsnya belum tersimpan.
        KunciIdempotensi::where('kunci', $kunci)->update(['status_respons' => null, 'isi_respons' => null]);

        $this->kirim($b, $this->tunai(38000), null, $kunci)->assertStatus(409)
            ->assertJsonPath('pesan', 'Permintaan yang sama sedang diproses. Tunggu sebentar.')
            ->assertJsonPath('data.kode', 'sedang_diproses');
        $this->assertSame(1, Transaksi::count());

        // Isi berbeda dengan kunci yang sama: kode lain, tetap ditolak.
        $this->kirim([$this->baris($this->decis, '2')], $this->tunai(76000), null, $kunci)->assertStatus(409)
            ->assertJsonPath('data.kode', 'kunci_dipakai');
    }

    public function test_harga_mengikuti_tingkat_pelanggan_dan_tingkat_kosong_memakai_eceran(): void
    {
        $langganan = Pelanggan::create(['nama' => 'Pak Budi', 'tingkat' => 'langganan']);
        $this->kirim([$this->baris($this->decis, '1', 36500)], $this->tunai(40000), $langganan->id)->assertCreated()
            ->assertJsonPath('data.tingkat', 'langganan')->assertJsonPath('data.pelanggan.nama', 'Pak Budi')->assertJsonPath('data.baris.0.harga_satuan', 36500);
        // dus tidak punya harga langganan -> pakai harga eceran dus
        $this->kirim([$this->baris($this->decis, '1', 432000, 1)], $this->tunai(432000), $langganan->id)->assertCreated()->assertJsonPath('data.baris.0.harga_satuan', 432000);
    }

    public function test_harga_cabang_menang_dan_sumbernya_tercatat(): void
    {
        $setuju = Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $this->ngw->id, 'diminta_oleh' => $this->pengguna('staf', $this->ngw)->id, 'data' => [], 'status' => 'disetujui']);
        HargaCabang::create(['satuan_produk_id' => $this->decis->satuan[0]->id, 'lokasi_id' => $this->ngw->id, 'tingkat' => 'eceran', 'harga' => 36000, 'berlaku_mulai' => now()->subDay(), 'persetujuan_id' => $setuju->id]);
        $this->kirim([$this->baris($this->decis, '1', 36000)], $this->tunai(36000))->assertCreated();
        $this->assertSame('cabang', TransaksiBaris::sole()->sumber_harga);
    }

    public function test_harga_dari_aplikasi_berbeda_dengan_server_ditolak_409_berisi_harga_terbaru(): void
    {
        $this->kirim([$this->baris($this->decis, '1', 37000)], $this->tunai(50000))->assertStatus(409)
            ->assertJsonPath('pesan', 'Harga berubah. Keranjang diperbarui, periksa lagi sebelum membayar.')
            ->assertJsonPath('data.harga.0.satuan_produk_id', $this->decis->satuan[0]->id)->assertJsonPath('data.harga.0.harga_satuan', 38000)
            ->assertJsonMissingPath('data.kode'); // beda dengan 409 "sedang diproses" (K-319): yang ini memang ditolak
        $this->assertSame(0, Transaksi::count());
        $this->assertSame('24.000', $this->dasar($this->decis));
    }

    public function test_satuan_tanpa_harga_atau_produk_draft_ditolak(): void
    {
        $tanpa = $this->produk('Tanpa Harga', [['nama' => 'pcs', 'faktor' => 1]]);
        $draft = $this->produk('Produk Draft', [['nama' => 'pcs', 'faktor' => 1, 'harga_eceran' => 5000]], ['status' => 'draft']);
        $this->kirim([['satuan_produk_id' => $tanpa->satuan[0]->id, 'jumlah' => '1', 'harga_satuan' => 1]], $this->tunai(1))->assertStatus(422)
            ->assertJsonPath('pesan', 'Tanpa Harga (pcs) belum punya harga jual.');
        $this->kirim([['satuan_produk_id' => $draft->satuan[0]->id, 'jumlah' => '1', 'harga_satuan' => 5000]], $this->tunai(5000))->assertStatus(422)
            ->assertJsonPath('pesan', 'Produk Draft (pcs) belum punya harga jual.');
    }

    public function test_stok_kurang_menyebut_semua_barang_yang_kurang_sekaligus(): void
    {
        $gramoxone = $this->produk('Gramoxone 1 L', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 90000]]);
        $this->stok($gramoxone, '1', '2027-06-30');
        $r = $this->kirim([$this->baris($gramoxone, '2'), $this->baris($this->decis, '30')], $this->tunai(9999999))->assertStatus(422);
        $this->assertStringContainsString('Stok Gramoxone 1 L tinggal 1 botol, keranjang berisi 2.', $r->json('pesan'));
        $this->assertStringContainsString('Stok Decis 25 EC 100 ml tinggal 24 botol, keranjang berisi 30.', $r->json('pesan'));
        $this->assertCount(2, $r->json('data.kurang'));
        $this->assertSame(0, MutasiStok::where('jenis', 'penjualan')->count());
    }

    public function test_dua_baris_produk_sama_dengan_satuan_berbeda_dihitung_bersama(): void
    {
        // 3 botol + 1 dus (12) = 15 > 14
        DB::table('batch_stok')->update(['jumlah' => 14]);
        $this->kirim([$this->baris($this->decis, '3'), $this->baris($this->decis, '1', null, 1)], $this->tunai(9999999))->assertStatus(422)
            ->assertJsonPath('data.kurang.0.diminta', '15.000');
        DB::table('batch_stok')->update(['jumlah' => 15]);
        $this->kirim([$this->baris($this->decis, '3'), $this->baris($this->decis, '1', null, 1)], $this->tunai(546000))->assertCreated()->assertJsonPath('data.total', 3 * 38000 + 432000);
        $this->assertSame('0.000', $this->dasar($this->decis));
    }

    public function test_curah_desimal_dan_pembulatan_rupiah_setengah_ke_atas(): void
    {
        $kg = $this->produk('Urea Curah', [['nama' => 'kg', 'faktor' => 1, 'harga_eceran' => 7500]], ['dijual_curah' => true, 'punya_kedaluwarsa' => false]);
        $this->stok($kg, '100', null);
        $this->kirim([$this->baris($kg, '2.5')], $this->tunai(20000))->assertCreated()->assertJsonPath('data.baris.0.subtotal', 18750);
        $mahal = $this->produk('Pupuk X', [['nama' => 'kg', 'faktor' => 1, 'harga_eceran' => 4333]], ['dijual_curah' => true, 'punya_kedaluwarsa' => false]);
        $this->stok($mahal, '10', null);
        $this->kirim([$this->baris($mahal, '1.5')], $this->tunai(7000))->assertCreated()->assertJsonPath('data.total', 6500); // 6499,5 -> 6500
    }

    public function test_produk_bukan_curah_wajib_jumlah_bulat_dan_jumlah_positif(): void
    {
        $this->kirim([$this->baris($this->decis, '1.5')], $this->tunai(99999))->assertStatus(422)->assertJsonPath('pesan', 'Decis 25 EC 100 ml tidak dijual curah, jumlah harus bilangan bulat.');
        $this->kirim([$this->baris($this->decis, '0')], $this->tunai(1))->assertStatus(422);
        $this->kirim([$this->baris($this->decis, '-1')], $this->tunai(1))->assertStatus(422);
        $this->kirim([], $this->tunai(1))->assertStatus(422);
    }

    public function test_fefo_dan_batch_yang_diambil_tercatat_per_baris(): void
    {
        BatchStok::query()->update(['jumlah' => 0]);
        $this->stok($this->decis, '10', '2027-06-30');
        $this->stok($this->decis, '3', '2027-01-31');
        $this->kirim([$this->baris($this->decis, '5')], $this->tunai(190000))->assertCreated();
        $per = DB::table('transaksi_baris_batch')->join('batch_stok', 'batch_stok.id', '=', 'transaksi_baris_batch.batch_id')
            ->orderBy('batch_stok.tgl_kedaluwarsa')->get(['batch_stok.tgl_kedaluwarsa as ed', 'transaksi_baris_batch.jumlah_dasar as jumlah']);
        $this->assertSame([['2027-01-31', '3.000'], ['2027-06-30', '2.000']], $per->map(fn ($x) => [$x->ed, $x->jumlah])->all());
    }

    public function test_hpp_dipotret_di_baris_tapi_tidak_ikut_respons(): void
    {
        $this->decis->update(['hpp_rata' => '25000']);
        $r = $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated();
        $this->assertSame('25000.0000', DB::table('transaksi_baris')->value('hpp_dasar'));
        $this->assertStringNotContainsString('hpp', json_encode($r->json()));
    }

    public function test_pembayaran_transfer_wajib_rekening_aktif_dan_terkonfirmasi(): void
    {
        $rek = $this->rekening();
        $b = [$this->baris($this->decis, '2')];
        $this->kirim($b, [['metode' => 'transfer', 'jumlah' => 76000, 'rekening_id' => $rek->id, 'dikonfirmasi' => false]])->assertStatus(422)
            ->assertJsonPath('pesan', 'Konfirmasi dulu bahwa dana transfer sudah masuk.');
        $this->kirim($b, [['metode' => 'transfer', 'jumlah' => 76000, 'rekening_id' => $this->rekening(false)->id, 'dikonfirmasi' => true]])->assertStatus(422)
            ->assertJsonPath('pesan', 'Rekening tujuan transfer tidak aktif.');
        $this->kirim($b, [['metode' => 'transfer', 'jumlah' => 76000, 'dikonfirmasi' => true]])->assertStatus(422);
        $this->assertSame(0, Transaksi::count());
        $this->kirim($b, [['metode' => 'transfer', 'jumlah' => 76000, 'rekening_id' => $rek->id, 'dikonfirmasi' => true, 'referensi' => 'TRX123']])->assertCreated()
            ->assertJsonPath('data.kembalian', 0)->assertJsonPath('data.dibayar', 76000);
    }

    public function test_transfer_tidak_boleh_melebihi_total_dan_harus_menutup_kalau_tanpa_tunai(): void
    {
        $rek = $this->rekening();
        $b = [$this->baris($this->decis, '2')];
        $this->kirim($b, [['metode' => 'transfer', 'jumlah' => 80000, 'rekening_id' => $rek->id, 'dikonfirmasi' => true]])->assertStatus(422)->assertJsonPath('pesan', 'Jumlah transfer melebihi total belanja.');
        $this->kirim($b, [['metode' => 'transfer', 'jumlah' => 50000, 'rekening_id' => $rek->id, 'dikonfirmasi' => true]])->assertStatus(422)->assertJsonPath('pesan', 'Pembayaran belum menutup total belanja.');
        $this->kirim($b, [])->assertStatus(422);
    }

    public function test_pembayaran_campuran_tunai_menutup_sisa_dan_kembalian_hanya_dari_tunai(): void
    {
        $rek = $this->rekening();
        $r = $this->kirim([$this->baris($this->decis, '2')], [
            ['metode' => 'transfer', 'jumlah' => 50000, 'rekening_id' => $rek->id, 'dikonfirmasi' => true],
            ['metode' => 'tunai', 'uang_diterima' => 30000],
        ])->assertCreated();
        $r->assertJsonPath('data.kembalian', 4000)->assertJsonPath('data.dibayar', 80000);
        $this->assertEqualsCanonicalizing([['tunai', 26000], ['transfer', 50000]], Transaksi::sole()->pembayaran->map(fn ($p) => [$p->metode, $p->jumlah])->all());
    }

    public function test_tunai_kurang_ditolak(): void
    {
        $this->kirim([$this->baris($this->decis, '2')], $this->tunai(70000))->assertStatus(422)->assertJsonPath('pesan', 'Uang tunai kurang Rp6.000.');
    }

    public function test_tunai_tidak_perlu_kalau_transfer_sudah_menutup(): void
    {
        $rek = $this->rekening();
        $this->kirim([$this->baris($this->decis, '2')], [
            ['metode' => 'transfer', 'jumlah' => 76000, 'rekening_id' => $rek->id, 'dikonfirmasi' => true],
            ['metode' => 'tunai', 'uang_diterima' => 5000],
        ])->assertStatus(422)->assertJsonPath('pesan', 'Pembayaran tunai tidak diperlukan, transfer sudah menutup total.');
    }

    public function test_kirim_ulang_dengan_kunci_sama_hanya_mencatat_sekali(): void
    {
        $kunci = (string) Str::uuid();
        $b = [$this->baris($this->decis, '1')];
        $a = $this->kirim($b, $this->tunai(38000), null, $kunci)->assertCreated();
        $ulang = $this->kirim($b, $this->tunai(38000), null, $kunci)->assertCreated();
        $this->assertSame($a->json('data.nomor'), $ulang->json('data.nomor'));
        $this->assertSame(1, Transaksi::count());
        $this->assertSame('23.000', $this->dasar($this->decis));
        $this->postJson('/api/v1/transaksi', ['baris' => $b, 'pembayaran' => $this->tunai(38000)])->assertStatus(400);
    }

    public function test_kas_belum_dibuka_menolak_transaksi(): void
    {
        SesiKas::query()->delete();
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertStatus(422)->assertJsonPath('pesan', 'Buka kas dulu sebelum menjual.');
    }

    public function test_kas_yang_sudah_ditutup_menolak_transaksi(): void
    {
        SesiKas::query()->update(['status' => 'tutup']);
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertStatus(422)->assertJsonPath('pesan', 'Buka kas dulu sebelum menjual.');
    }

    public function test_pelanggan_nonaktif_ditolak_dan_umum_tanpa_pelanggan(): void
    {
        $lama = Pelanggan::create(['nama' => 'Lama', 'aktif' => false]);
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000), $lama->id)->assertStatus(422)->assertJsonPath('pesan', 'Pelanggan ini sudah tidak aktif.');
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated()->assertJsonPath('data.pelanggan', null)->assertJsonPath('data.tingkat', 'eceran');
        $this->assertNull(Transaksi::sole()->pelanggan_id);
    }

    public function test_galat_di_tengah_menggagalkan_semuanya(): void
    {
        $lain = $this->produk('Barang B', [['nama' => 'pcs', 'faktor' => 1, 'harga_eceran' => 1000]]);
        // Barang B tanpa stok: baris kedua gagal setelah baris pertama valid
        $this->kirim([$this->baris($this->decis, '1'), $this->baris($lain, '1')], $this->tunai(99999))->assertStatus(422);
        $this->assertSame(0, Transaksi::count());
        // Baris nomor hari ini sudah dibuat di luar transaksi (K-318), tetapi nomornya tidak terpakai.
        $this->assertSame(0, (int) Penomoran::sum('terakhir'));
        $this->assertSame('24.000', $this->dasar($this->decis));
        $this->assertSame(0, MutasiStok::where('jenis', 'penjualan')->count());
    }

    public function test_transaksi_tidak_bisa_diubah_atau_dihapus(): void
    {
        $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated();
        $t = Transaksi::sole();
        $this->expectException(\LogicException::class);
        $t->update(['total' => 1]);
    }

    public function test_detail_daftar_dan_cetak_ulang(): void
    {
        $id = $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated()->json('data.id');
        $this->getJson("/api/v1/transaksi/$id")->assertOk()->assertJsonPath('data.baris.0.nama_produk', 'Decis 25 EC 100 ml')->assertJsonPath('data.kasir.id', Transaksi::sole()->kasir_id);
        $this->assertCount(1, $this->getJson('/api/v1/transaksi?tanggal='.today()->toDateString())->assertOk()->json('data'));
        $this->postJson("/api/v1/transaksi/$id/cetak-ulang")->assertOk()->assertJsonPath('data.cetak_ulang', 1);
        $this->postJson("/api/v1/transaksi/$id/cetak-ulang")->assertJsonPath('data.cetak_ulang', 2);
        $this->assertTrue(LogAktivitas::where('aksi', 'transaksi.cetak_ulang')->exists());
    }

    public function test_staf_cabang_lain_tidak_bisa_membaca_dan_owner_bisa(): void
    {
        $id = $this->kirim([$this->baris($this->decis, '1')], $this->tunai(38000))->assertCreated()->json('data.id');
        $this->masukSebagai('staf', $this->cabang('SNE', 'Cabang Sine'));
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/transaksi/$id")->assertStatus(403);
        $this->assertCount(0, $this->getJson('/api/v1/transaksi?tanggal='.today()->toDateString())->json('data'));
        $this->masukSebagai('owner');
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/transaksi/$id")->assertOk();
        $this->postJson('/api/v1/transaksi', [], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(403);
    }
}
