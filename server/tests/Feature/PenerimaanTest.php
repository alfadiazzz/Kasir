<?php

namespace Tests\Feature;

use App\Enums\JenisPerangkat;
use App\Models\BatchStok;
use App\Models\MutasiStok;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\MengamatiPenomoran;
use Tests\TestCase;

class PenerimaanTest extends TestCase
{
    use MengamatiPenomoran;

    private Pengguna $staf;

    private Supplier $supplier;

    private Produk $decis;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->staf = $this->masukSebagai('staf', $this->pusat());
        $this->supplier = Supplier::create(['nama' => 'PT Agro Makmur']);
        // botol (dasar) dan dus isi 12
        $this->decis = $this->produk('Decis 25 EC 100 ml', [
            ['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000],
            ['nama' => 'dus', 'faktor' => 12, 'barcode' => '8991234567895'],
        ]);
    }

    private function kirim(array $baris, string $faktur = 'F-001', ?string $kunci = null)
    {
        return $this->postJson('/api/v1/penerimaan', ['supplier_id' => $this->supplier->id, 'no_faktur' => $faktur, 'baris' => $baris],
            ['Idempotency-Key' => $kunci ?? (string) Str::uuid()]);
    }

    private function dus(string $jumlah = '2', ?int $harga = 360000, ?string $ed = '2027-06-30'): array
    {
        return ['satuan_produk_id' => $this->decis->satuan[1]->id, 'jumlah' => $jumlah, 'tgl_kedaluwarsa' => $ed, 'harga_beli_satuan' => $harga];
    }

    public function test_barang_masuk_menambah_batch_dalam_satuan_dasar_dan_mencatat_mutasi(): void
    {
        $r = $this->kirim([$this->dus('2')])->assertCreated();
        $this->assertSame('PB-261218-001', $r->json('data.nomor'));
        $b = BatchStok::where('produk_id', $this->decis->id)->sole();
        $this->assertSame('24.000', (string) $b->jumlah);
        $this->assertSame('2027-06-30', $b->tgl_kedaluwarsa->toDateString());
        $m = MutasiStok::sole();
        $this->assertSame(['penerimaan', '24.000', 'penerimaan'], [$m->jenis, (string) $m->jumlah, $m->referensi_type]);
        // Staf tidak melihat harga beli (B1).
        $this->assertArrayNotHasKey('harga_beli_satuan', $r->json('data.baris.0'));
    }

    public function test_hpp_rata_rata_tertimbang_dan_tidak_berubah_bila_harga_kosong(): void
    {
        $this->kirim([$this->dus('1', 360000)], 'F-1')->assertCreated(); // 12 botol @30.000
        $this->assertSame('30000.0000', (string) $this->decis->fresh()->hpp_rata);
        $this->kirim([$this->dus('1', 432000)], 'F-2')->assertCreated(); // 12 @36.000 → rata 33.000
        $this->assertSame('33000.0000', (string) $this->decis->fresh()->hpp_rata);
        $r = $this->kirim([$this->dus('1', null)], 'F-3')->assertCreated();
        $this->assertSame('33000.0000', (string) $this->decis->fresh()->hpp_rata);
        $this->assertTrue($r->json('data.harga_beli_belum_lengkap'));
    }

    public function test_ed_wajib_tidak_boleh_lewat_dan_faktur_tidak_boleh_ganda(): void
    {
        $this->kirim([$this->dus('1', 1000, null)])->assertStatus(422)->assertJsonPath('pesan', 'Decis 25 EC 100 ml wajib diisi tanggal kedaluwarsanya.');
        $this->kirim([$this->dus('1', 1000, '2026-12-01')])->assertStatus(422);
        $this->kirim([$this->dus()])->assertCreated();
        $this->kirim([$this->dus()])->assertStatus(409)->assertJsonPath('pesan', 'Faktur F-001 dari PT Agro Makmur sudah pernah dimasukkan.');
        $this->assertSame(1, BatchStok::count());
    }

    public function test_atomik_satu_baris_salah_tidak_ada_yang_tersimpan(): void
    {
        $this->kirim([$this->dus(), ['satuan_produk_id' => 999999, 'jumlah' => '1']])->assertStatus(422);
        $this->assertSame(0, BatchStok::count());
        $this->assertSame(0, MutasiStok::count());
    }

    public function test_baris_penomoran_barang_masuk_dibuat_di_luar_transaksi(): void
    {
        $this->pastikanPenomoranDisiapkanDiLuarTransaksi(fn () => $this->kirim([$this->dus('1')])->assertCreated()->assertJsonPath('data.nomor', 'PB-261218-001'));
    }

    public function test_hanya_dari_pda_pusat(): void
    {
        // Staf pusat yang masuk dari komputer kasir (bukan PDA) ditolak.
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('staf', $this->pusat(), JenisPerangkat::Kasir);
        $this->kirim([$this->dus()])->assertForbidden();
    }

    public function test_owner_melihat_harga_beli_admin_tidak(): void
    {
        $id = $this->kirim([$this->dus()])->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('admin');
        $this->getJson("/api/v1/penerimaan/{$id}")->assertOk()->assertJsonMissingPath('data.baris.0.harga_beli_satuan');
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('owner');
        $this->getJson("/api/v1/penerimaan/{$id}")->assertOk()->assertJsonPath('data.baris.0.harga_beli_satuan', 360000);
    }

    public function test_batal_oleh_admin_mengembalikan_stok_dan_hpp(): void
    {
        $this->kirim([$this->dus('1', 360000)], 'F-1')->assertCreated();
        $id = $this->kirim([$this->dus('1', 432000)], 'F-2')->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('admin');
        $this->postJson("/api/v1/penerimaan/{$id}/batalkan", ['alasan' => 'Salah ketik harga'])->assertOk()->assertJsonPath('data.status', 'batal');
        $this->assertSame('12.000', (string) BatchStok::sole()->jumlah);
        $this->assertSame('30000.0000', (string) $this->decis->fresh()->hpp_rata);
        $this->postJson("/api/v1/penerimaan/{$id}/batalkan", ['alasan' => 'x'])->assertStatus(422);
    }

    public function test_faktur_yang_dibatalkan_boleh_dimasukkan_ulang(): void
    {
        $id = $this->kirim([$this->dus()])->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('owner');
        $this->postJson("/api/v1/penerimaan/{$id}/batalkan", ['alasan' => 'Salah ED'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('staf', $this->pusat());
        $this->kirim([$this->dus('2', 360000, '2027-07-31')])->assertCreated();
    }

    public function test_batal_ditolak_besok_atau_bila_stok_sudah_keluar(): void
    {
        $id = $this->kirim([$this->dus('1')])->json('data.id');
        $this->app['auth']->forgetGuards();
        $this->masukSebagai('admin');
        Carbon::setTestNow('2026-12-19 08:00:00');
        $this->postJson("/api/v1/penerimaan/{$id}/batalkan", ['alasan' => 'x'])->assertStatus(422)
            ->assertJsonPath('pesan', 'Barang masuk hanya bisa dibatalkan di hari yang sama. Koreksi lewat stok opname.');
    }

    public function test_staf_pusat_membatalkan_dengan_pin_owner_admin(): void
    {
        $id = $this->kirim([$this->dus()])->json('data.id');
        $this->postJson("/api/v1/penerimaan/{$id}/batalkan", ['alasan' => 'x'])->assertStatus(422);
        $admin = $this->pengguna('admin');
        $token = $this->postJson('/api/v1/otorisasi', ['pin' => $admin->pinPolos, 'aksi' => 'batalkan_penerimaan', 'subjek' => (string) $id])->assertCreated()->json('data.token');
        $this->postJson("/api/v1/penerimaan/{$id}/batalkan", ['alasan' => 'Salah jumlah', 'token' => $token])->assertOk();
        $this->assertSame('0.000', (string) BatchStok::sole()->jumlah);
    }

    public function test_produk_draft_dan_hubungkan_barcode(): void
    {
        $r = $this->postJson('/api/v1/produk/draft', ['nama' => 'Pupuk Baru 1 kg', 'satuan_dasar' => 'sak', 'barcode' => '8990000000013', 'punya_kedaluwarsa' => false])->assertCreated();
        $this->assertSame('draft', $r->json('data.status'));
        $satuan = $r->json('data.satuan.0.id');
        $this->kirim([['satuan_produk_id' => $satuan, 'jumlah' => '5']])->assertCreated();

        $botol = $this->decis->satuan[0];
        $this->postJson("/api/v1/produk/{$this->decis->id}/hubungkan-barcode", ['satuan_produk_id' => $botol->id, 'barcode' => '8990000000020'])->assertOk();
        $this->assertSame('8990000000020', $botol->fresh()->barcode);
        $this->postJson("/api/v1/produk/{$this->decis->id}/hubungkan-barcode", ['satuan_produk_id' => $botol->id, 'barcode' => '8990000000037'])->assertStatus(422);
    }

    public function test_supplier_ditambah_staf_pusat_diubah_admin(): void
    {
        $this->postJson('/api/v1/supplier', ['nama' => 'CV Tani Jaya'])->assertCreated();
        $this->postJson('/api/v1/supplier', ['nama' => 'CV Tani Jaya'])->assertStatus(422);
        $this->getJson('/api/v1/supplier?cari=Tani')->assertOk()->assertJsonCount(1, 'data');
        $s = Supplier::where('nama', 'CV Tani Jaya')->sole();
        $this->patchJson("/api/v1/supplier/{$s->id}", ['aktif' => false])->assertForbidden();
    }
}
