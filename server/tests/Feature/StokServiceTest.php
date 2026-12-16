<?php

namespace Tests\Feature;

use App\Exceptions\StokTidakCukupException;
use App\Models\BatchStok;
use App\Models\Impor;
use App\Models\MutasiStok;
use App\Services\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StokServiceTest extends TestCase
{
    private StokService $stok;

    private Impor $dok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stok = app(StokService::class);
        Carbon::setTestNow('2026-12-16 10:00:00');
        $owner = $this->pengguna('owner');
        $this->bertindakSebagai($owner);
        $this->dok = Impor::create(['jenis' => 'stok_awal', 'nama_file' => 'x.csv', 'pengguna_id' => $owner->id]);
    }

    private function tambah($produk, $lokasi, string $jumlah, ?string $ed): void
    {
        DB::transaction(fn () => $this->stok->tambah($produk, $lokasi->id, $jumlah, $ed, 'stok_awal', $this->dok));
    }

    public function test_tambah_stok_membuat_batch_dan_satu_baris_mutasi_dengan_referensi(): void
    {
        $p = $this->produk();
        $ngw = $this->cabang();
        $this->tambah($p, $ngw, '24', '2027-06-30');

        $batch = BatchStok::sole();
        $this->assertSame('24.000', $batch->jumlah);
        $mutasi = MutasiStok::sole();
        $this->assertSame('stok_awal', $mutasi->jenis);
        $this->assertSame('24.000', $mutasi->jumlah);
        $this->assertSame('24.000', $mutasi->saldo_setelah);
        $this->assertTrue($mutasi->referensi->is($this->dok));
    }

    public function test_tambah_ke_batch_ed_sama_menggabungkan_dan_ed_kosong_tetap_unik(): void
    {
        $p = $this->produk('Sprayer Swan 16 L', [['nama' => 'unit', 'faktor' => 1, 'harga_eceran' => 350000]], ['punya_kedaluwarsa' => false]);
        $ngw = $this->cabang();
        $this->tambah($p, $ngw, '3', null);
        $this->tambah($p, $ngw, '2', null);

        $this->assertSame(1, BatchStok::count());
        $this->assertSame('5.000', BatchStok::sole()->jumlah);
        $this->assertSame(2, MutasiStok::count());
    }

    public function test_kurangi_mengambil_batch_fefo_ed_terdekat_dulu_tanpa_ed_terakhir(): void
    {
        $p = $this->produk('Benih campur', [], ['punya_kedaluwarsa' => false]);
        $ngw = $this->cabang();
        $this->tambah($p, $ngw, '5', '2027-12-31');
        $this->tambah($p, $ngw, '3', '2027-01-31');
        $this->tambah($p, $ngw, '4', null);

        $ambil = DB::transaction(fn () => $this->stok->kurangiFefo($p, $ngw->id, '6', 'penjualan', $this->dok));

        $this->assertSame([['2027-01-31', '3.000'], ['2027-12-31', '3.000']],
            array_map(fn ($a) => [$a['batch']->tgl_kedaluwarsa?->toDateString(), $a['jumlah']], $ambil));
        $this->assertSame('6.000', $this->stok->tersedia($p, $ngw->id));
    }

    public function test_batch_kedaluwarsa_tidak_diambil(): void
    {
        $p = $this->produk();
        $ngw = $this->cabang();
        $this->tambah($p, $ngw, '10', '2026-12-15'); // sudah lewat
        $this->tambah($p, $ngw, '2', '2026-12-16');  // hari ini masih boleh

        $this->assertSame('2.000', $this->stok->tersedia($p, $ngw->id));
        $this->expectException(StokTidakCukupException::class);
        DB::transaction(fn () => $this->stok->kurangiFefo($p, $ngw->id, '3', 'penjualan', $this->dok));
    }

    public function test_stok_tidak_boleh_negatif_dan_tidak_ada_yang_berubah(): void
    {
        $p = $this->produk();
        $ngw = $this->cabang();
        $this->tambah($p, $ngw, '1', '2027-06-30');

        try {
            DB::transaction(fn () => $this->stok->kurangiFefo($p, $ngw->id, '2', 'penjualan', $this->dok));
            $this->fail('Seharusnya ditolak');
        } catch (StokTidakCukupException $e) {
            $this->assertSame('Stok Decis 25 EC 100 ml tinggal 1 botol, diminta 2 botol.', $e->getMessage());
        }
        $this->assertSame('1.000', BatchStok::sole()->jumlah);
        $this->assertSame(1, MutasiStok::count());
    }

    public function test_database_menolak_jumlah_batch_negatif(): void
    {
        $p = $this->produk();
        $ngw = $this->cabang();
        $this->tambah($p, $ngw, '1', '2027-06-30');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('batch_stok')->update(['jumlah' => -1]);
    }

    public function test_stok_hanya_bisa_diubah_di_dalam_transaksi_database(): void
    {
        $p = $this->produk();
        $this->expectException(\LogicException::class);
        // RefreshDatabase membungkus test dalam transaksi, jadi level dasarnya 1.
        $this->stok->wajibTransaksi = DB::transactionLevel() + 1;
        $this->stok->tambah($p, $this->cabang()->id, '1', '2027-01-01', 'stok_awal', $this->dok);
    }

    public function test_mutasi_tidak_bisa_diubah_atau_dihapus(): void
    {
        $p = $this->produk();
        $this->tambah($p, $this->cabang(), '1', '2027-06-30');
        $m = MutasiStok::sole();
        $this->expectException(\LogicException::class);
        $m->update(['jumlah' => 5]);
    }

    public function test_jumlah_harus_positif(): void
    {
        $p = $this->produk();
        $this->expectException(\App\Exceptions\AturanBisnisException::class);
        $this->tambah($p, $this->cabang(), '0', '2027-06-30');
    }
}
