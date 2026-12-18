<?php

namespace Tests\Feature;

use App\Models\Bon;
use App\Models\Pelanggan;
use App\Models\Pelunasan;
use App\Models\Perangkat;
use App\Models\PoinRiwayat;
use App\Models\Rekening;
use Tests\Concerns\MengamatiPenomoran;
use Tests\Tahap4TestCase;

class PelunasanTest extends Tahap4TestCase
{
    use MengamatiPenomoran;

    private function lunasi(int $jumlah, array $lain = [])
    {
        return $this->postJson('/api/v1/pelunasan', $lain + ['pelanggan_id' => $this->budi->id, 'jumlah' => $jumlah, 'metode' => 'tunai'], $this->kunci());
    }

    public function test_pelunasan_dialokasikan_ke_bon_tertua_dulu_dan_bon_lunas_berubah_status(): void
    {
        $this->travelTo(now()->subDays(3));
        $this->sesi = $this->bukaKas($this->kasir);
        $lama = $this->jualBon(2);            // 76.000
        $this->travelBack();
        $baru = $this->jualBon(5);            // 190.000

        $r = $this->lunasi(100000, ['uang_diterima' => 150000])->assertCreated();
        $r->assertJsonPath('data.jumlah', 100000)->assertJsonPath('data.kembalian', 50000)
            ->assertJsonPath('data.alokasi.0.nomor_transaksi', Bon::where('transaksi_id', $lama)->first()->transaksi->nomor)
            ->assertJsonPath('data.alokasi.0.jumlah', 76000)->assertJsonPath('data.alokasi.0.lunas', true)
            ->assertJsonPath('data.alokasi.1.jumlah', 24000)->assertJsonPath('data.alokasi.1.sisa_bon', 166000)
            ->assertJsonPath('data.sisa_bon_pelanggan', 166000);
        $this->assertStringStartsWith('PL-NGW-'.today()->format('ymd').'-001', $r->json('data.nomor'));
        $this->assertSame('lunas', Bon::where('transaksi_id', $lama)->first()->status);
        $this->assertSame('belum_lunas', Bon::where('transaksi_id', $baru)->first()->status);
    }

    public function test_pelunasan_bisa_di_cabang_lain_dan_uang_masuk_kas_cabang_itu(): void
    {
        $this->jualBon(5);
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->staf = $this->ganti('staf', $mdn);
        $this->kasir = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
        $sesiMdn = $this->bukaKas($this->kasir, 100000);
        $this->lunasi(190000)->assertCreated()->assertJsonPath('data.lokasi.kode', 'MDN');
        $this->getJson("/api/v1/kas/{$sesiMdn->id}/ringkasan")->assertOk()
            ->assertJsonPath('data.pelunasan_tunai', 190000)->assertJsonPath('data.uang_seharusnya', 290000);
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertForbidden(); // sesi Ngawi bukan lokasinya
    }

    public function test_jumlah_tidak_boleh_melebihi_sisa_atau_nol_dan_pelanggan_tanpa_bon_ditolak(): void
    {
        $this->lunasi(1000)->assertStatus(422)->assertJsonPath('pesan', 'Pak Budi tidak punya bon.');
        $this->jualBon(1);
        $this->lunasi(38001)->assertStatus(422)->assertJsonPath('pesan', 'Jumlah pelunasan melebihi sisa bon Rp38.000.');
        $this->lunasi(20000, ['uang_diterima' => 10000])->assertStatus(422)->assertJsonPath('pesan', 'Uang tunai kurang Rp10.000.');
        $this->assertSame(0, Pelunasan::count());
    }

    public function test_transfer_wajib_rekening_aktif_dan_terkonfirmasi(): void
    {
        $this->jualBon(1);
        $rek = Rekening::create(['bank' => 'BCA', 'nomor' => '1', 'atas_nama' => 'Tani 99']);
        $this->lunasi(38000, ['metode' => 'transfer', 'rekening_id' => $rek->id])->assertStatus(422);
        $this->lunasi(38000, ['metode' => 'transfer', 'rekening_id' => $rek->id, 'dikonfirmasi' => true, 'referensi' => 'TRF1'])->assertCreated()
            ->assertJsonPath('data.rekening.bank', 'BCA')->assertJsonPath('data.uang_diterima', null);
    }

    public function test_kas_harus_terbuka(): void
    {
        $this->jualBon(1);
        $this->sesi->update(['status' => 'tutup']);
        $this->lunasi(38000)->assertStatus(422)->assertJsonPath('pesan', 'Buka kas dulu sebelum menerima pelunasan.');
    }

    public function test_poin_bon_diberikan_saat_pelunasan_sebanding_dan_tercatat(): void
    {
        $this->jualBon(13, 100000); // total 494.000, DP 100.000 → 10 poin, bon 394.000
        $this->assertSame(10, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->lunasi(5000)->assertCreated();   // 105.000 → tetap 10
        $this->assertSame(10, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->lunasi(389000)->assertCreated(); // 494.000 → 49
        $this->assertSame(49, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->assertSame([10, 39], PoinRiwayat::orderBy('id')->pluck('perubahan')->all());
        $this->assertSame(['transaksi', 'pelunasan'], PoinRiwayat::orderBy('id')->pluck('sumber')->all());
    }

    public function test_batalkan_pelunasan_dengan_pin_membalik_alokasi_poin_dan_kas(): void
    {
        $tid = $this->jualBon(10); // 380.000
        $id = $this->lunasi(380000)->assertCreated()->json('data.id');
        $this->assertSame(38, (int) Pelanggan::find($this->budi->id)->saldo_poin);

        $this->postJson("/api/v1/pelunasan/$id/batalkan", ['alasan' => 'Salah pelanggan'])->assertStatus(422);
        $this->postJson("/api/v1/pelunasan/$id/batalkan", ['token' => $this->token($this->admin, 'batalkan_pelunasan', (string) $id), 'alasan' => 'Salah pelanggan'])
            ->assertOk()->assertJsonPath('data.status', 'batal');
        $b = Bon::sole();
        $this->assertSame([0, 'belum_lunas', 380000], [(int) $b->terbayar, $b->status, (int) $b->sisa]);
        $this->assertSame(0, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertJsonPath('data.pelunasan_tunai', 0);
        // void transaksi kini boleh lagi
        $this->postJson("/api/v1/transaksi/$tid/batalkan", ['token' => $this->token($this->admin, 'batalkan_transaksi'), 'alasan' => 'x'])->assertOk();
    }

    public function test_nomor_pelunasan_disiapkan_di_luar_transaksi(): void
    {
        $this->jualBon(1);
        $this->pastikanPenomoranDisiapkanDiLuarTransaksi(fn () => $this->lunasi(1000)->assertCreated());
    }

    public function test_void_transaksi_ditolak_selama_ada_pelunasan_aktif(): void
    {
        $tid = $this->jualBon(10);
        $this->lunasi(1000)->assertCreated();
        $this->postJson("/api/v1/transaksi/$tid/batalkan", ['token' => $this->token($this->admin, 'batalkan_transaksi'), 'alasan' => 'x'])
            ->assertStatus(422)->assertJsonPath('pesan', 'Bon transaksi ini sudah ada pelunasannya. Batalkan pelunasannya dulu.');
    }

    public function test_batalkan_ditolak_kalau_kas_sudah_ditutup_atau_beda_hari(): void
    {
        $this->jualBon(1);
        $id = $this->lunasi(38000)->json('data.id');
        $this->sesi->update(['status' => 'tutup']);
        $this->postJson("/api/v1/pelunasan/$id/batalkan", ['token' => $this->token($this->admin, 'batalkan_pelunasan'), 'alasan' => 'x'])
            ->assertStatus(422)->assertJsonPath('pesan', 'Kas pelunasan ini sudah ditutup, tidak bisa dibatalkan.');
    }

    public function test_daftar_hari_ini_dan_cetak_ulang(): void
    {
        $this->jualBon(1);
        $id = $this->lunasi(38000)->json('data.id');
        $this->getJson('/api/v1/pelunasan')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/pelunasan/$id/cetak-ulang")->assertOk()->assertJsonPath('data.cetak_ulang', 1);
    }

    public function test_tutup_kas_menghitung_pelunasan_tunai_tapi_bukan_transfer(): void
    {
        $this->sesi->update(['modal_awal' => 50000]);
        $this->jualBon(10, 20000); // DP tunai 20.000
        $this->lunasi(100000)->assertCreated();
        $rek = Rekening::create(['bank' => 'BRI', 'nomor' => '2', 'atas_nama' => 'Tani 99']);
        $this->lunasi(60000, ['metode' => 'transfer', 'rekening_id' => $rek->id, 'dikonfirmasi' => true])->assertCreated();
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertOk()
            ->assertJsonPath('data.tunai', 20000)->assertJsonPath('data.pelunasan_tunai', 100000)->assertJsonPath('data.pelunasan_transfer', 60000)
            ->assertJsonPath('data.uang_seharusnya', 170000);
    }
}
