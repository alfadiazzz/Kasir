<?php

namespace Tests\Feature;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Models\BatchStok;
use App\Models\HargaCabang;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\Perangkat;
use App\Models\PermintaanBarang;
use App\Models\Persetujuan;
use App\Models\PesananOnline;
use App\Models\Produk;
use App\Models\Rekening;
use App\Services\Online\KatalogOnlineService;
use App\Services\Online\PesananOnlineService;
use App\Services\PerangkatService;
use App\Services\StokService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Toko Online: K-801 sampai K-807. */
class TokoOnlineTest extends TestCase
{
    private Produk $decis;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Rekening::create(['bank' => 'BRI', 'nomor' => '1234567890', 'atas_nama' => 'Tani 99']);
        $this->decis = $this->produk('Decis 25 EC 100 ml', [
            ['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000, 'harga_langganan' => 36500], ['nama' => 'dus', 'faktor' => 40, 'harga_eceran' => 1480000],
        ], ['merek' => 'Bayer']);
        $this->stok($this->decis, '10', '2028-01-31');
    }

    private function stok(Produk $p, string $jumlah, ?string $ed): void
    {
        DB::transaction(fn () => app(StokService::class)->tambah($p, $this->pusat()->id, $jumlah, $ed, 'stok_awal', $this->pusat()));
    }

    private function sisa(?Produk $p = null): string
    {
        return app(StokService::class)->tersedia($p ?? $this->decis, $this->pusat()->id);
    }

    private function isiForm(array $ubah = []): array
    {
        return $ubah + [
            'nama' => 'Pak Darmo', 'hp' => '+62 812-3456-7890', 'alamat' => 'Dusun Krajan RT 02', 'kabupaten' => 'Magetan', 'kecamatan' => 'Kawedanan', 'kode_pos' => '63382',
            'pengiriman' => 'reguler', 'metode' => 'transfer', 'kunci' => (string) Str::uuid(), 'subtotal' => 76000, 'ongkir' => ['reguler' => 18000, 'kargo' => 35000],
        ];
    }

    private function masukkan(int $jumlah = 2, int $satuan = 0): void
    {
        $this->post('/keranjang', ['satuan_id' => $this->decis->satuan[$satuan]->id, 'jumlah' => $jumlah])->assertRedirect();
    }

    private function pesan(array $ubah = [], int $jumlah = 2): PesananOnline
    {
        $this->masukkan($jumlah);
        $this->post('/checkout', $this->isiForm($ubah + ['subtotal' => 38000 * $jumlah]))->assertSessionHasNoErrors()->assertRedirect();

        return PesananOnline::latest('id')->firstOrFail();
    }

    private function masukStaf(string $peran = 'staf', ?Lokasi $lokasi = null): void
    {
        $lokasi = $peran === 'staf' ? ($lokasi ?? $this->pusat()) : null;
        $jenis = $peran === 'staf' ? JenisPerangkat::Gudang : JenisPerangkat::Manajemen;
        [, $kode] = app(PerangkatService::class)->buat('Browser', $jenis, $lokasi?->id, null);
        $kue = $this->post('/staf/daftarkan', ['kode' => $kode])->assertRedirect('/staf/masuk')->getCookie('perangkat_staf');
        $this->withCookie('perangkat_staf', $kue->getValue());
        $this->post('/staf/masuk', ['pin' => $this->pengguna($peran, $lokasi)->pinPolos]);
    }

    public function test_halaman_toko_tampil_dan_saringan_bisa_digabung(): void
    {
        $urea = $this->produk('Urea Non-Subsidi', [['nama' => 'kg', 'faktor' => 1, 'harga_eceran' => 9000], ['nama' => 'sak', 'faktor' => 50, 'harga_eceran' => 425000]],
            ['kategori_id' => $this->kategori('Pupuk')->id, 'dijual_curah' => true, 'merek' => 'Pupuk Indonesia']);
        $this->stok($urea, '100', '2028-01-31');
        $this->produk('Belum Ada Harga', [['nama' => 'botol', 'faktor' => 1]]);
        $this->produk('Disembunyikan', [], ['dijual_online' => false]);

        $this->get('/')->assertOk()->assertSee('Urea Non-Subsidi 1 kg')->assertSee('Rp9.000')->assertDontSee('Belum Ada Harga')->assertDontSee('Disembunyikan');
        $this->get('/produk?kategori[]=Pupuk&harga[]=bawah&tersedia=1&urut=murah')->assertOk()->assertSee('1 produk')->assertSee('Urea')->assertDontSee('Decis');
        $this->get('/produk?kategori[]=Pupuk&merek[]=Bayer')->assertOk()->assertSee('Tidak ada barang yang cocok');
        $this->get('/produk?cari=bayer decis')->assertOk()->assertSee('Decis 25 EC 100 ml');
        $this->get('/produk?cari=<script>')->assertOk()->assertSee('tidak ditemukan')->assertDontSee('<script>”', false);
        $this->get("/produk/{$urea->id}")->assertOk()->assertDontSee('425.000'); // sak tidak dijual online
        $this->get("/produk/{$this->decis->id}")->assertOk()->assertSee('Dus isi 40 botol')->assertDontSee('36.500');
        $this->get('/bantuan')->assertOk()->assertDontSee('Retur');
        $this->get('/lacak')->assertOk();
        $this->get('/keranjang')->assertOk()->assertSee('Keranjang masih kosong');
        $this->get('/checkout')->assertRedirect('/keranjang');
    }

    public function test_galat_web_berbentuk_halaman_dan_api_tetap_json(): void
    {
        $this->get('/produk/999999')->assertNotFound()->assertSee('Halaman tidak ditemukan');
        $this->getJson('/api/v1/tidak-ada')->assertNotFound()->assertJson(['pesan' => 'Data tidak ditemukan.']);
        $this->get('/api/v1/tidak-ada')->assertNotFound()->assertJson(['pesan' => 'Data tidak ditemukan.']);
    }

    public function test_pesanan_transfer_mengurangi_stok_pusat_dan_memakai_harga_server(): void
    {
        $kunci = (string) Str::uuid();
        $p = $this->pesan(['kunci' => $kunci, 'total' => 1, 'status' => 'selesai']); // isian tambahan diabaikan

        $this->assertSame(['menunggu_bayar', 76000, 18000, 94000, '081234567890'], [$p->status, $p->subtotal, $p->ongkir, $p->total, $p->hp]);
        $this->assertMatchesRegularExpression('/^T99-\d{6}-0001$/', $p->nomor);
        $this->assertSame('8.000', $this->sisa());
        $m = MutasiStok::where('referensi_type', 'pesanan_online')->sole();
        $this->assertSame(['penjualan', '-2.000', $p->id], [$m->jenis, $m->jumlah, $m->referensi_id]);
        $this->get("/pesanan/{$p->token}/bayar")->assertOk()->assertSee('Rp94.000')->assertSee('1234567890');

        // Tombol tertekan dua kali: pesanan yang sama, stok tidak berkurang lagi.
        $this->post('/checkout', $this->isiForm(['kunci' => $kunci]))->assertRedirect("/pesanan/{$p->token}/bayar");
        $this->assertSame(1, PesananOnline::count());
        $this->assertSame('8.000', $this->sisa());
    }

    public function test_harga_berubah_saat_checkout_ditolak(): void
    {
        $this->masukkan();
        $izin = Persetujuan::create(['jenis' => 'harga_cabang', 'lokasi_id' => $this->pusat()->id, 'diminta_oleh' => $this->pengguna('admin')->id, 'data' => [], 'status' => 'disetujui']);
        HargaCabang::create(['persetujuan_id' => $izin->id, 'satuan_produk_id' => $this->decis->satuan[0]->id, 'lokasi_id' => $this->pusat()->id, 'tingkat' => 'eceran', 'harga' => 40000, 'berlaku_mulai' => now()->subMinute()]);
        $this->from('/checkout')->post('/checkout', $this->isiForm())->assertRedirect('/checkout')->assertSessionHasErrors('umum');
        $this->assertSame(0, PesananOnline::count());
        $this->assertSame('10.000', $this->sisa());
        $this->get('/checkout')->assertSee('Rp80.000'); // harga toko pusat yang baru
    }

    public function test_isian_checkout_diperiksa(): void
    {
        $this->masukkan();
        $this->post('/checkout', $this->isiForm(['nama' => '', 'hp' => '123', 'kode_pos' => '12', 'metode' => 'qris', 'pengiriman' => 'x']))
            ->assertSessionHasErrors(['nama', 'hp', 'kode_pos', 'metode', 'pengiriman']);
        Rekening::query()->update(['aktif' => false]);
        $this->post('/checkout', $this->isiForm())->assertSessionHasErrors('metode'); // tidak ada rekening, transfer tidak bisa
        $this->assertSame(0, PesananOnline::count());
    }

    public function test_terlalu_sering_memesan_tidak_menghilangkan_isian(): void
    {
        $this->masukkan();
        for ($i = 0; $i < 10; $i++) {
            $this->post('/checkout', $this->isiForm(['nama' => '']));
        }
        $this->from('/checkout')->post('/checkout', $this->isiForm())->assertRedirect('/checkout');
        $this->get('/checkout')->assertSee('Dusun Krajan RT 02')->assertSee('Terlalu banyak percobaan');
        $this->assertSame(0, PesananOnline::count());
    }

    public function test_jatah_cabang_tidak_bisa_dipesan_online(): void
    {
        $permintaan = PermintaanBarang::create(['lokasi_id' => $this->cabang()->id, 'dibuat_oleh' => $this->pengguna('staf', $this->cabang())->id, 'status' => 'disetujui']);
        $permintaan->baris()->create(['produk_id' => $this->decis->id, 'satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => 7, 'jumlah_disetujui' => 7]);

        $this->masukkan(5); // stok 10, jatah 7: dipotong menjadi 3
        $this->assertSame([$this->decis->satuan[0]->id => 3], session('keranjang'));
        try {
            app(PesananOnlineService::class)->buat(collect($this->isiForm())->only('nama', 'hp', 'alamat', 'kabupaten', 'kecamatan', 'kode_pos', 'pengiriman', 'metode')->all(),
                [$this->decis->satuan[0]->id => 4], 4 * 38000 + 18000, (string) Str::uuid());
            $this->fail('Jatah cabang ikut terjual.');
        } catch (AturanBisnisException $e) {
            $this->assertStringContainsString('tidak cukup', $e->getMessage());
        }
        $this->assertSame('10.000', $this->sisa());
    }

    public function test_dua_satuan_dari_barang_yang_sama_dihitung_bersama(): void
    {
        $this->stok($this->decis, '35', '2028-06-30'); // 45 botol: 1 dus + 5 botol
        $this->masukkan(1, 1);
        $this->masukkan(6);
        $this->get('/keranjang')->assertSee('Stok tidak cukup');
        $this->post('/checkout', $this->isiForm(['subtotal' => 1480000 + 6 * 38000]))->assertSessionHasErrors('umum');
        $this->masukkan(5);
        $this->post('/checkout', $this->isiForm(['subtotal' => 1480000 + 5 * 38000]))->assertSessionHasNoErrors();
        $this->assertSame('0.000', $this->sisa());
    }

    public function test_lewat_batas_bayar_batal_sendiri_dan_stok_kembali_ke_batch_yang_sama(): void
    {
        $this->stok($this->decis, '5', '2027-06-30');
        $p = $this->pesan(jumlah: 7); // 5 dari ED 2027, 2 dari ED 2028
        $sebelum = BatchStok::orderBy('id')->pluck('jumlah', 'tgl_kedaluwarsa')->all();
        $this->assertSame('8.000', $this->sisa());

        $this->travel(23)->hours();
        $this->artisan('tani99:batalkan-pesanan-habis')->assertSuccessful();
        $this->assertSame('menunggu_bayar', $p->fresh()->status);
        $this->travel(2)->hours();
        $this->get("/pesanan/{$p->token}/bayar")->assertOk()->assertSee('Waktu bayar habis');
        $this->artisan('tani99:batalkan-pesanan-habis')->assertSuccessful(); // tidak mengembalikan stok dua kali

        $this->assertSame('batal', $p->fresh()->status);
        $this->assertSame('15.000', $this->sisa());
        $this->assertNotSame($sebelum, BatchStok::orderBy('id')->pluck('jumlah', 'tgl_kedaluwarsa')->all());
        $this->assertEqualsCanonicalizing(['10.000', '5.000'], BatchStok::pluck('jumlah')->all());
        $this->post("/pesanan/{$p->token}/bukti", ['foto' => UploadedFile::fake()->image('b.jpg')])->assertRedirect();
        $this->assertSame('batal', $p->fresh()->status);

        $this->post("/pesanan/{$p->token}/lagi")->assertRedirect('/keranjang');
        $this->assertSame([$this->decis->satuan[0]->id => 7], session('keranjang'));
    }

    public function test_bukti_diperiksa_tidak_batal_sendiri_dan_bisa_ditolak(): void
    {
        $p = $this->pesan();
        $this->post("/pesanan/{$p->token}/bukti", ['foto' => UploadedFile::fake()->create('b.html', 5, 'text/html')])->assertSessionHasErrors('foto');
        $this->post("/pesanan/{$p->token}/bukti", ['foto' => UploadedFile::fake()->image('b.jpg')])->assertSessionHasNoErrors();
        $this->travel(30)->hours();
        $this->get("/pesanan/{$p->token}/bayar")->assertSee('Bukti sedang diperiksa');

        $this->masukStaf();
        $this->get("/staf/pesanan/{$p->id}")->assertOk();
        $this->get("/staf/pesanan/{$p->id}/bukti")->assertOk();
        $this->post("/staf/pesanan/{$p->id}/tolak", ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->post("/staf/pesanan/{$p->id}/tolak", ['alasan' => 'Jumlah kurang'])->assertSessionHasNoErrors();
        $this->get("/pesanan/{$p->token}/bayar")->assertSee('Pembayaran gagal')->assertSee('Jumlah kurang'); // batasnya baru, tidak langsung habis
        $this->assertTrue($p->fresh()->batas_bayar->isFuture());
    }

    public function test_alur_staf_sampai_selesai_lalu_tidak_bisa_diubah(): void
    {
        $p = $this->pesan();
        $this->post("/pesanan/{$p->token}/bukti", ['foto' => UploadedFile::fake()->image('b.png')]);
        $this->masukStaf();
        $this->get('/staf')->assertOk()->assertSee($p->nomor);
        $aksi = fn (string $a, array $isi = []) => $this->post("/staf/pesanan/{$p->id}/$a", $isi);
        $aksi('kirim')->assertSessionHasErrors('umum'); // belum dibayar
        $aksi('terima')->assertSessionHasNoErrors();
        $aksi('kirim', ['resi' => 'JNE123'])->assertSessionHasNoErrors();
        $this->get("/pesanan/{$p->token}")->assertOk()->assertSee('JNE123')->assertSee('Perkiraan sampai');
        $aksi('selesai')->assertSessionHasNoErrors();
        $aksi('batalkan', ['alasan' => 'x'])->assertSessionHasErrors('umum');
        $this->assertSame('selesai', $p->fresh()->status);
        $this->assertSame('8.000', $this->sisa());
        $this->assertDatabaseHas('log_aktivitas', ['subjek_type' => 'pesanan_online', 'subjek_id' => $p->id, 'aksi' => 'pesanan_online.diubah']);
    }

    public function test_cod_langsung_disiapkan_dan_dibatalkan_staf(): void
    {
        $p = $this->pesan(['metode' => 'cod', 'pengiriman' => 'kargo']);
        $this->assertSame(['diproses', 111000, null], [$p->status, $p->total, $p->batas_bayar]);
        $this->get("/pesanan/{$p->token}/bayar")->assertSee('Bayar saat pesanan sampai')->assertSee('Rp111.000');
        $this->masukStaf('admin');
        $this->post("/staf/pesanan/{$p->id}/batalkan", ['alasan' => 'Nomor tidak bisa dihubungi'])->assertSessionHasNoErrors();
        $this->assertSame('10.000', $this->sisa());
        $this->get("/pesanan/{$p->token}")->assertSee('Nomor tidak bisa dihubungi');
    }

    public function test_lacak_perlu_nomor_dan_hp_yang_cocok(): void
    {
        $p = $this->pesan();
        $this->post('/lacak', ['nomor' => strtolower($p->nomor), 'hp' => '0812 3456 7890'])->assertRedirect("/pesanan/{$p->token}");
        $this->post('/lacak', ['nomor' => $p->nomor, 'hp' => '081200000000'])->assertSessionHasErrors('umum');
        $this->get('/pesanan/'.Str::random(40))->assertNotFound();
        $this->get("/pesanan/{$p->id}")->assertNotFound();
    }

    public static function akses(): array
    {
        return ['owner' => ['owner', true], 'admin' => ['admin', true], 'staf pusat' => ['staf', true], 'staf cabang' => ['cabang', false]];
    }

    #[DataProvider('akses')]
    public function test_hak_halaman_staf(string $peran, bool $boleh): void
    {
        $this->get('/staf')->assertRedirect('/staf/masuk');
        $peran === 'cabang' ? $this->masukStaf('staf', $this->cabang()) : $this->masukStaf($peran);
        $boleh ? $this->get('/staf')->assertOk() : $this->get('/staf')->assertRedirect('/staf/masuk');
    }

    public function test_perangkat_dicabut_langsung_kehilangan_akses(): void
    {
        $this->masukStaf('owner');
        $this->get('/staf/barang')->assertOk()->assertSee('Decis');
        $this->post("/staf/barang/{$this->decis->id}", ['dijual_online' => 0])->assertRedirect();
        $this->get('/produk')->assertDontSee('Decis 25 EC');
        app(PerangkatService::class)->cabut(Perangkat::latest('id')->first());
        $this->get('/staf')->assertRedirect('/staf/masuk');
        $this->get('/staf/masuk')->assertSee('Daftarkan browser ini');
    }

    public function test_barang_yang_hampir_kedaluwarsa_tidak_dijual_online(): void
    {
        $this->stok($this->decis, '4', today()->addDays(29)->toDateString());
        $this->stok($this->decis, '3', today()->addDays(30)->toDateString());
        $katalog = fn () => app(KatalogOnlineService::class)->daftar(segar: true)[$this->decis->id]->stok;
        $this->assertSame('13.000', $katalog()); // 10 + 3; yang tinggal 29 hari tidak ikut

        $p = $this->pesan(jumlah: 5);
        $ed = $p->baris[0]->batch->map(fn ($b) => BatchStok::find($b->batch_id)->tgl_kedaluwarsa->toDateString())->all();
        $this->assertSame([today()->addDays(30)->toDateString(), '2028-01-31'], $ed);
        $this->assertSame('12.000', $this->sisa()); // Kasir masih boleh menjual yang 29 hari

        // Jatah cabang memakan stok yang sisa masa berlakunya pendek dulu, tetapi tetap utuh.
        $permintaan = PermintaanBarang::create(['lokasi_id' => $this->cabang()->id, 'status' => 'disetujui', 'dibuat_oleh' => $this->pengguna('owner')->id]);
        $permintaan->baris()->create(['produk_id' => $this->decis->id, 'satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => 6, 'jumlah_disetujui' => 6]);
        $this->assertSame('6.000', $katalog());
    }

    public function test_tombol_jumlah_menambah_dari_isi_keranjang_terbaru(): void
    {
        $ubah = fn (int $n) => $this->post('/keranjang', ['satuan_id' => $this->decis->satuan[0]->id, 'jumlah' => $n, 'tambah' => 1])->assertSessionHasNoErrors();
        $this->masukkan(1);
        $ubah(1);
        $ubah(1);
        $this->assertSame(3, session('keranjang')[$this->decis->satuan[0]->id]);
        $ubah(-1);
        $this->assertSame(2, session('keranjang')[$this->decis->satuan[0]->id]);
        $ubah(-5);
        $this->assertSame([], session('keranjang'));
    }

    public function test_stok_semua_barang_di_keranjang_diperiksa_bukan_hanya_yang_pertama(): void
    {
        $lain = $this->produk('Antracol 70 WP 250 g', [['nama' => 'bungkus', 'faktor' => 1, 'harga_eceran' => 36000]]);
        $this->stok($lain, '5', '2028-01-31');
        $permintaan = PermintaanBarang::create(['lokasi_id' => $this->cabang()->id, 'dibuat_oleh' => $this->pengguna('staf', $this->cabang())->id, 'status' => 'disetujui']);
        $isi = [$this->decis->satuan[0]->id => 1, $lain->satuan[0]->id => 3];
        $this->withSession(['keranjang' => $isi])->get('/keranjang')->assertOk()->assertSee($lain->nama)->assertSee('Lanjut ke checkout');
        $this->get('/checkout')->assertOk();

        // Barang kedua menjadi jatah cabang setelah masuk keranjang.
        $permintaan->baris()->create(['produk_id' => $lain->id, 'satuan_produk_id' => $lain->satuan[0]->id, 'jumlah' => 4, 'jumlah_disetujui' => 4]);
        $this->app->forgetScopedInstances(); // katalog diingat per request
        $this->get('/keranjang')->assertOk()->assertSee('Stok tidak cukup');
        $this->get('/checkout')->assertRedirect('/keranjang');
        $this->post('/checkout', $this->isiForm(['subtotal' => 38000 + 3 * 36000]))->assertSessionHasErrors('umum');
        $this->assertSame(0, PesananOnline::count());
        $this->assertSame('5.000', $this->sisa($lain));
    }
}
