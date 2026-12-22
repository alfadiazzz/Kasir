<?php

namespace Tests\Feature;

use App\Enums\Tingkat;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\TokenPush;
use App\Models\Transaksi;
use App\Services\PengajuanHargaService;
use App\Services\PerangkatService;
use Illuminate\Support\Facades\Exceptions;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Mockery;
use Tests\Tahap4TestCase;

/** Tidak ada test yang menghubungi Google: pengirimnya (Messaging) selalu palsu. Antrean = sync. */
class NotifikasiTest extends Tahap4TestCase
{
    /** @var list<array{pesan: array, token: list<string>}> */
    private array $terkirim = [];

    /** Pasang pengirim palsu; $galat [token => exception] menggagalkan token tertentu, $putus menggagalkan semuanya. */
    private function pengirimPalsu(array $galat = [], ?\Throwable $putus = null): void
    {
        config(['firebase.projects.app.credentials' => '/ada/di/server.json']);
        $palsu = Mockery::mock(Messaging::class);
        $palsu->shouldReceive('sendMulticast')->andReturnUsing(function ($pesan, $token) use ($galat, $putus) {
            $this->terkirim[] = ['pesan' => json_decode(json_encode($pesan), true), 'token' => $token];
            if ($putus) {
                throw $putus;
            }

            return MulticastSendReport::withItems(array_map(function ($t) use ($galat) {
                $tujuan = MessageTarget::with(MessageTarget::TOKEN, $t);

                return isset($galat[$t]) ? SendReport::failure($tujuan, $galat[$t]) : SendReport::success($tujuan, []);
            }, $token));
        });
        $this->app->instance(Messaging::class, $palsu);
    }

    /** HP Manajemen yang sudah masuk PIN dan mendaftarkan alamat notifikasinya lewat API. */
    private function hp(Pengguna $p, string $token): Perangkat
    {
        $hp = $this->perangkat('manajemen');
        $this->masukDi($p, $hp);
        $this->putJson('/api/v1/perangkat/token-push', ['token' => $token, 'platform' => 'android'])->assertNoContent();
        $this->kembaliKeKasir();

        return $hp;
    }

    private function masukDi(Pengguna $p, Perangkat $d): void
    {
        $this->app['auth']->forgetGuards();
        $t = $p->createToken('test', ['*'], now()->addDays(30));
        $t->accessToken->forceFill(['perangkat_id' => $d->id])->save();
        $this->withToken($t->plainTextToken);
    }

    private function mintaBon(): int
    {
        $this->budi->update(['batas_bon' => 0]);

        return $this->postJson('/api/v1/persetujuan/bon', ['pelanggan_id' => $this->budi->id, 'bon' => 250000])->assertCreated()->json('data.id');
    }

    public function test_opname_hanya_memberi_tahu_admin(): void
    {
        $this->pengirimPalsu();
        $this->hp($this->owner, 'hp-owner');
        $this->hp($this->admin, 'hp-admin');
        Persetujuan::create(['jenis' => 'opname', 'lokasi_id' => $this->ngw->id, 'diminta_oleh' => $this->staf->id, 'data' => ['opname_id' => 1, 'nomor' => 'SO-NGW-261223-001', 'berselisih' => 4]]);
        $this->assertSame([['hp-admin']], array_column($this->terkirim, 'token'));
        $this->assertSame('Ngawi minta persetujuan opname SO-NGW-261223-001: 4 barang berselisih', $this->terkirim[0]['pesan']['notification']['body']);
    }

    public function test_izin_bon_dikirim_ke_owner_saja_dengan_isi_yang_jelas(): void
    {
        $this->pengirimPalsu();
        $this->hp($this->owner, 'hp-owner');
        $this->hp($this->admin, 'hp-admin');
        $id = $this->mintaBon();

        $this->assertCount(1, $this->terkirim);
        $this->assertSame(['hp-owner'], $this->terkirim[0]['token']);
        $this->assertSame('Ngawi minta izin bon Rp250.000 untuk Pak Budi', $this->terkirim[0]['pesan']['notification']['body']);
        $this->assertSame(['jenis' => 'persetujuan', 'id' => (string) $id], $this->terkirim[0]['pesan']['data']);
    }

    public function test_pengajuan_harga_dikirim_ke_owner_saja(): void
    {
        $this->pengirimPalsu();
        $this->hp($this->owner, 'hp-owner');
        $this->hp($this->admin, 'hp-admin');
        $this->postJson('/api/v1/pengajuan-harga', ['satuan_produk_id' => $this->decis->satuan[0]->id, 'tingkat' => 'eceran', 'harga_baru' => 36000, 'alasan' => 'saingan'], $this->kunci())->assertCreated();

        $this->assertSame([['hp-owner']], array_column($this->terkirim, 'token'));
        $this->assertSame('Ngawi minta ubah harga Decis 25 EC 100 ml → Rp36.000', $this->terkirim[0]['pesan']['notification']['body']);
    }

    public function test_retur_di_luar_syarat_dikirim_ke_owner_dan_admin_retur_biasa_tidak(): void
    {
        $this->pengirimPalsu();
        $this->hp($this->owner, 'hp-owner');
        $this->hp($this->admin, 'hp-admin');
        $id = $this->jual(2, $this->tunai(76000))->assertCreated()->json('data.id');
        $baris = Transaksi::find($id)->baris[0]->id;
        $retur = fn () => $this->postJson('/api/v1/retur', ['transaksi_id' => $id, 'tersegel' => true, 'baris' => [['transaksi_baris_id' => $baris, 'jumlah' => '1', 'kondisi' => 'baik']]], $this->kunci())->assertCreated();
        $retur()->assertJsonPath('data.status', 'selesai');
        $this->assertSame([], $this->terkirim);

        $this->travel(60)->days();
        $this->hp($this->owner, 'hp-owner'); // sesi 30 hari sudah habis, masuk lagi
        $this->hp($this->admin, 'hp-admin');
        $this->bukaKas($this->kasir);
        $retur()->assertJsonPath('data.status', 'menunggu');
        $this->assertEqualsCanonicalizing(['hp-owner', 'hp-admin'], $this->terkirim[0]['token']);
        $this->assertStringStartsWith('Ngawi minta izin retur Rp38.000 dari struk ', $this->terkirim[0]['pesan']['notification']['body']);
    }

    public function test_tanpa_konfigurasi_firebase_permintaan_tetap_jalan_dan_antrean_tidak_menumpuk(): void
    {
        config(['firebase.projects.app.credentials' => null, 'queue.default' => 'database']);
        $this->hp($this->owner, 'hp-owner');
        $this->mintaBon();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_dengan_firebase_kiriman_masuk_antrean_bukan_di_permintaan_kasir(): void
    {
        $this->pengirimPalsu();
        config(['queue.default' => 'database']);
        $this->hp($this->owner, 'hp-owner');
        $this->mintaBon();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame([], $this->terkirim);
    }

    public function test_gagal_kirim_tidak_menggagalkan_permintaan_kasir(): void
    {
        Exceptions::fake(); // dicatat di log, bukan dilempar ke kasir
        $this->pengirimPalsu(putus: new \RuntimeException('Google tidak terjangkau'));
        $this->hp($this->owner, 'hp-owner');
        $id = $this->mintaBon();
        $this->assertCount(1, $this->terkirim);
        $this->getJson("/api/v1/persetujuan/$id")->assertOk()->assertJsonPath('data.status', 'menunggu');
    }

    public function test_antrean_rusak_tidak_menggagalkan_permintaan_kasir(): void
    {
        Exceptions::fake(); // dicatat di log, bukan dilempar ke kasir
        $this->pengirimPalsu();
        config(['queue.default' => 'antrean_yang_tidak_ada']);
        $this->mintaBon();
        $this->assertSame([], $this->terkirim);
    }

    public function test_permintaan_yang_sudah_diputuskan_tidak_dikirim(): void
    {
        $this->pengirimPalsu();
        $this->hp($this->owner, 'hp-owner');
        config(['queue.default' => 'database']);
        $id = $this->mintaBon();
        Persetujuan::whereKey($id)->update(['status' => 'dibatalkan']);
        $this->artisan('queue:work', ['--once' => true]);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame([], $this->terkirim);
    }

    public function test_berhenti_setelah_keluar_dinonaktifkan_atau_dicabut(): void
    {
        $this->pengirimPalsu();
        $owner2 = $this->pengguna('owner');
        $owner3 = $this->pengguna('owner');
        $keluar = $this->hp($this->owner, 'hp-keluar');
        $dicabut = $this->hp($owner2, 'hp-dicabut');
        $this->hp($owner3, 'hp-nonaktif');

        $this->masukDi($this->owner, $keluar);
        $this->owner->tokens()->where('perangkat_id', $keluar->id)->oldest('id')->first()->delete();
        $this->postJson('/api/v1/auth/keluar')->assertSuccessful();
        app(PerangkatService::class)->cabut($dicabut);
        $owner3->update(['aktif' => false]);

        $this->kembaliKeKasir();
        $this->mintaBon();
        $this->assertSame([], $this->terkirim);
    }

    public function test_ganti_akun_di_hp_yang_sama_mengganti_penerima(): void
    {
        $this->pengirimPalsu();
        $hp = $this->hp($this->owner, 'hp-1');
        $this->masukDi($this->admin, $hp);
        $this->putJson('/api/v1/perangkat/token-push', ['token' => 'hp-1', 'platform' => 'android'])->assertNoContent();
        $this->assertSame($this->admin->id, TokenPush::sole()->pengguna_id);

        // Aplikasi dipasang ulang: perangkat baru, alamat Firebase bisa sama. Yang lama tidak boleh ikut mengirim.
        $baru = $this->hp($this->owner, 'hp-1');
        $this->assertSame($baru->id, TokenPush::sole()->perangkat_id);
    }

    public function test_alamat_yang_sudah_mati_dihapus(): void
    {
        $this->pengirimPalsu(['hp-lama' => new NotFound('tidak terdaftar')]);
        $this->hp($this->owner, 'hp-lama');
        $this->hp($this->pengguna('owner'), 'hp-baru');
        $this->mintaBon();
        $this->assertSame(['hp-baru'], TokenPush::pluck('token')->all());
    }

    public function test_semua_gagal_karena_gangguan_dicoba_lagi_dan_alamat_tetap_disimpan(): void
    {
        $this->pengirimPalsu(['hp-owner' => new ServerUnavailable('sibuk')]);
        $this->hp($this->owner, 'hp-owner');
        config(['queue.default' => 'database']);
        $this->mintaBon();
        $this->artisan('queue:work', ['--once' => true]);
        $this->assertDatabaseHas('jobs', ['attempts' => 1]);
        $this->assertDatabaseCount('token_push', 1);
    }

    public function test_pendaftaran_hanya_dari_perangkat_manajemen_dan_isinya_diperiksa(): void
    {
        $this->masukDi($this->owner, $this->kasir);
        $this->putJson('/api/v1/perangkat/token-push', ['token' => 'x', 'platform' => 'android'])->assertStatus(422);
        $this->masukDi($this->owner, $this->perangkat('manajemen'));
        $this->putJson('/api/v1/perangkat/token-push', ['token' => '', 'platform' => 'windows'])->assertStatus(422);
        $this->assertDatabaseCount('token_push', 0);
    }

    public function test_riwayat_berisi_keputusan_terbaru_dulu_tanpa_yang_menunggu_atau_dibatalkan(): void
    {
        $ajukan = fn (int $harga) => app(PengajuanHargaService::class)->ajukan($this->staf, $this->decis->satuan[0], Tingkat::Eceran, $harga, 'x', null);
        [$a, $b, $c] = [$ajukan(36000), $ajukan(35000), $ajukan(34000)];
        $ajukan(33000);
        $this->ganti('owner');
        $this->postJson("/api/v1/persetujuan/{$b->id}/setujui", ['catatan' => 'sampai panen'])->assertOk();
        $this->travel(1)->minutes();
        $this->postJson("/api/v1/persetujuan/{$a->id}/tolak", ['catatan' => 'terlalu rendah'])->assertOk();
        $c->update(['status' => 'dibatalkan']);

        $r = $this->getJson('/api/v1/persetujuan?status=riwayat')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([$a->id, $b->id], array_column($r->json('data'), 'id'));
        $r->assertJsonPath('data.1.catatan', 'sampai panen')->assertJsonPath('data.0.status', 'ditolak');
        $this->assertNotNull($r->json('data.0.diputuskan_oleh.nama'));
    }
}
