<?php

namespace Tests\Feature;

use App\Models\Pelanggan;
use App\Models\PoinRiwayat;
use App\Models\Transaksi;
use App\Services\PengaturanService;
use LogicException;
use Tests\Tahap4TestCase;

class PoinTest extends Tahap4TestCase
{
    public function test_umum_tidak_mendapat_poin_dan_lunas_dibulatkan_ke_bawah(): void
    {
        $this->jual(2, $this->tunai(100000))->assertCreated()->assertJsonPath('data.poin', 0);
        $this->assertSame(0, PoinRiwayat::count());
        $this->jual(5, $this->tunai(200000), $this->budi->id)->assertCreated()->assertJsonPath('data.poin', 19); // 190.000, kembalian tidak dihitung
    }

    public function test_tarif_dipotret_saat_transaksi(): void
    {
        $tid = $this->jualBon(10); // 380.000, tarif 10.000
        app(PengaturanService::class)->ubah(['poin_per_rupiah' => 1000], $this->owner->id);
        $this->postJson('/api/v1/pelunasan', ['pelanggan_id' => $this->budi->id, 'jumlah' => 380000, 'metode' => 'tunai'], $this->kunci())->assertCreated();
        $this->assertSame(38, (int) Transaksi::find($tid)->poin_diberikan);
    }

    public function test_riwayat_poin_dan_tidak_bisa_diubah(): void
    {
        $this->jual(3, $this->tunai(114000), $this->budi->id)->assertCreated();
        $this->getJson("/api/v1/pelanggan/{$this->budi->id}/poin")->assertOk()->assertJsonPath('data.saldo_poin', 11)
            ->assertJsonPath('data.riwayat.0.perubahan', 11)->assertJsonPath('data.riwayat.0.sumber', 'transaksi');
        $this->assertSame(11, (int) Pelanggan::find($this->budi->id)->saldo_poin);
        $this->expectException(LogicException::class);
        PoinRiwayat::first()->update(['perubahan' => 99]);
    }
}
