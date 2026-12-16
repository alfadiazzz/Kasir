<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\Perangkat;
use App\Services\PengaturanService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PerangkatDanLoginTest extends TestCase
{
    /** Owner membuat perangkat lewat Manajemen, aplikasi baru mendaftar dengan kode, lalu staf login PIN. */
    private function daftarkanKasir($cabang): array
    {
        $this->masukSebagai('owner');
        $kode = $this->postJson('/api/v1/perangkat', ['nama' => 'Kasir 1', 'jenis' => 'kasir', 'lokasi_id' => $cabang->id])
            ->assertCreated()->json('data.kode_daftar');
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{8}$/', $kode);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => '']);

        $r = $this->postJson('/api/v1/perangkat/daftar', ['kode' => strtolower(substr($kode, 0, 4).'-'.substr($kode, 4)), 'platform' => 'windows', 'versi_aplikasi' => '0.1.0'])
            ->assertCreated();

        return [$kode, $r->json('token_perangkat'), $r->json('perangkat.id')];
    }

    private function pinDi(string $tokenPerangkat, string $pin)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($tokenPerangkat)->postJson('/api/v1/auth/pin', ['pin' => $pin]);
    }

    public function test_alur_daftar_perangkat_lalu_login_pin(): void
    {
        $ngw = $this->cabang();
        $staf = $this->pengguna('staf', $ngw);
        [, $tokenPerangkat] = $this->daftarkanKasir($ngw);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPerangkat)->getJson('/api/v1/auth/perangkat')->assertOk()->assertJsonPath('perangkat.lokasi.kode', 'NGW');

        $r = $this->pinDi($tokenPerangkat, $staf->pinPolos)->assertOk()
            ->assertJsonPath('pengguna.id', $staf->id)
            ->assertJsonPath('perangkat.jenis', 'kasir');
        $this->assertContains('harga.ajukan', $r->json('hak'));
        $this->assertNotContains('katalog.kelola', $r->json('hak'));

        $this->app['auth']->forgetGuards();
        $this->withToken($r->json('token'))->getJson('/api/v1/auth/saya')->assertOk()->assertJsonPath('pengguna.nama', $staf->nama);
        $this->assertTrue(LogAktivitas::where('aksi', 'auth.masuk')->where('pengguna_id', $staf->id)->exists());
    }

    public function test_kode_daftar_sekali_pakai(): void
    {
        [$kode] = $this->daftarkanKasir($this->cabang());
        $this->postJson('/api/v1/perangkat/daftar', ['kode' => $kode])->assertStatus(422)
            ->assertJsonPath('pesan', 'Kode pendaftaran salah atau sudah kedaluwarsa. Minta kode baru ke owner/admin.');
    }

    public function test_kode_daftar_kedaluwarsa_setelah_15_menit(): void
    {
        $this->masukSebagai('owner');
        $kode = $this->postJson('/api/v1/perangkat', ['nama' => 'PDA', 'jenis' => 'gudang', 'lokasi_id' => $this->pusat()->id])->json('data.kode_daftar');
        Carbon::setTestNow(now()->addMinutes(16));
        $this->postJson('/api/v1/perangkat/daftar', ['kode' => $kode])->assertStatus(422);
    }

    public function test_kasir_harus_di_cabang_dan_manajemen_tanpa_lokasi(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/perangkat', ['nama' => 'K', 'jenis' => 'kasir', 'lokasi_id' => $this->pusat()->id])->assertStatus(422);
        $this->postJson('/api/v1/perangkat', ['nama' => 'M', 'jenis' => 'manajemen', 'lokasi_id' => $this->cabang()->id])->assertStatus(422);
    }

    public function test_staf_cabang_lain_ditolak_di_perangkat_ini(): void
    {
        $ngw = $this->cabang();
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $stafMadiun = $this->pengguna('staf', $mdn);
        $owner = $this->pengguna('owner');
        [, $token] = $this->daftarkanKasir($ngw);

        $this->pinDi($token, $stafMadiun->pinPolos)->assertStatus(422)->assertJsonFragment(['pesan' => 'Akun ini tidak bisa masuk di perangkat ini. Sisa 4 percobaan sebelum perangkat dikunci.']);
        // Owner juga tidak login di komputer kasir (K-104).
        $this->pinDi($token, $owner->pinPolos)->assertStatus(422);
    }

    public function test_akun_nonaktif_ditolak(): void
    {
        $ngw = $this->cabang();
        $staf = $this->pengguna('staf', $ngw);
        $staf->update(['aktif' => false]);
        [, $token] = $this->daftarkanKasir($ngw);
        $this->pinDi($token, $staf->pinPolos)->assertStatus(422)->assertJsonFragment(['pesan' => 'Akun ini sudah dinonaktifkan. Hubungi owner. Sisa 4 percobaan sebelum perangkat dikunci.']);
    }

    public function test_pin_salah_lima_kali_mengunci_perangkat_selama_pengaturan(): void
    {
        $ngw = $this->cabang();
        $staf = $this->pengguna('staf', $ngw);
        [, $token] = $this->daftarkanKasir($ngw);

        for ($i = 1; $i <= 4; $i++) {
            $this->pinDi($token, '999999')->assertStatus(422)->assertJsonPath('pesan', 'PIN salah. Sisa '.(5 - $i).' percobaan sebelum perangkat dikunci.');
        }
        $this->pinDi($token, '999999')->assertStatus(429)->assertJsonPath('pesan', 'PIN salah 5 kali. Perangkat dikunci 60 detik.');
        // PIN benar pun ditolak selama terkunci
        $this->pinDi($token, $staf->pinPolos)->assertStatus(429);

        Carbon::setTestNow(now()->addSeconds(61));
        $this->pinDi($token, $staf->pinPolos)->assertOk();
    }

    public function test_batas_salah_pin_mengikuti_pengaturan(): void
    {
        app(PengaturanService::class)->ubah(['pin_maks_gagal' => 2, 'pin_kunci_detik' => 120], null);
        [, $token] = $this->daftarkanKasir($this->cabang());
        $this->pinDi($token, '999999')->assertStatus(422);
        $this->pinDi($token, '999999')->assertStatus(429)->assertJsonPath('pesan', 'PIN salah 2 kali. Perangkat dikunci 120 detik.');
    }

    public function test_perangkat_dicabut_mematikan_token_perangkat_dan_sesi_pengguna(): void
    {
        $ngw = $this->cabang();
        $staf = $this->pengguna('staf', $ngw);
        [, $tokenPerangkat, $id] = $this->daftarkanKasir($ngw);
        $tokenPengguna = $this->pinDi($tokenPerangkat, $staf->pinPolos)->json('token');

        $this->app['auth']->forgetGuards();
        $this->masukSebagai('admin');
        $this->postJson("/api/v1/perangkat/{$id}/cabut")->assertOk()->assertJsonPath('data.status', 'dicabut');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPengguna)->getJson('/api/v1/auth/saya')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPerangkat)->postJson('/api/v1/auth/pin', ['pin' => $staf->pinPolos])->assertUnauthorized();
    }

    public function test_token_perangkat_tidak_bisa_dipakai_untuk_endpoint_pengguna(): void
    {
        [, $token] = $this->daftarkanKasir($this->cabang());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/produk')->assertUnauthorized()->assertJsonPath('pesan', 'Sesi berakhir. Silakan masuk lagi dengan PIN.');
    }

    public function test_sesi_kasir_kedaluwarsa_setelah_16_jam(): void
    {
        $ngw = $this->cabang();
        $staf = $this->pengguna('staf', $ngw);
        [, $tp] = $this->daftarkanKasir($ngw);
        $t = $this->pinDi($tp, $staf->pinPolos)->json('token');
        Carbon::setTestNow(now()->addHours(17));
        $this->app['auth']->forgetGuards();
        $this->withToken($t)->getJson('/api/v1/auth/saya')->assertUnauthorized();
    }

    public function test_keluar_menghapus_token(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/auth/keluar')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/saya')->assertUnauthorized();
    }

    public function test_versi_minimum_bisa_dibaca_tanpa_login(): void
    {
        $this->getJson('/api/v1/versi/kasir')->assertOk()->assertJsonPath('versi_minimum', '0.1.0');
        $this->getJson('/api/v1/versi/lain')->assertNotFound();
    }

    public function test_perangkat_baru_tercatat_di_log(): void
    {
        $this->daftarkanKasir($this->cabang());
        $this->assertTrue(LogAktivitas::where('aksi', 'perangkat.terdaftar')->exists());
        $this->assertSame(1, Perangkat::where('jenis', 'kasir')->whereNotNull('terdaftar_pada')->count());
    }
}
