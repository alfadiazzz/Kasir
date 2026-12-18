<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\Bon;
use App\Models\MutasiStok;
use App\Models\Pelanggan;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\Retur;
use App\Models\Transaksi;
use App\Services\StokService;
use Tests\Concerns\MengamatiPenomoran;
use Tests\Tahap4TestCase;

class ReturTest extends Tahap4TestCase
{
    use MengamatiPenomoran;

    private function jualTunai(int $botol, ?int $pelanggan = null): Transaksi
    {
        $id = $this->jual($botol, $this->tunai($botol * 38000), $pelanggan)->assertCreated()->json('data.id');

        return Transaksi::with('baris')->findOrFail($id);
    }

    private function retur(Transaksi $t, string $jumlah, string $kondisi = 'baik', array $lain = [])
    {
        return $this->postJson('/api/v1/retur', $lain + [
            'transaksi_id' => $t->id, 'tersegel' => true,
            'baris' => [['transaksi_baris_id' => $t->baris[0]->id, 'jumlah' => $jumlah, 'kondisi' => $kondisi]],
        ], $this->kunci());
    }

    public function test_retur_tunai_mengembalikan_stok_ke_batch_asal_ed_terjauh_dulu_dan_uang_keluar_kas(): void
    {
        $t = $this->jualTunai(7, $this->budi->id); // FEFO: 5 dari Jan, 2 dari Jun
        $this->assertSame(26, (int) Pelanggan::find($this->budi->id)->saldo_poin); // 266.000
        $r = $this->retur($t, '3')->assertCreated();
        $r->assertJsonPath('data.status', 'selesai')->assertJsonPath('data.nilai', 114000)->assertJsonPath('data.uang_kembali', 114000)
            ->assertJsonPath('data.kurangi_bon', 0)->assertJsonPath('data.metode_uang', 'tunai');
        $this->assertStringStartsWith('RT-NGW-', $r->json('data.nomor'));

        $jun = BatchStok::where('tgl_kedaluwarsa', '2027-06-30')->where('kondisi', 'baik')->sole();
        $jan = BatchStok::where('tgl_kedaluwarsa', '2027-01-31')->where('kondisi', 'baik')->sole();
        $this->assertSame(['50.000', '1.000'], [(string) $jun->jumlah, (string) $jan->jumlah]); // 2 ke Jun, 1 ke Jan
        $this->assertSame(2, MutasiStok::where('jenis', 'retur')->where('referensi_type', 'retur')->count());
        $this->assertSame(15, (int) Pelanggan::find($this->budi->id)->saldo_poin); // 152.000
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertJsonPath('data.retur_tunai', 114000)->assertJsonPath('data.uang_seharusnya', 266000 - 114000);
    }

    public function test_nomor_retur_disiapkan_di_luar_transaksi(): void
    {
        $t = $this->jualTunai(1);
        $this->pastikanPenomoranDisiapkanDiLuarTransaksi(fn () => $this->retur($t, '1')->assertCreated());
    }

    public function test_barang_rusak_masuk_batch_rusak_yang_tidak_bisa_dijual(): void
    {
        $t = $this->jualTunai(2);
        $this->retur($t, '1', 'rusak')->assertCreated();
        $this->assertSame('1.000', (string) BatchStok::where('kondisi', 'rusak')->sole()->jumlah);
        $this->assertSame('53.000', $this->stokNgw());
    }

    public function test_tanpa_centang_tersegel_tidak_bisa_disimpan(): void
    {
        $t = $this->jualTunai(1);
        $this->retur($t, '1', 'baik', ['tersegel' => false])->assertStatus(422)->assertJsonPath('pesan', 'Centang konfirmasi bahwa kemasan masih tersegel.');
    }

    public function test_jumlah_tidak_boleh_melebihi_terjual_dikurangi_yang_sudah_diretur(): void
    {
        $t = $this->jualTunai(3);
        $this->retur($t, '2')->assertCreated();
        $this->retur($t, '2')->assertStatus(422)->assertJsonPath('pesan', 'Decis 25 EC 100 ml: paling banyak 1 botol yang bisa diretur.');
        $this->retur($t, '0.5')->assertStatus(422);
        $this->retur($t, '1')->assertCreated()->assertJsonPath('data.nilai', 38000);
        $this->getJson('/api/v1/retur/cari?nomor='.$t->nomor)->assertOk()->assertJsonPath('data.baris.0.bisa_retur', '0.000');
    }

    public function test_retur_habis_memakai_sisa_subtotal_supaya_tidak_melebihi_yang_dibayar(): void
    {
        $curah = $this->produk('Pupuk curah', [['nama' => 'kg', 'faktor' => 1, 'harga_eceran' => 3333]], ['dijual_curah' => true, 'punya_kedaluwarsa' => false]);
        $this->isiStok($curah, $this->ngw, '10', null);
        $id = $this->postJson('/api/v1/transaksi', ['baris' => [['satuan_produk_id' => $curah->satuan[0]->id, 'jumlah' => '1.5', 'harga_satuan' => 3333]], 'pembayaran' => $this->tunai(5000)], $this->kunci())
            ->assertCreated()->assertJsonPath('data.total', 5000)->json('data.id'); // 4999,5 → 5000
        $t = Transaksi::with('baris')->find($id);
        $this->retur($t, '0.5')->assertCreated()->assertJsonPath('data.nilai', 1667); // 1666,5 → 1667
        $this->retur($t, '1')->assertCreated()->assertJsonPath('data.nilai', 3333);   // sisa 5000 − 1667
    }

    public function test_retur_transaksi_bon_mengurangi_bon_dulu_lalu_sisanya_uang(): void
    {
        $t = Transaksi::with('baris')->find($this->jualBon(5, 100000)); // total 190.000, bon 90.000
        $this->retur($t, '2')->assertCreated()->assertJsonPath('data.kurangi_bon', 76000)->assertJsonPath('data.uang_kembali', 0);
        $b = Bon::sole();
        $this->assertSame([76000, 14000, 'belum_lunas'], [(int) $b->berkurang_retur, (int) $b->sisa, $b->status]);
        $this->assertSame(10, (int) Pelanggan::find($this->budi->id)->saldo_poin); // uang masuk tidak berubah

        $this->retur($t, '1')->assertCreated()->assertJsonPath('data.kurangi_bon', 14000)->assertJsonPath('data.uang_kembali', 24000);
        $this->assertSame('lunas', Bon::sole()->status);
        $this->assertSame(7, (int) Pelanggan::find($this->budi->id)->saldo_poin); // 100.000 − 24.000 = 76.000
    }

    public function test_di_luar_syarat_menunggu_persetujuan_tanpa_mengubah_stok_lalu_diproses(): void
    {
        $this->travelTo(now()->subDays(9));
        $this->bukaKas($this->kasir);
        $t = $this->jualTunai(2);
        $this->travelBack();

        $this->getJson('/api/v1/retur/cari?nomor='.$t->nomor)->assertOk()->assertJsonPath('data.pengecualian.0', 'lewat 9 hari (batas 7 hari)');
        $r = $this->retur($t, '1')->assertCreated()->assertJsonPath('data.status', 'menunggu');
        $id = $r->json('data.id');
        $this->assertSame('53.000', $this->stokNgw());
        $z = Persetujuan::sole();
        $this->assertSame(['retur', 38000], [$z->jenis, $z->data['nilai']]);
        $this->postJson("/api/v1/retur/$id/proses", [], $this->kunci())->assertStatus(422)->assertJsonPath('pesan', 'Retur ini masih menunggu persetujuan.');

        $admin = $this->ganti('admin'); // Admin boleh memutuskan retur
        $this->getJson('/api/v1/persetujuan?jenis=retur')->assertOk()->assertJsonPath('data.0.data.pengecualian.0', 'lewat 9 hari (batas 7 hari)');
        $this->postJson("/api/v1/persetujuan/{$z->id}/setujui")->assertOk();
        $this->kembaliKeKasir();

        $this->assertSame('disetujui', Retur::find($id)->status);
        $this->postJson("/api/v1/retur/$id/proses", ['metode_uang' => 'transfer', 'referensi' => 'BRI 123'], $this->kunci())->assertOk()
            ->assertJsonPath('data.status', 'selesai')->assertJsonPath('data.metode_uang', 'transfer');
        $this->assertSame('54.000', $this->stokNgw());
        $this->assertSame($admin->id, Retur::find($id)->diotorisasi_oleh);
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertJsonPath('data.retur_tunai', 0)->assertJsonPath('data.retur_transfer', 38000);
    }

    public function test_retur_ditolak_dari_hp_tidak_bisa_diproses_dan_jatah_kembali(): void
    {
        $t = $this->jualTunai(15); // 570.000
        $id = $this->retur($t, '15')->assertCreated()->assertJsonPath('data.status', 'menunggu')
            ->assertJsonPath('data.pengecualian.0', 'nilai Rp570.000 (mulai Rp500.000 perlu persetujuan)')->json('data.id');
        $this->ganti('owner');
        $this->postJson('/api/v1/persetujuan/'.Persetujuan::sole()->id.'/tolak', ['catatan' => 'Barang sudah dibuka'])->assertOk();
        $this->kembaliKeKasir();
        $this->assertSame('ditolak', Retur::find($id)->status);
        $this->retur($t, '13')->assertCreated()->assertJsonPath('data.status', 'selesai'); // 494.000 < 500.000
    }

    public function test_beda_cabang_bisa_langsung_dengan_pin_owner_atau_admin_di_tempat(): void
    {
        $t = $this->jualTunai(2);
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->staf = $this->ganti('staf', $mdn);
        $this->kasir = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
        $this->sesi = $this->bukaKas($this->kasir);
        $this->getJson('/api/v1/retur/cari?nomor='.$t->nomor)->assertOk()->assertJsonPath('data.pengecualian.0', 'dibeli di Cabang Ngawi');
        $this->retur($t, '1', 'baik', ['token' => $this->token($this->admin, 'izin_retur', (string) $t->id)])->assertCreated()->assertJsonPath('data.status', 'selesai');
        $this->assertSame('1.000', app(StokService::class)->tersedia($this->decis, $mdn->id)); // masuk stok cabang tempat retur
    }

    public function test_batalkan_retur_selesai_membalik_stok_bon_poin_dan_kas(): void
    {
        $t = Transaksi::with('baris')->find($this->jualBon(5, 100000));
        $id = $this->retur($t, '3')->assertCreated()->json('data.id'); // 114.000: bon 90.000, uang 24.000
        $this->assertSame(7, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->postJson("/api/v1/transaksi/{$t->id}/batalkan", ['token' => $this->token($this->admin, 'batalkan_transaksi'), 'alasan' => 'x'])
            ->assertStatus(422)->assertJsonPath('pesan', 'Transaksi ini punya retur. Batalkan returnya dulu.');

        $this->postJson("/api/v1/retur/$id/batalkan", ['token' => $this->token($this->owner, 'batalkan_retur', (string) $id), 'alasan' => 'Salah barang'])
            ->assertOk()->assertJsonPath('data.status', 'batal');
        $this->assertSame('50.000', $this->stokNgw());
        $b = Bon::sole();
        $this->assertSame([0, 90000, 'belum_lunas'], [(int) $b->berkurang_retur, (int) $b->sisa, $b->status]);
        $this->assertSame(10, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertJsonPath('data.retur_tunai', 0);
    }

    public function test_retur_menunggu_bisa_dibatalkan_kasir_tanpa_pin(): void
    {
        $t = $this->jualTunai(15);
        $id = $this->retur($t, '15')->json('data.id');
        $this->postJson("/api/v1/retur/$id/batalkan", ['alasan' => 'Pelanggan batal'])->assertOk()->assertJsonPath('data.status', 'batal');
        $this->assertSame('dibatalkan', Persetujuan::sole()->status);
    }

    public function test_retur_transaksi_batal_dan_nomor_tak_dikenal_ditolak(): void
    {
        $this->getJson('/api/v1/retur/cari?nomor=T99-XXX')->assertNotFound()->assertJsonPath('pesan', 'Transaksi tidak ditemukan. Periksa nomor di struk.');
        $t = $this->jualTunai(1);
        $this->postJson("/api/v1/transaksi/{$t->id}/batalkan", ['token' => $this->token($this->admin, 'batalkan_transaksi'), 'alasan' => 'x'])->assertOk();
        $this->retur($t, '1')->assertStatus(422)->assertJsonPath('pesan', 'Transaksi ini sudah dibatalkan, tidak bisa diretur.');
    }

    public function test_kas_tertutup_menolak_retur_langsung_tanpa_memakai_nomor(): void
    {
        $t = $this->jualTunai(1);
        $this->sesi->update(['status' => 'tutup']);
        $this->retur($t, '1')->assertStatus(422)->assertJsonPath('pesan', 'Buka kas dulu sebelum memproses retur.');
        $this->assertSame(0, Retur::count());
    }

    public function test_daftar_retur_dan_cetak_ulang(): void
    {
        $t = $this->jualTunai(1);
        $id = $this->retur($t, '1')->json('data.id');
        $this->getJson('/api/v1/retur')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.baris.0.nama_produk', 'Decis 25 EC 100 ml');
        $this->postJson("/api/v1/retur/$id/cetak-ulang")->assertOk()->assertJsonPath('data.cetak_ulang', 1);
    }
}
