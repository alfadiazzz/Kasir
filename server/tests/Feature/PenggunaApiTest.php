<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Support\Pin;
use Tests\TestCase;

class PenggunaApiTest extends TestCase
{
    public function test_owner_membuat_staf_dengan_pin_acak_yang_tampil_sekali(): void
    {
        $this->masukSebagai('owner');
        $ngw = $this->cabang();
        $r = $this->postJson('/api/v1/pengguna', ['nama' => 'Rina', 'peran' => 'staf', 'lokasi_id' => $ngw->id])->assertCreated();
        $pin = $r->json('data.pin');
        $this->assertTrue(Pin::formatSah($pin));
        $this->assertSame(Pin::kunci($pin), Pengguna::where('nama', 'Rina')->sole()->pin_kunci);

        $daftar = $this->getJson('/api/v1/pengguna')->assertOk()->json('data');
        $this->assertArrayNotHasKey('pin', collect($daftar)->firstWhere('nama', 'Rina'));
        $this->assertStringNotContainsString($pin, json_encode(LogAktivitas::all()->toArray()));
    }

    public function test_pin_harus_unik_dan_tidak_terlalu_mudah(): void
    {
        $this->masukSebagai('owner');
        $lama = $this->pengguna('admin');
        $this->postJson('/api/v1/pengguna', ['nama' => 'X', 'peran' => 'admin', 'pin' => $lama->pinPolos])->assertStatus(422)
            ->assertJsonPath('pesan', 'PIN ini sudah dipakai akun lain. Pilih PIN lain.');
        $this->postJson('/api/v1/pengguna', ['nama' => 'X', 'peran' => 'admin', 'pin' => '123456'])->assertStatus(422);
        $this->postJson('/api/v1/pengguna', ['nama' => 'X', 'peran' => 'admin', 'pin' => '12a456'])->assertStatus(422)->assertJsonPath('pesan', 'PIN harus 6 digit angka.');
    }

    public function test_staf_wajib_punya_lokasi(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/pengguna', ['nama' => 'X', 'peran' => 'staf'])->assertStatus(422)
            ->assertJsonPath('pesan', 'Staf operasional wajib terikat ke satu lokasi.');
    }

    public function test_reset_pin_mengganti_pin_dan_mengakhiri_sesi(): void
    {
        $this->masukSebagai('owner');
        $staf = $this->pengguna('staf', $this->cabang());
        $staf->createToken('lama');
        $baru = $this->postJson("/api/v1/pengguna/{$staf->id}/reset-pin")->assertOk()->json('data.pin');
        $this->assertNotSame($staf->pinPolos, $baru);
        $this->assertSame(0, $staf->tokens()->count());
    }

    public function test_owner_terakhir_tidak_bisa_dinonaktifkan(): void
    {
        $owner = $this->masukSebagai('owner');
        $this->postJson("/api/v1/pengguna/{$owner->id}/nonaktifkan")->assertStatus(422)->assertJsonPath('pesan', 'Harus ada minimal satu owner yang aktif.');
    }

    public function test_pindah_lokasi_staf_mengakhiri_sesinya(): void
    {
        $this->masukSebagai('owner');
        $staf = $this->pengguna('staf', $this->cabang());
        $staf->createToken('lama');
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->patchJson("/api/v1/pengguna/{$staf->id}", ['lokasi_id' => $mdn->id])->assertOk()->assertJsonPath('data.lokasi.kode', 'MDN');
        $this->assertSame(0, $staf->tokens()->count());
    }
}
