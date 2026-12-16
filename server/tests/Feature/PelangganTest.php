<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\Pelanggan;
use App\Support\NomorHp;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PelangganTest extends TestCase
{
    public static function nomorSama(): array
    {
        return [['0812-3456-7890'], ['+62 812 3456 7890'], ['6281234567890'], ['081234567890']];
    }

    #[DataProvider('nomorSama')]
    public function test_normalisasi_hp_ke_08(string $mentah): void
    {
        $this->assertSame('081234567890', NomorHp::normalkan($mentah));
    }

    public function test_hp_tidak_valid_menghasilkan_null(): void
    {
        $this->assertNull(NomorHp::normalkan('12345'));
        $this->assertNull(NomorHp::normalkan('abc'));
    }

    public function test_staf_menambah_pelanggan_selalu_eceran_dan_tercatat_lokasinya(): void
    {
        $ngw = $this->cabang();
        $staf = $this->masukSebagai('staf', $ngw);
        $r = $this->postJson('/api/v1/pelanggan', ['nama' => 'Pak Budi', 'no_hp' => '+6281234567890', 'alamat' => 'Desa Kedunggalar'])->assertCreated();
        $r->assertJsonPath('data.tingkat', 'eceran')->assertJsonPath('data.no_hp', '081234567890');
        $p = Pelanggan::sole();
        $this->assertSame($ngw->id, $p->didaftarkan_di);
        $this->assertSame($staf->id, $p->dibuat_oleh);
        $this->assertTrue(LogAktivitas::where('aksi', 'pelanggan.dibuat')->exists());
    }

    public function test_staf_tidak_bisa_memberi_tingkat_langganan_saat_tambah(): void
    {
        $this->masukSebagai('staf', $this->cabang());
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Bu Sari', 'tingkat' => 'langganan'])->assertStatus(403)
            ->assertJsonPath('pesan', 'Hanya Owner atau Admin yang bisa mengatur tingkat harga pelanggan.');
        $this->assertSame(0, Pelanggan::count());
    }

    public function test_staf_boleh_mengirim_tingkat_eceran(): void
    {
        $this->masukSebagai('staf', $this->cabang());
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Bu Sari', 'tingkat' => 'eceran'])->assertCreated();
    }

    public function test_staf_tidak_bisa_mengubah_tingkat_tapi_bisa_mengubah_kontak(): void
    {
        $p = Pelanggan::create(['nama' => 'Pak Budi']);
        $this->masukSebagai('staf', $this->cabang());
        $this->patchJson("/api/v1/pelanggan/{$p->id}", ['tingkat' => 'grosir'])->assertStatus(403);
        $this->patchJson("/api/v1/pelanggan/{$p->id}", ['aktif' => false])->assertStatus(403);
        $this->patchJson("/api/v1/pelanggan/{$p->id}", ['alamat' => 'Desa Baru', 'catatan' => 'bayar tiap panen'])->assertOk()->assertJsonPath('data.alamat', 'Desa Baru');
        $this->assertSame('eceran', $p->fresh()->tingkat);
    }

    public function test_admin_dan_owner_mengatur_tingkat_dan_tercatat_di_log(): void
    {
        $p = Pelanggan::create(['nama' => 'Pak Budi']);
        $this->masukSebagai('admin');
        $this->patchJson("/api/v1/pelanggan/{$p->id}", ['tingkat' => 'langganan'])->assertOk()->assertJsonPath('data.tingkat', 'langganan');
        $log = LogAktivitas::where('aksi', 'pelanggan.diubah')->latest('id')->first();
        $this->assertSame('langganan', $log->sesudah['tingkat']);
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Toko Makmur', 'tingkat' => 'grosir'])->assertCreated()->assertJsonPath('data.tingkat', 'grosir');
    }

    public function test_nama_wajib_dan_tingkat_harus_valid(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/pelanggan', ['no_hp' => '081234567890'])->assertStatus(422);
        $this->postJson('/api/v1/pelanggan', ['nama' => 'X', 'tingkat' => 'vip'])->assertStatus(422);
    }

    public function test_hp_unik_setelah_normalisasi(): void
    {
        $this->masukSebagai('staf', $this->cabang());
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Pak Budi', 'no_hp' => '081234567890'])->assertCreated();
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Budi lain', 'no_hp' => '+62 812-3456-7890'])->assertStatus(422)
            ->assertJsonPath('pesan', 'Nomor HP ini sudah terdaftar atas nama Pak Budi.');
    }

    public function test_hp_tidak_valid_ditolak_dan_hp_kosong_boleh_berulang(): void
    {
        $this->masukSebagai('staf', $this->cabang());
        $this->postJson('/api/v1/pelanggan', ['nama' => 'X', 'no_hp' => '123'])->assertStatus(422)->assertJsonPath('pesan', 'Nomor HP tidak valid.');
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Tanpa HP 1'])->assertCreated();
        $this->postJson('/api/v1/pelanggan', ['nama' => 'Tanpa HP 2', 'no_hp' => ''])->assertCreated();
        $this->assertSame(2, Pelanggan::whereNull('no_hp')->count());
    }

    public function test_cari_nama_atau_hp_dan_hanya_aktif_secara_bawaan(): void
    {
        Pelanggan::create(['nama' => 'Pak Budi Santoso', 'no_hp' => '081234567890']);
        Pelanggan::create(['nama' => 'Bu Sari', 'no_hp' => '085711112222']);
        Pelanggan::create(['nama' => 'Budi Lama', 'aktif' => false]);
        $this->masukSebagai('staf', $this->cabang());
        $this->assertSame(['Pak Budi Santoso'], collect($this->getJson('/api/v1/pelanggan?cari=budi')->assertOk()->json('data'))->pluck('nama')->all());
        $this->assertSame(['Bu Sari'], collect($this->getJson('/api/v1/pelanggan?cari=0857')->json('data'))->pluck('nama')->all());
        $this->assertSame(['Bu Sari'], collect($this->getJson('/api/v1/pelanggan?cari=%2B62857111')->json('data'))->pluck('nama')->all());
    }

    public function test_detail_memuat_riwayat_belanja_kosong_untuk_pelanggan_baru(): void
    {
        $p = Pelanggan::create(['nama' => 'Pak Budi']);
        $this->masukSebagai('staf', $this->cabang());
        $this->getJson("/api/v1/pelanggan/{$p->id}")->assertOk()->assertJsonPath('data.nama', 'Pak Budi')->assertJsonPath('data.riwayat', []);
    }

    public function test_staf_gudang_pusat_ditolak(): void
    {
        $this->masukSebagai('staf', $this->pusat());
        $this->getJson('/api/v1/pelanggan')->assertStatus(403);
        $this->postJson('/api/v1/pelanggan', ['nama' => 'X'])->assertStatus(403);
    }
}
