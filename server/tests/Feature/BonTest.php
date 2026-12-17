<?php

namespace Tests\Feature;

use App\Models\Bon;
use App\Models\Pelanggan;
use App\Models\Persetujuan;
use App\Models\Transaksi;
use Tests\Tahap4TestCase;

class BonTest extends Tahap4TestCase
{
    public function test_bon_dengan_dp_menyimpan_transaksi_bon_dan_mengurangi_stok_sekaligus(): void
    {
        $r = $this->jual(10, $this->tunai(100000), $this->budi->id, ['bon' => true])->assertCreated();
        $r->assertJsonPath('data.total', 380000)->assertJsonPath('data.dibayar', 100000)->assertJsonPath('data.kembalian', 0)
            ->assertJsonPath('data.bon', 280000)->assertJsonPath('data.bon_sisa', 280000)->assertJsonPath('data.sisa_bon_pelanggan', 280000)
            ->assertJsonPath('data.poin', 10)->assertJsonPath('data.pelanggan.saldo_poin', 10);
        $b = Bon::sole();
        $this->assertSame([280000, 280000, 'belum_lunas'], [(int) $b->jumlah, (int) $b->sisa, $b->status]);
        $this->assertSame('45.000', $this->stokNgw());
        $this->assertSame(100000, (int) Transaksi::sole()->pembayaran->sole()->jumlah);
    }

    public function test_bon_tanpa_dp_dan_pembayaran_kosong(): void
    {
        $this->jual(2, [], $this->budi->id, ['bon' => true])->assertCreated()->assertJsonPath('data.bon', 76000)->assertJsonPath('data.poin', 0);
    }

    public function test_bon_ditolak_untuk_umum_dan_kalau_dp_sudah_menutup_total(): void
    {
        $this->jual(1, [], null, ['bon' => true])->assertStatus(422)->assertJsonPath('pesan', 'Bon hanya untuk pelanggan terdaftar, bukan Umum.');
        $this->jual(1, $this->tunai(38000), $this->budi->id, ['bon' => true])->assertStatus(422)->assertJsonPath('pesan', 'Pembayaran sudah menutup total, tidak perlu bon.');
        $this->assertSame(0, Transaksi::count());
    }

    public function test_tanpa_tanda_bon_pembayaran_kurang_tetap_ditolak(): void
    {
        $this->jual(2, $this->tunai(10000), $this->budi->id)->assertStatus(422);
        $this->jual(2, [], $this->budi->id)->assertStatus(422)->assertJsonPath('pesan', 'Pembayaran belum menutup total belanja.');
    }

    public function test_lewat_batas_ditolak_dengan_data_izin_dan_sisa_dihitung_dari_semua_cabang(): void
    {
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $lain = Transaksi::create([
            'nomor' => 'T99-MDN-X', 'lokasi_id' => $mdn->id, 'perangkat_id' => $this->kasir->id, 'sesi_kas_id' => $this->sesi->id, 'kasir_id' => $this->staf->id,
            'pelanggan_id' => $this->budi->id, 'tingkat' => 'eceran', 'jumlah_item' => 1, 'total' => 900000, 'dibayar' => 0, 'bon' => 900000,
        ]);
        Bon::create(['transaksi_id' => $lain->id, 'pelanggan_id' => $this->budi->id, 'lokasi_id' => $mdn->id, 'jumlah' => 900000]);

        $this->jual(3, [], $this->budi->id, ['bon' => true])->assertStatus(422)
            ->assertJsonPath('data.izin_bon.sisa_bon', 900000)->assertJsonPath('data.izin_bon.bon', 114000)->assertJsonPath('data.izin_bon.batas_bon', 1000000);
        $this->assertSame('55.000', $this->stokNgw());
        $this->jual(2, [], $this->budi->id, ['bon' => true])->assertCreated(); // 976.000 ≤ 1.000.000
    }

    public function test_pelanggan_baru_mendapat_batas_bawaan_nol_sehingga_bon_pertama_perlu_izin(): void
    {
        $id = $this->postJson('/api/v1/pelanggan', ['nama' => 'Bu Sri'])->assertCreated()->assertJsonPath('data.batas_bon', 0)->json('data.id');
        $this->jual(1, [], $id, ['bon' => true])->assertStatus(422)->assertJsonPath('data.izin_bon.batas_bon', 0);
    }

    public function test_pin_owner_mengizinkan_lewat_batas_tetapi_pin_admin_tidak(): void
    {
        $this->budi->update(['batas_bon' => 0]);
        $this->postJson('/api/v1/otorisasi', ['pin' => $this->admin->pinPolos, 'aksi' => 'izin_bon', 'subjek' => (string) $this->budi->id])
            ->assertForbidden()->assertJsonPath('pesan', 'Izin ini hanya bisa diberikan Owner. Masukkan PIN Owner.');
        $token = $this->token($this->owner, 'izin_bon', (string) $this->budi->id);
        $this->jualBon(2, 0, ['token' => $token]);
        $this->assertSame($this->owner->id, Bon::sole()->diizinkan_oleh);
        // token sekali pakai
        $this->jual(1, [], $this->budi->id, ['bon' => true, 'token' => $token])->assertStatus(422);
    }

    public function test_izin_dari_hp_sekali_pakai_terikat_pelanggan_cabang_dan_jumlah(): void
    {
        $this->budi->update(['batas_bon' => 50000]);
        $id = $this->postJson('/api/v1/persetujuan/bon', ['pelanggan_id' => $this->budi->id, 'bon' => 76000])->assertCreated()
            ->assertJsonPath('data.jenis', 'bon_lewat_batas')->assertJsonPath('data.data.sisa_setelah', 76000)->json('data.id');
        $this->getJson("/api/v1/persetujuan/$id")->assertOk()->assertJsonPath('data.status', 'menunggu');

        // Admin tidak boleh memutuskan bon
        $this->ganti('admin');
        $this->postJson("/api/v1/persetujuan/$id/setujui")->assertForbidden();
        $this->ganti('owner');
        $this->postJson("/api/v1/persetujuan/$id/setujui")->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->kembaliKeKasir();

        $this->getJson("/api/v1/persetujuan/$id")->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->jual(3, [], $this->budi->id, ['bon' => true, 'persetujuan_id' => $id])->assertStatus(422); // 114.000 > 76.000 yang diizinkan
        $this->jualBon(2, 0, ['persetujuan_id' => $id]);
        $this->assertNotNull(Persetujuan::find($id)->dipakai_pada);
        $this->jual(1, [], $this->budi->id, ['bon' => true, 'persetujuan_id' => $id])->assertStatus(422); // sudah dipakai
    }

    public function test_izin_dari_hp_kedaluwarsa_dan_bisa_dibatalkan_kasir(): void
    {
        $this->budi->update(['batas_bon' => 0]);
        $id = $this->postJson('/api/v1/persetujuan/bon', ['pelanggan_id' => $this->budi->id, 'bon' => 38000])->assertCreated()->json('data.id');
        Persetujuan::whereKey($id)->update(['status' => 'disetujui', 'berlaku_sampai' => now()->subMinute()]);
        $this->jual(1, [], $this->budi->id, ['bon' => true, 'persetujuan_id' => $id])->assertStatus(422);

        $id2 = $this->postJson('/api/v1/persetujuan/bon', ['pelanggan_id' => $this->budi->id, 'bon' => 38000])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/persetujuan/$id2/batalkan")->assertOk()->assertJsonPath('data.status', 'dibatalkan');
    }

    public function test_minta_izin_padahal_masih_dalam_batas_ditolak(): void
    {
        $this->postJson('/api/v1/persetujuan/bon', ['pelanggan_id' => $this->budi->id, 'bon' => 38000])->assertStatus(422)->assertJsonPath('pesan', 'Bon ini masih di dalam batas, tidak perlu izin.');
    }

    public function test_hanya_owner_mengubah_batas_bon_dan_daftar_pelanggan_memuat_sisa_bon_dan_poin(): void
    {
        $this->jualBon(10, 100000);
        $this->getJson('/api/v1/pelanggan?cari=Budi')->assertOk()->assertJsonPath('data.0.sisa_bon', 280000)
            ->assertJsonPath('data.0.batas_bon', 1000000)->assertJsonPath('data.0.saldo_poin', 10);
        $this->patchJson("/api/v1/pelanggan/{$this->budi->id}", ['batas_bon' => 5])->assertForbidden();
        $this->ganti('admin');
        $this->patchJson("/api/v1/pelanggan/{$this->budi->id}", ['batas_bon' => 5])->assertForbidden();
        $this->ganti('owner');
        $this->patchJson("/api/v1/pelanggan/{$this->budi->id}", ['batas_bon' => 2000000])->assertOk()->assertJsonPath('data.batas_bon', 2000000);
    }

    public function test_daftar_bon_pelanggan_laporan_terlama_dan_ringkasan_per_cabang(): void
    {
        $this->travelTo(now()->subDays(70));
        $this->sesi = $this->bukaKas($this->kasir);
        $lama = $this->jualBon(1);
        $this->travelBack();
        $baru = $this->jualBon(2, 6000);

        $this->getJson("/api/v1/pelanggan/{$this->budi->id}/bon")->assertOk()->assertJsonPath('data.sisa_bon', 108000)
            ->assertJsonPath('data.bon.0.transaksi_id', $lama)->assertJsonPath('data.bon.0.umur_hari', 70)->assertJsonPath('data.bon.1.transaksi_id', $baru);
        $this->getJson('/api/v1/bon')->assertForbidden();

        $this->ganti('admin');
        $this->getJson('/api/v1/bon')->assertOk()->assertJsonPath('data.0.transaksi_id', $lama)->assertJsonPath('data.0.pelanggan.nama', 'Pak Budi');
        $this->getJson('/api/v1/bon/ringkasan')->assertOk()->assertJsonPath('data.total', 108000)
            ->assertJsonPath('data.per_cabang.0.lokasi.kode', 'NGW')->assertJsonPath('data.per_cabang.0.jumlah_bon', 2);
    }

    public function test_void_bon_tanpa_pelunasan_membatalkan_bon_dan_poin(): void
    {
        $id = $this->jualBon(10, 100000);
        $this->postJson("/api/v1/transaksi/$id/batalkan", ['token' => $this->token($this->admin, 'batalkan_transaksi'), 'alasan' => 'Salah'])->assertOk();
        $this->assertSame('batal', Bon::sole()->status);
        $this->assertSame(0, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->assertSame('55.000', $this->stokNgw());
    }
}
