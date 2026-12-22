<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\KunciIdempotensi;
use App\Models\LogAktivitas;
use App\Models\Persetujuan;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdempotensiDanLogTest extends TestCase
{
    public function test_kiriman_ulang_dengan_kunci_sama_tidak_diproses_dua_kali(): void
    {
        $ngw = $this->cabang();
        $satuan = $this->produk()->satuan[0];
        $this->masukSebagai('staf', $ngw);
        $kunci = (string) Str::uuid();
        $isi = ['satuan_produk_id' => $satuan->id, 'tingkat' => 'eceran', 'harga_baru' => 36000, 'alasan' => 'Toko sebelah'];

        $a = $this->postJson('/api/v1/pengajuan-harga', $isi, ['Idempotency-Key' => $kunci])->assertCreated();
        $b = $this->postJson('/api/v1/pengajuan-harga', $isi, ['Idempotency-Key' => $kunci])->assertCreated()->assertHeader('Idempotent-Replay', 'true');

        $this->assertSame($a->json('data.id'), $b->json('data.id'));
        $this->assertSame(1, Persetujuan::count());
    }

    public function test_kunci_sama_dengan_isi_berbeda_ditolak(): void
    {
        $this->masukSebagai('owner');
        $kunci = (string) Str::uuid();
        $this->postJson('/api/v1/kategori', ['nama' => 'Alat'], ['Idempotency-Key' => $kunci])->assertCreated();
        $this->postJson('/api/v1/kategori', ['nama' => 'Benih'], ['Idempotency-Key' => $kunci])->assertStatus(409)
            ->assertJsonPath('pesan', 'Idempotency-Key ini sudah dipakai untuk permintaan lain.');
        $this->assertSame(1, Kategori::count());
    }

    /** K-319: 409 "sedang diproses" membawa data.kode. Rute yang mencatat kunci di barisnya: KirimanTersangkutTest. */
    public function test_kunci_yang_masih_diproses_dijawab_409_dengan_kode_sedang_diproses(): void
    {
        $this->masukSebagai('owner');
        $kunci = (string) Str::uuid();
        $this->postJson('/api/v1/kategori', ['nama' => 'Alat'], ['Idempotency-Key' => $kunci])->assertCreated();
        KunciIdempotensi::where('kunci', $kunci)->update(['status_respons' => null, 'isi_respons' => null]);
        $this->postJson('/api/v1/kategori', ['nama' => 'Alat'], ['Idempotency-Key' => $kunci])->assertStatus(409)
            ->assertJsonPath('pesan', 'Permintaan yang sama sedang diproses. Tunggu sebentar.')->assertJsonPath('data.kode', 'sedang_diproses');
        $this->assertSame(1, Kategori::count());
    }

    public function test_respons_gagal_tidak_disimpan_sehingga_bisa_dicoba_ulang(): void
    {
        $this->masukSebagai('owner');
        $kunci = (string) Str::uuid();
        $this->postJson('/api/v1/kategori', ['nama' => ''], ['Idempotency-Key' => $kunci])->assertStatus(422);
        $this->postJson('/api/v1/kategori', ['nama' => ''], ['Idempotency-Key' => $kunci])->assertStatus(422);
    }

    public function test_rute_penting_wajib_membawa_kunci(): void
    {
        $this->masukSebagai('staf', $this->cabang());
        $this->postJson('/api/v1/pengajuan-harga', [])->assertStatus(400)->assertJsonPath('pesan', 'Header Idempotency-Key wajib dikirim untuk tindakan ini.');
    }

    public function test_perubahan_data_tercatat_dengan_sebelum_sesudah_pengguna_dan_perangkat(): void
    {
        $owner = $this->masukSebagai('owner');
        $k = $this->postJson('/api/v1/kategori', ['nama' => 'Fungisida'])->json('data');
        $this->patchJson("/api/v1/kategori/{$k['id']}", ['nama' => 'Fungisida & Bakterisida'])->assertOk();

        $log = LogAktivitas::where('aksi', 'kategori.diubah')->sole();
        $this->assertSame(['nama' => 'Fungisida'], $log->sebelum);
        $this->assertSame(['nama' => 'Fungisida & Bakterisida'], $log->sesudah);
        $this->assertSame($owner->id, $log->pengguna_id);
        $this->assertNotNull($log->perangkat_id);

        $this->getJson('/api/v1/log-aktivitas?aksi=kategori')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_log_tidak_bisa_diubah(): void
    {
        $log = LogAktivitas::catat('uji');
        $this->expectException(\LogicException::class);
        $log->update(['aksi' => 'lain']);
    }

    public function test_pengaturan_bisa_diubah_owner_dan_validasi_tipe(): void
    {
        $this->masukSebagai('owner');
        $this->patchJson('/api/v1/pengaturan', ['nilai' => ['retur_maks_hari' => 10]])->assertOk();
        $data = collect($this->getJson('/api/v1/pengaturan')->json('data'))->keyBy('kunci');
        $this->assertSame(10, $data['retur_maks_hari']['nilai']);
        $this->assertSame(7, $data['retur_maks_hari']['bawaan']);
        $this->patchJson('/api/v1/pengaturan', ['nilai' => ['retur_maks_hari' => 'tujuh']])->assertStatus(422)
            ->assertJsonPath('pesan', 'Batas hari retur harus angka bulat 0 atau lebih.');
        $this->patchJson('/api/v1/pengaturan', ['nilai' => ['tidak_ada' => 1]])->assertStatus(422);
    }
}
