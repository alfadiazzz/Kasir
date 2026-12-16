<?php

namespace Tests\Feature;

use App\Enums\Tingkat;
use App\Exceptions\AturanBisnisException;
use App\Models\HargaCabang;
use App\Models\LogAktivitas;
use App\Models\Persetujuan;
use App\Services\HargaService;
use App\Services\PengajuanHargaService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HargaTest extends TestCase
{
    private HargaService $harga;

    private PengajuanHargaService $pengajuan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->harga = app(HargaService::class);
        $this->pengajuan = app(PengajuanHargaService::class);
    }

    private function decis()
    {
        return $this->produk('Decis 25 EC 100 ml', [
            ['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000, 'harga_langganan' => 36500, 'harga_grosir' => null],
            ['nama' => 'dus', 'faktor' => 12, 'harga_eceran' => 432000],
        ]);
    }

    private function ajukanDanSetujui($satuan, $lokasi, Tingkat $tingkat, int $baru, ?string $sampai = null): Persetujuan
    {
        $staf = $this->pengguna('staf', $lokasi);
        $this->bertindakSebagai($staf);
        $p = $this->pengajuan->ajukan($staf, $satuan, $tingkat, $baru, 'Toko sebelah lebih murah', $sampai);
        $owner = $this->pengguna('owner');
        $this->bertindakSebagai($owner);

        return $this->pengajuan->setujui($owner, $p, null);
    }

    public function test_harga_pusat_per_tingkat_dan_tingkat_kosong_memakai_eceran(): void
    {
        [$botol] = $this->decis()->satuan;
        $ngw = $this->cabang();
        $this->assertSame(38000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));
        $this->assertSame(36500, $this->harga->efektif($botol, $ngw->id, Tingkat::Langganan));
        $this->assertSame(38000, $this->harga->efektif($botol, $ngw->id, Tingkat::Grosir));
    }

    public function test_setiap_satuan_punya_harga_sendiri_tanpa_perkalian_otomatis(): void
    {
        $p = $this->produk('Gramoxone 1 L', [
            ['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 92000],
            ['nama' => 'dus', 'faktor' => 12, 'harga_eceran' => null],
        ]);
        [$botol, $dus] = $p->satuan;
        // K-001: dus tanpa harga tidak bisa dijual, bukan 12 × 92.000.
        $this->assertNull($this->harga->efektif($dus, $this->cabang()->id, Tingkat::Eceran));
        $this->assertSame(92000, $this->harga->efektif($botol, $this->cabang()->id, Tingkat::Eceran));
    }

    public function test_produk_draft_atau_nonaktif_tidak_punya_harga_jual(): void
    {
        $p = $this->decis();
        $p->update(['status' => 'draft']);
        $this->assertNull($this->harga->efektif($p->satuan[0]->fresh(), $this->cabang()->id, Tingkat::Eceran));
    }

    public function test_harga_cabang_hanya_berlaku_di_cabang_dan_tingkat_itu(): void
    {
        [$botol] = $this->decis()->satuan;
        $ngw = $this->cabang();
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->ajukanDanSetujui($botol, $ngw, Tingkat::Eceran, 36000);

        $this->assertSame(36000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));
        $this->assertSame(38000, $this->harga->efektif($botol, $mdn->id, Tingkat::Eceran));
        // Langganan punya harga pusat sendiri, tidak ikut harga cabang Eceran.
        $this->assertSame(36500, $this->harga->efektif($botol, $ngw->id, Tingkat::Langganan));
        // Grosir kosong → ikut Eceran yang berlaku di cabang itu.
        $this->assertSame(36000, $this->harga->efektif($botol, $ngw->id, Tingkat::Grosir));
    }

    public function test_harga_cabang_bermasa_berlaku_kembali_ke_pusat_setelah_lewat_akhir_hari(): void
    {
        [$botol] = $this->decis()->satuan;
        $ngw = $this->cabang();
        $this->ajukanDanSetujui($botol, $ngw, Tingkat::Eceran, 36000, '2026-12-31');

        Carbon::setTestNow('2026-12-31 23:59:59');
        $this->assertSame(36000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));
        Carbon::setTestNow('2027-01-01 00:00:00');
        $this->assertSame(38000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));
    }

    public function test_harga_cabang_berlaku_sejak_disetujui_bukan_sejak_diajukan(): void
    {
        [$botol] = $this->decis()->satuan;
        $ngw = $this->cabang();
        $staf = $this->pengguna('staf', $ngw);
        $this->bertindakSebagai($staf);
        $p = $this->pengajuan->ajukan($staf, $botol, Tingkat::Eceran, 36000, 'x', null);
        $this->assertSame(38000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));

        Carbon::setTestNow('2026-12-16 15:00:00');
        $this->pengajuan->setujui($this->pengguna('owner'), $p, 'Oke');
        $this->assertEquals(Carbon::parse('2026-12-16 15:00:00'), HargaCabang::sole()->berlaku_mulai);
    }

    public function test_persetujuan_terbaru_menggantikan_harga_cabang_lama(): void
    {
        [$botol] = $this->decis()->satuan;
        $ngw = $this->cabang();
        $this->ajukanDanSetujui($botol, $ngw, Tingkat::Eceran, 36000);
        Carbon::setTestNow('2026-12-17 09:00:00');
        $this->ajukanDanSetujui($botol, $ngw, Tingkat::Eceran, 35000);

        $this->assertSame(35000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));
        $this->assertSame(1, HargaCabang::whereNull('dicabut_pada')->count());
    }

    public function test_hanya_owner_yang_bisa_menyetujui(): void
    {
        [$botol] = $this->decis()->satuan;
        $staf = $this->pengguna('staf', $this->cabang());
        $p = $this->pengajuan->ajukan($staf, $botol, Tingkat::Eceran, 36000, 'x', null);

        $this->expectException(AturanBisnisException::class);
        $this->pengajuan->setujui($this->pengguna('admin'), $p, null);
    }

    public function test_hanya_staf_cabang_yang_bisa_mengajukan(): void
    {
        [$botol] = $this->decis()->satuan;
        $this->expectException(AturanBisnisException::class);
        $this->pengajuan->ajukan($this->pengguna('staf', $this->pusat()), $botol, Tingkat::Eceran, 36000, 'x', null);
    }

    public function test_pengajuan_yang_sudah_diputuskan_tidak_bisa_diputuskan_lagi(): void
    {
        [$botol] = $this->decis()->satuan;
        $p = $this->ajukanDanSetujui($botol, $this->cabang(), Tingkat::Eceran, 36000);

        try {
            $this->pengajuan->setujui($this->pengguna('owner'), $p->fresh(), null);
            $this->fail('Seharusnya ditolak');
        } catch (AturanBisnisException $e) {
            $this->assertStringContainsString('sudah disetujui', $e->getMessage());
        }
        $this->assertSame(1, HargaCabang::count());
    }

    public function test_pengajuan_ditolak_tidak_mengubah_harga_dan_tercatat_di_log(): void
    {
        [$botol] = $this->decis()->satuan;
        $ngw = $this->cabang();
        $p = $this->pengajuan->ajukan($this->pengguna('staf', $ngw), $botol, Tingkat::Eceran, 30000, 'x', null);
        $owner = $this->pengguna('owner');
        $this->bertindakSebagai($owner);
        $this->pengajuan->tolak($owner, $p, 'Terlalu murah');

        $this->assertSame('ditolak', $p->fresh()->status);
        $this->assertSame(38000, $this->harga->efektif($botol, $ngw->id, Tingkat::Eceran));
        $log = LogAktivitas::where('aksi', 'persetujuan.diubah')->latest('id')->first();
        $this->assertSame('ditolak', $log->sesudah['status']);
        $this->assertSame($owner->id, $log->pengguna_id);
    }

    public function test_harga_baru_harus_berbeda_dan_positif_dan_masa_berlaku_di_masa_depan(): void
    {
        [$botol] = $this->decis()->satuan;
        $staf = $this->pengguna('staf', $this->cabang());
        foreach ([[38000, null], [0, null], [36000, '2026-12-15']] as [$h, $s]) {
            try {
                $this->pengajuan->ajukan($staf, $botol, Tingkat::Eceran, $h, 'x', $s);
                $this->fail("Harga $h / $s seharusnya ditolak");
            } catch (AturanBisnisException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
