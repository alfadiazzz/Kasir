<?php

namespace Tests\Feature;

use App\Models\Lokasi;
use App\Models\Pembayaran;
use App\Models\Perangkat;
use App\Models\SesiKas;
use App\Models\Transaksi;
use Tests\TestCase;

class KasTest extends TestCase
{
    private Lokasi $ngw;

    private Perangkat $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ngw = $this->cabang();
    }

    private function masukKasir(?Lokasi $lokasi = null): void
    {
        $this->masukSebagai('staf', $lokasi ?? $this->ngw);
        $this->kasir = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
    }

    private function sesi(array $o = []): SesiKas
    {
        return SesiKas::create($o + [
            'lokasi_id' => $this->kasir->lokasi_id, 'perangkat_id' => $this->kasir->id, 'tanggal' => today(),
            'dibuka_oleh' => $this->pengguna('staf', $this->ngw)->id, 'dibuka_pada' => now(), 'modal_awal' => 100000, 'status' => 'buka',
        ]);
    }

    /** @param  list<array{0: string, 1: int}>  $bayar */
    private function transaksi(SesiKas $s, array $bayar, string $status = 'selesai'): Transaksi
    {
        static $n = 0;
        $total = array_sum(array_column($bayar, 1));
        $t = Transaksi::create([
            'nomor' => 'T99-TES-'.++$n, 'lokasi_id' => $s->lokasi_id, 'perangkat_id' => $s->perangkat_id, 'sesi_kas_id' => $s->id,
            'kasir_id' => $s->dibuka_oleh, 'tingkat' => 'eceran', 'jumlah_item' => 1, 'total' => $total, 'dibayar' => $total, 'status' => $status,
        ]);
        foreach ($bayar as [$metode, $jumlah]) {
            Pembayaran::create(['transaksi_id' => $t->id, 'metode' => $metode, 'jumlah' => $jumlah]);
        }

        return $t;
    }

    public function test_buka_kas_dengan_modal_awal(): void
    {
        $this->masukKasir();
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 200000])->assertCreated()
            ->assertJsonPath('data.status', 'buka')->assertJsonPath('data.modal_awal', 200000)->assertJsonPath('data.tanggal', today()->toDateString())
            ->assertJsonPath('data.lokasi.jenis', 'cabang'); // aplikasi membaca lokasi lengkap (bug uji Windows)
        $this->assertSame($this->kasir->id, SesiKas::sole()->perangkat_id);
    }

    public function test_satu_kas_per_komputer_per_hari(): void
    {
        $this->masukKasir();
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0])->assertCreated();
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0])->assertStatus(422)->assertJsonPath('pesan', 'Kas komputer ini hari ini sudah dibuka.');
    }

    public function test_kas_kemarin_yang_belum_ditutup_harus_ditutup_dulu(): void
    {
        $this->masukKasir();
        $this->sesi(['tanggal' => today()->subDay()]);
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0])->assertStatus(422)
            ->assertJsonPath('pesan', 'Kas tanggal '.today()->subDay()->format('d/m/Y').' belum ditutup. Tutup dulu sebelum membuka kas hari ini.');
        $this->getJson('/api/v1/kas/aktif')->assertOk()->assertJsonPath('data', null)->assertJsonPath('belum_ditutup.tanggal', today()->subDay()->toDateString());
    }

    public function test_kasir_di_gudang_pusat_ditolak(): void
    {
        $pusat = $this->pusat();
        $staf = $this->pengguna('staf', $pusat);
        $perangkat = $this->perangkat('kasir', $pusat);
        $token = $staf->createToken('t');
        $token->accessToken->forceFill(['perangkat_id' => $perangkat->id])->save();
        $this->withToken($token->plainTextToken);
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0])->assertStatus(403);
    }

    public function test_kas_aktif_hari_ini(): void
    {
        $this->masukKasir();
        $this->getJson('/api/v1/kas/aktif')->assertOk()->assertJsonPath('data', null);
        $this->sesi();
        $this->getJson('/api/v1/kas/aktif')->assertOk()->assertJsonPath('data.status', 'buka');
    }

    /** K-415: setelah ditutup, kas/aktif tetap mengembalikan sesi hari ini (status tutup) agar Kasir tidak menawarkan buka kas kedua (K-209). */
    public function test_kas_aktif_setelah_ditutup_berstatus_tutup_dan_tidak_bisa_dibuka_lagi(): void
    {
        $this->masukKasir();
        $s = $this->sesi(['modal_awal' => 100000]);
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['uang_dihitung' => 100000])->assertOk();
        $this->getJson('/api/v1/kas/aktif')->assertOk()
            ->assertJsonPath('data.id', $s->id)->assertJsonPath('data.status', 'tutup')
            ->assertJsonPath('data.uang_dihitung', 100000)->assertJsonPath('data.selisih', 0)
            ->assertJsonPath('belum_ditutup', null);
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0])->assertStatus(422)->assertJsonPath('pesan', 'Kas komputer ini hari ini sudah dibuka.');
    }

    public function test_pengeluaran_kas_dicatat_dan_mengurangi_uang_seharusnya(): void
    {
        $this->masukKasir();
        $s = $this->sesi();
        $this->postJson("/api/v1/kas/{$s->id}/pengeluaran", ['jumlah' => 15000, 'keterangan' => 'Beli plastik'])->assertCreated();
        $this->postJson("/api/v1/kas/{$s->id}/pengeluaran", ['jumlah' => 0, 'keterangan' => 'x'])->assertStatus(422);
        $this->getJson("/api/v1/kas/{$s->id}/ringkasan")->assertJsonPath('data.pengeluaran', 15000)->assertJsonPath('data.uang_seharusnya', 85000);
    }

    public function test_rumus_uang_seharusnya_tunai_campuran_transfer_dan_batal(): void
    {
        $this->masukKasir();
        $s = $this->sesi(['modal_awal' => 100000]);
        $this->transaksi($s, [['tunai', 50000]]);
        $this->transaksi($s, [['tunai', 30000], ['transfer', 50000]]);
        $this->transaksi($s, [['transfer', 70000]]);
        $this->transaksi($s, [['tunai', 20000]], 'batal');
        $s->pengeluaran()->create(['jumlah' => 10000, 'keterangan' => 'Parkir', 'pengguna_id' => $s->dibuka_oleh]);

        // 100.000 + tunai 50.000 + 30.000 (bagian tunai campuran) − 10.000 = 170.000
        $this->getJson("/api/v1/kas/{$s->id}/ringkasan")->assertOk()
            ->assertJsonPath('data.tunai', 80000)->assertJsonPath('data.transfer', 120000)
            ->assertJsonPath('data.jumlah_transaksi', 3)->assertJsonPath('data.uang_seharusnya', 170000);
    }

    public function test_tutup_kas_per_pecahan_menyimpan_potret_dan_selisih(): void
    {
        $this->masukKasir();
        $s = $this->sesi(['modal_awal' => 100000]);
        $this->transaksi($s, [['tunai', 80000]]);
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['rincian' => ['100000' => 1, '50000' => 1, '20000' => 0, 'koin' => 5000], 'catatan' => 'Hitung ulang'])->assertOk()
            ->assertJsonPath('data.status', 'tutup')->assertJsonPath('data.uang_dihitung', 155000)
            ->assertJsonPath('data.uang_seharusnya', 180000)->assertJsonPath('data.selisih', -25000)->assertJsonPath('data.selisih_besar', true);
        $s->refresh();
        $this->assertSame(-25000, $s->selisih);
        $this->assertSame(1, $s->rincian_pecahan['100000']);
        $this->assertNotNull($s->ditutup_pada);
    }

    public function test_tutup_kas_dengan_total_saja_dan_selisih_kecil(): void
    {
        $this->masukKasir();
        $s = $this->sesi(['modal_awal' => 100000]);
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['uang_dihitung' => 105000])->assertOk()
            ->assertJsonPath('data.selisih', 5000)->assertJsonPath('data.selisih_besar', false);
    }

    public function test_tutup_wajib_menyebut_uang_dan_pecahan_harus_dikenal(): void
    {
        $this->masukKasir();
        $s = $this->sesi();
        $this->postJson("/api/v1/kas/{$s->id}/tutup", [])->assertStatus(422);
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['rincian' => ['75000' => 2]])->assertStatus(422)->assertJsonPath('pesan', 'Pecahan 75000 tidak dikenal.');
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['rincian' => ['100000' => -1]])->assertStatus(422);
    }

    public function test_kas_yang_sudah_ditutup_tidak_bisa_diubah(): void
    {
        $this->masukKasir();
        $s = $this->sesi();
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['uang_dihitung' => 100000])->assertOk();
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['uang_dihitung' => 1])->assertStatus(422)->assertJsonPath('pesan', 'Kas ini sudah ditutup.');
        $this->postJson("/api/v1/kas/{$s->id}/pengeluaran", ['jumlah' => 1000, 'keterangan' => 'x'])->assertStatus(422)->assertJsonPath('pesan', 'Kas ini sudah ditutup.');
    }

    public function test_komputer_lain_tidak_bisa_menutup_kas_ini(): void
    {
        $this->masukKasir();
        $s = $this->sesi();
        $lain = $this->perangkat('kasir', $this->ngw);
        $s->forceFill(['perangkat_id' => $lain->id])->save();
        $this->postJson("/api/v1/kas/{$s->id}/tutup", ['uang_dihitung' => 1])->assertStatus(403)->assertJsonPath('pesan', 'Kas ini milik komputer kasir lain.');
    }

    public function test_daftar_kas_owner_semua_staf_hanya_lokasinya(): void
    {
        $lain = $this->cabang('SNE', 'Cabang Sine');
        $this->masukKasir();
        $milikku = $this->sesi();
        $kasirLain = $this->perangkat('kasir', $lain);
        SesiKas::create(['lokasi_id' => $lain->id, 'perangkat_id' => $kasirLain->id, 'tanggal' => today(), 'dibuka_oleh' => $this->pengguna('staf', $lain)->id, 'dibuka_pada' => now(), 'modal_awal' => 0, 'status' => 'buka']);

        $ids = fn () => collect($this->getJson('/api/v1/kas?tanggal='.today()->toDateString())->assertOk()->json('data'))->pluck('lokasi.kode')->sort()->values()->all();
        $this->assertSame(['NGW'], $ids());
        $this->getJson('/api/v1/kas?tanggal='.today()->toDateString().'&lokasi='.$lain->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.lokasi.kode', 'NGW');
        $this->getJson("/api/v1/kas/{$milikku->id}/ringkasan")->assertOk();

        $this->masukSebagai('owner');
        $this->app['auth']->forgetGuards(); // satu test = satu app: buang pengguna yang di-cache
        $this->assertSame(['NGW', 'SNE'], $ids());
    }

    public function test_staf_cabang_lain_tidak_bisa_melihat_ringkasan(): void
    {
        $lain = $this->cabang('SNE', 'Cabang Sine');
        $this->masukKasir($lain);
        $kasirNgw = $this->perangkat('kasir', $this->ngw);
        $s = SesiKas::create(['lokasi_id' => $this->ngw->id, 'perangkat_id' => $kasirNgw->id, 'tanggal' => today(), 'dibuka_oleh' => $this->pengguna('staf', $this->ngw)->id, 'dibuka_pada' => now(), 'modal_awal' => 0, 'status' => 'buka']);
        $this->getJson("/api/v1/kas/{$s->id}/ringkasan")->assertStatus(403);
    }

    public function test_admin_tidak_bisa_membuka_kas(): void
    {
        $this->masukSebagai('admin');
        $this->postJson('/api/v1/kas/buka', ['modal_awal' => 0])->assertStatus(403);
    }
}
