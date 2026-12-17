<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\Rekening;
use Tests\TestCase;

class RekeningTest extends TestCase
{
    public function test_owner_menambah_dan_mengubah_rekening_dengan_log(): void
    {
        $this->masukSebagai('owner');
        $id = $this->postJson('/api/v1/rekening', ['bank' => 'BCA', 'nomor' => '1234567890', 'atas_nama' => 'Tani 99'])
            ->assertCreated()->assertJsonPath('data.aktif', true)->json('data.id');
        $this->patchJson("/api/v1/rekening/$id", ['aktif' => false, 'urutan' => 2])->assertOk()->assertJsonPath('data.aktif', false);
        $this->assertTrue(LogAktivitas::where('aksi', 'rekening.diubah')->exists());
    }

    public function test_bank_nomor_dan_atas_nama_wajib(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/rekening', ['bank' => 'BCA'])->assertStatus(422);
    }

    public function test_staf_cabang_hanya_melihat_rekening_aktif_berurutan(): void
    {
        Rekening::create(['bank' => 'BRI', 'nomor' => '2', 'atas_nama' => 'A', 'urutan' => 2]);
        Rekening::create(['bank' => 'BCA', 'nomor' => '1', 'atas_nama' => 'A', 'urutan' => 1]);
        Rekening::create(['bank' => 'Lama', 'nomor' => '3', 'atas_nama' => 'A', 'aktif' => false]);
        $this->masukSebagai('staf', $this->cabang());
        $this->assertSame(['BCA', 'BRI'], collect($this->getJson('/api/v1/rekening')->assertOk()->json('data'))->pluck('bank')->all());
        $this->postJson('/api/v1/rekening', ['bank' => 'X', 'nomor' => '1', 'atas_nama' => 'Y'])->assertStatus(403);
    }

    public function test_owner_dan_admin_melihat_semua_termasuk_nonaktif(): void
    {
        $r = Rekening::create(['bank' => 'BCA', 'nomor' => '1', 'atas_nama' => 'A']);
        Rekening::create(['bank' => 'Lama', 'nomor' => '3', 'atas_nama' => 'A', 'aktif' => false]);
        $this->masukSebagai('admin');
        $this->assertCount(2, $this->getJson('/api/v1/rekening')->json('data'));
        $this->patchJson("/api/v1/rekening/{$r->id}", ['bank' => 'Z'])->assertStatus(403);
    }

    public function test_staf_gudang_pusat_ditolak(): void
    {
        $this->masukSebagai('staf', $this->pusat());
        $this->getJson('/api/v1/rekening')->assertStatus(403);
    }
}
