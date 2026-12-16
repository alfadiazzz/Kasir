<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\Impor;
use App\Models\LogAktivitas;
use App\Models\MutasiStok;
use App\Models\Otorisasi;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Produk;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Services\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoidTest extends TestCase
{
    private $ngw;

    private Perangkat $kasir;

    private Produk $decis;

    private Pengguna $admin;

    private Pengguna $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ngw = $this->cabang();
        $this->staf = $this->masukSebagai('staf', $this->ngw);
        $this->kasir = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
        $this->admin = $this->pengguna('admin');
        SesiKas::create(['lokasi_id' => $this->ngw->id, 'perangkat_id' => $this->kasir->id, 'tanggal' => today(), 'dibuka_oleh' => $this->staf->id, 'dibuka_pada' => now(), 'modal_awal' => 0, 'status' => 'buka']);
        $this->decis = $this->produk('Decis 25 EC 100 ml', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000]]);
        $dok = Impor::create(['jenis' => 'stok_awal', 'nama_file' => 'x.csv', 'pengguna_id' => $this->pengguna('owner')->id]);
        DB::transaction(function () use ($dok) {
            app(StokService::class)->tambah($this->decis, $this->ngw->id, '3', '2027-01-31', 'stok_awal', $dok);
            app(StokService::class)->tambah($this->decis, $this->ngw->id, '10', '2027-06-30', 'stok_awal', $dok);
        });
    }

    private function jual(string $jumlah = '5'): int
    {
        return $this->postJson('/api/v1/transaksi', [
            'baris' => [['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => $jumlah, 'harga_satuan' => 38000]],
            'pembayaran' => [['metode' => 'tunai', 'uang_diterima' => 1000000]],
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
    }

    private function token(?Pengguna $pemilik = null, string $aksi = 'batalkan_transaksi', ?string $subjek = null): string
    {
        return $this->postJson('/api/v1/otorisasi', array_filter(['pin' => ($pemilik ?? $this->admin)->pinPolos, 'aksi' => $aksi, 'subjek' => $subjek]))
            ->assertCreated()->json('data.token');
    }

    private function batalkan(int $id, ?string $token, string $alasan = 'Salah scan')
    {
        return $this->postJson("/api/v1/transaksi/$id/batalkan", ['token' => $token, 'alasan' => $alasan], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function stokDasar(): string
    {
        return app(StokService::class)->tersedia($this->decis, $this->ngw->id);
    }

    public function test_pin_admin_atau_owner_menghasilkan_token_yang_hanya_disimpan_sebagai_hash(): void
    {
        $r = $this->postJson('/api/v1/otorisasi', ['pin' => $this->admin->pinPolos, 'aksi' => 'batalkan_transaksi'])->assertCreated();
        $token = $r->json('data.token');
        $r->assertJsonPath('data.oleh.nama', $this->admin->nama);
        $o = Otorisasi::sole();
        $this->assertSame(hash('sha256', $token), $o->token_hash);
        $this->assertSame($this->kasir->id, $o->perangkat_id);
        $this->assertEqualsWithDelta(120, now()->diffInSeconds($o->kedaluwarsa), 2);
        $this->assertStringNotContainsString($this->admin->pinPolos, json_encode(LogAktivitas::all()->toArray()));
        $this->assertStringNotContainsString($token, json_encode(LogAktivitas::all()->toArray()));

        $owner = $this->pengguna('owner');
        $this->token($owner);
        $this->assertSame(2, Otorisasi::count());
    }

    public function test_pin_staf_atau_pin_asal_ditolak_sebagai_otorisasi(): void
    {
        $this->postJson('/api/v1/otorisasi', ['pin' => $this->staf->pinPolos, 'aksi' => 'batalkan_transaksi'])->assertStatus(422)
            ->assertJsonPath('pesan', 'PIN Owner/Admin salah. Sisa 4 percobaan sebelum perangkat dikunci.');
        $this->postJson('/api/v1/otorisasi', ['pin' => '999999', 'aksi' => 'batalkan_transaksi'])->assertStatus(422);
        $this->assertSame(0, Otorisasi::count());
    }

    public function test_lima_pin_salah_mengunci_perangkat(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/otorisasi', ['pin' => '999999', 'aksi' => 'batalkan_transaksi'])->assertStatus(422);
        }
        $this->postJson('/api/v1/otorisasi', ['pin' => '999999', 'aksi' => 'batalkan_transaksi'])->assertStatus(429)
            ->assertJsonPath('pesan', 'PIN salah 5 kali. Perangkat dikunci 60 detik.');
        // PIN benar pun ditolak selama terkunci
        $this->postJson('/api/v1/otorisasi', ['pin' => $this->admin->pinPolos, 'aksi' => 'batalkan_transaksi'])->assertStatus(429);
        Carbon::setTestNow(now()->addSeconds(61));
        $this->postJson('/api/v1/otorisasi', ['pin' => $this->admin->pinPolos, 'aksi' => 'batalkan_transaksi'])->assertCreated();
        Carbon::setTestNow();
    }

    public function test_aksi_harus_dikenal_dan_hanya_staf_cabang_yang_meminta(): void
    {
        $this->postJson('/api/v1/otorisasi', ['pin' => $this->admin->pinPolos, 'aksi' => 'hapus_semua'])->assertStatus(422);
        $this->masukSebagai('owner');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/otorisasi', ['pin' => $this->admin->pinPolos, 'aksi' => 'batalkan_transaksi'])->assertStatus(403);
    }

    public function test_void_mengembalikan_stok_ke_batch_asal_dan_mencatat_dua_orang(): void
    {
        $id = $this->jual('5'); // 3 dari ED 2027-01-31, 2 dari ED 2027-06-30
        $this->assertSame('8.000', $this->stokDasar());
        $this->batalkan($id, $this->token())->assertOk()->assertJsonPath('data.status', 'batal')->assertJsonPath('data.alasan_batal', 'Salah scan');

        $this->assertSame('13.000', $this->stokDasar());
        $this->assertSame(['3.000', '10.000'], BatchStok::orderBy('tgl_kedaluwarsa')->pluck('jumlah')->all());
        $void = MutasiStok::where('jenis', 'void')->get();
        $this->assertSame(['3.000', '2.000'], $void->pluck('jumlah')->all());
        $this->assertSame([$id, $id], $void->pluck('referensi_id')->all());

        $t = Transaksi::findOrFail($id);
        $this->assertSame([$this->staf->id, $this->admin->id], [$t->dibatalkan_oleh, $t->diotorisasi_oleh]);
        $log = LogAktivitas::where('aksi', 'transaksi.dibatalkan')->sole();
        $this->assertSame([$this->staf->id, $this->admin->id], [$log->sesudah['dibatalkan_oleh'], $log->sesudah['diotorisasi_oleh']]);
        // kas: transaksi batal tidak dihitung
        $sesi = SesiKas::sole();
        $this->getJson("/api/v1/kas/{$sesi->id}/ringkasan")->assertJsonPath('data.tunai', 0)->assertJsonPath('data.jumlah_transaksi', 0);
    }

    public function test_token_sekali_pakai(): void
    {
        $a = $this->jual('1');
        $b = $this->jual('1');
        $token = $this->token();
        $this->batalkan($a, $token)->assertOk();
        $this->batalkan($b, $token)->assertStatus(422)->assertJsonPath('pesan', 'Otorisasi tidak valid atau sudah kedaluwarsa. Minta PIN Owner/Admin lagi.');
        $this->assertSame('selesai', Transaksi::findOrFail($b)->status);
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $id = $this->jual('1');
        $token = $this->token();
        Carbon::setTestNow(now()->addSeconds(121));
        $this->batalkan($id, $token)->assertStatus(422)->assertJsonPath('pesan', 'Otorisasi tidak valid atau sudah kedaluwarsa. Minta PIN Owner/Admin lagi.');
        Carbon::setTestNow();
    }

    public function test_token_palsu_atau_kosong_atau_dari_komputer_lain_ditolak(): void
    {
        $id = $this->jual('1');
        $token = $this->token();
        $this->batalkan($id, 'bukan-token')->assertStatus(422);
        $this->batalkan($id, null)->assertStatus(422);
        Otorisasi::query()->update(['perangkat_id' => $this->perangkat('kasir', $this->ngw)->id]);
        $this->batalkan($id, $token)->assertStatus(422);
    }

    public function test_token_untuk_aksi_atau_subjek_lain_ditolak(): void
    {
        $a = $this->jual('1');
        $b = $this->jual('1');
        $this->batalkan($b, $this->token(null, 'batalkan_transaksi', (string) $a))->assertStatus(422);
        $this->batalkan($a, $this->token(null, 'batalkan_transaksi', (string) $a))->assertOk();
    }

    public function test_void_hari_lain_ditolak(): void
    {
        $id = $this->jual('1');
        DB::table('transaksi')->where('id', $id)->update(['dibuat_pada' => now()->subDay()]);
        $this->batalkan($id, $this->token())->assertStatus(422)->assertJsonPath('pesan', 'Transaksi hanya bisa dibatalkan di hari yang sama.');
    }

    public function test_void_setelah_tutup_kas_ditolak_dan_stok_tidak_berubah(): void
    {
        $id = $this->jual('1');
        $this->postJson('/api/v1/kas/'.SesiKas::sole()->id.'/tutup', ['uang_dihitung' => 38000])->assertOk();
        $this->batalkan($id, $this->token())->assertStatus(422)->assertJsonPath('pesan', 'Kas transaksi ini sudah ditutup. Koreksi lewat retur (Tahap 4).');
        $this->assertSame('12.000', $this->stokDasar());
    }

    public function test_transaksi_yang_sudah_batal_tidak_bisa_dibatalkan_lagi(): void
    {
        $id = $this->jual('1');
        $this->batalkan($id, $this->token())->assertOk();
        $this->batalkan($id, $this->token())->assertStatus(422)->assertJsonPath('pesan', 'Transaksi ini sudah dibatalkan.');
        $this->assertSame('13.000', $this->stokDasar());
    }

    public function test_alasan_wajib(): void
    {
        $id = $this->jual('1');
        $this->postJson("/api/v1/transaksi/$id/batalkan", ['token' => $this->token(), 'alasan' => ''], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422);
    }

    public function test_staf_cabang_lain_dan_owner_tidak_bisa_membatalkan_langsung(): void
    {
        $id = $this->jual('1');
        $token = $this->token();
        $this->masukSebagai('staf', $this->cabang('SNE', 'Cabang Sine'));
        $this->app['auth']->forgetGuards();
        $this->batalkan($id, $token)->assertStatus(403);
        $this->masukSebagai('owner');
        $this->app['auth']->forgetGuards();
        $this->batalkan($id, $token)->assertStatus(403);
        $this->assertSame('selesai', Transaksi::findOrFail($id)->status);
    }
}
