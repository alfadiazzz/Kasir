<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\MutasiStok;
use App\Models\Produk;
use App\Models\SatuanProduk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImporTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
        foreach (['Insektisida', 'Herbisida', 'Pupuk', 'Alat'] as $k) {
            $this->kategori($k);
        }
    }

    private function csv(string $isi, string $nama = 'data.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $isi);

        return new UploadedFile($path, $nama, 'text/csv', null, true);
    }

    private function unggah(string $jenis, UploadedFile $f)
    {
        return $this->post("/api/v1/impor/{$jenis}", ['file' => $f], ['Accept' => 'application/json']);
    }

    private function terapkan(int $id)
    {
        return $this->postJson("/api/v1/impor/{$id}/terapkan", [], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private const KATALOG = <<<'CSV'
kode_produk;nama;merek;kategori;bahan_aktif;punya_kedaluwarsa;dijual_curah;satuan;faktor;satuan_dasar;barcode;harga_eceran;harga_langganan;harga_grosir;aktif
DEC100;Decis 25 EC 100 ml;Bayer;Insektisida;Deltametrin;ya;tidak;botol;1;ya;8992761111014;38.000;36.500;;ya
DEC100;Decis 25 EC 100 ml;Bayer;Insektisida;Deltametrin;ya;tidak;dus;40;tidak;;1.480.000;;1.440.000;ya
UREA;Urea Non-Subsidi;;Pupuk;;ya;ya;kg;1;ya;;9.000;;;ya
UREA;Urea Non-Subsidi;;Pupuk;;ya;ya;sak;50;tidak;;Rp425.000;;;ya
SPR16;Sprayer Swan 16 L;Swan;Alat;;tidak;tidak;unit;1;ya;;350.000;;;ya
CSV;

    public function test_impor_katalog_pratinjau_tidak_menulis_lalu_terapkan(): void
    {
        $this->masukSebagai('admin');
        $r = $this->unggah('katalog', $this->csv(self::KATALOG))->assertCreated();
        $r->assertJsonPath('data.ringkasan.produk_baru', 3)
            ->assertJsonPath('data.ringkasan.satuan', 5)
            ->assertJsonPath('data.galat', [])
            ->assertJsonPath('data.bisa_diterapkan', true);
        $this->assertSame(0, Produk::count(), 'Pratinjau tidak boleh menulis katalog');

        $this->terapkan($r->json('data.id'))->assertOk()->assertJsonPath('data.status', 'diterapkan');
        $this->assertSame(3, Produk::count());
        $dus = SatuanProduk::where('nama', 'dus')->sole();
        $this->assertSame('40.000', $dus->faktor);
        $this->assertSame(1480000, $dus->harga_eceran);
        $this->assertSame(1440000, $dus->harga_grosir);
        $this->assertSame(425000, SatuanProduk::where('nama', 'sak')->sole()->harga_eceran);
        $this->assertTrue(Produk::where('kode', 'UREA')->sole()->dijual_curah);
        $this->assertFalse(Produk::where('kode', 'SPR16')->sole()->punya_kedaluwarsa);
    }

    public function test_impor_ulang_file_yang_sama_memperbarui_bukan_menggandakan(): void
    {
        $this->masukSebagai('owner');
        $this->terapkan($this->unggah('katalog', $this->csv(self::KATALOG))->json('data.id'))->assertOk();
        $ubah = str_replace('38.000', '39.000', self::KATALOG);
        $r = $this->unggah('katalog', $this->csv($ubah))->assertJsonPath('data.ringkasan.produk_diperbarui', 3)->assertJsonPath('data.ringkasan.produk_baru', 0);
        $this->terapkan($r->json('data.id'))->assertOk();
        $this->assertSame(3, Produk::count());
        $this->assertSame(5, SatuanProduk::count());
        $this->assertSame(39000, SatuanProduk::where('barcode', '8992761111014')->sole()->harga_eceran);
    }

    public function test_galat_per_baris_dan_tidak_bisa_diterapkan(): void
    {
        $this->masukSebagai('owner');
        $buruk = <<<'CSV'
kode_produk;nama;kategori;satuan;faktor;satuan_dasar;barcode;harga_eceran
A1;Produk A;Insektisda;botol;1;ya;8992761111015;10.000
B1;Produk B;Herbisida;botol;1;tidak;;10.000
C1;Produk C;Herbisida;botol;1;ya;;sepuluh
D1;;Herbisida;botol;1;ya;;
CSV;
        $r = $this->unggah('katalog', $this->csv($buruk))->assertCreated();
        $pesan = array_column($r->json('data.galat'), 'pesan');
        $this->assertContains("Baris 2: kategori 'Insektisda' tidak dikenal (maksud Anda 'Insektisida'?). Tambahkan kategorinya dulu di Data › Kategori.", $pesan);
        $this->assertContains('Baris 2: barcode 8992761111015 digit ceknya salah.', $pesan);
        $this->assertContains('Baris 3: produk B1 harus punya tepat satu satuan dasar (kolom satuan_dasar = ya), sekarang 0.', $pesan);
        $this->assertContains('Baris 4: harga "sepuluh" bukan angka.', $pesan);
        $this->assertContains('Baris 5: kolom nama wajib diisi.', $pesan);
        $r->assertJsonPath('data.bisa_diterapkan', false);

        $this->terapkan($r->json('data.id'))->assertStatus(422);
        $this->assertSame(0, Produk::count());
    }

    public function test_satuan_tanpa_harga_eceran_jadi_peringatan(): void
    {
        $this->masukSebagai('owner');
        $csv = "kode_produk;nama;kategori;satuan;faktor;satuan_dasar;harga_eceran\nX;Produk X;Alat;unit;1;ya;\n";
        $r = $this->unggah('katalog', $this->csv($csv))->assertJsonPath('data.bisa_diterapkan', true);
        $this->assertSame('Baris 2: Produk X (unit) belum punya harga Eceran, jadi belum bisa dijual.', $r->json('data.peringatan.0.pesan'));
    }

    public function test_kolom_wajib_hilang_ditolak(): void
    {
        $this->masukSebagai('owner');
        $this->unggah('katalog', $this->csv("nama;satuan\nA;b\n"))->assertStatus(422)
            ->assertJsonPath('pesan', 'Kolom berikut tidak ditemukan di file: kode_produk, kategori, faktor. Unduh templat untuk melihat susunan kolom.');
    }

    public function test_csv_berpemisah_koma_dengan_desimal_titik(): void
    {
        $this->masukSebagai('owner');
        $csv = "kode_produk,nama,kategori,satuan,faktor,satuan_dasar,harga_eceran,dijual_curah\nU,Urea,Pupuk,kg,1,ya,9000,ya\nU,Urea,Pupuk,ons,0.1,tidak,1000,ya\n";
        $r = $this->unggah('katalog', $this->csv($csv))->assertJsonPath('data.galat', []);
        $this->terapkan($r->json('data.id'))->assertOk();
        $this->assertSame('0.100', SatuanProduk::where('nama', 'ons')->sole()->faktor);
    }

    public function test_impor_dari_excel_xlsx(): void
    {
        $this->masukSebagai('owner');
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['kode_produk', 'nama', 'kategori', 'satuan', 'faktor', 'satuan_dasar', 'harga_eceran']));
        $w->addRow(Row::fromValues(['GRM', 'Gramoxone 1 L', 'Herbisida', 'botol', 1, 'ya', 92000]));
        $w->close();
        $f = new UploadedFile($path, 'katalog.xlsx', null, null, true);
        $r = $this->unggah('katalog', $f)->assertCreated()->assertJsonPath('data.galat', []);
        $this->terapkan($r->json('data.id'))->assertOk();
        $this->assertSame(92000, SatuanProduk::sole()->harga_eceran);
    }

    private function siapkanKatalog(): void
    {
        $this->terapkan($this->unggah('katalog', $this->csv(self::KATALOG))->json('data.id'))->assertOk();
    }

    public function test_impor_stok_awal_konversi_ke_satuan_dasar_dan_mutasi_stok_awal(): void
    {
        $this->masukSebagai('owner');
        $this->siapkanKatalog();
        $ngw = $this->cabang();
        $csv = <<<'CSV'
kode_lokasi;kode_produk;barcode;satuan;jumlah;tgl_kedaluwarsa;harga_modal_per_satuan
NGW;DEC100;;dus;2;30-06-2027;1.240.000
NGW;;8992761111014;;12;31/01/2027;31.000
NGW;UREA;;kg;137,5;12-2027;8.200
NGW;SPR16;;unit;3;;300.000
CSV;
        $r = $this->unggah('stok_awal', $this->csv($csv))->assertCreated()->assertJsonPath('data.galat', []);
        $this->assertSame(0, BatchStok::count());
        $this->terapkan($r->json('data.id'))->assertOk();

        $decis = Produk::where('kode', 'DEC100')->sole();
        $batch = BatchStok::where('produk_id', $decis->id)->orderBy('tgl_kedaluwarsa')->get();
        $this->assertSame([['2027-01-31', '12.000'], ['2027-06-30', '80.000']], $batch->map(fn ($b) => [$b->tgl_kedaluwarsa->toDateString(), $b->jumlah])->all());
        $this->assertSame('137.500', BatchStok::where('produk_id', Produk::where('kode', 'UREA')->value('id'))->sole()->jumlah);
        $this->assertSame('2027-12-31', BatchStok::where('produk_id', Produk::where('kode', 'UREA')->value('id'))->sole()->tgl_kedaluwarsa->toDateString());
        $this->assertNull(BatchStok::where('produk_id', Produk::where('kode', 'SPR16')->value('id'))->sole()->tgl_kedaluwarsa);
        $this->assertSame(4, MutasiStok::where('jenis', 'stok_awal')->where('referensi_type', 'impor')->where('referensi_id', $r->json('data.id'))->count());

        // HPP per botol: (80 × 31.000 + 12 × 31.000) / 92 = 31.000
        $this->assertSame('31000.0000', $decis->fresh()->hpp_rata);
        $this->assertSame('8200.0000', Produk::where('kode', 'UREA')->sole()->hpp_rata);
    }

    public function test_stok_awal_galat_dan_peringatan(): void
    {
        $this->masukSebagai('owner');
        $this->siapkanKatalog();
        $this->cabang();
        $csv = <<<'CSV'
kode_lokasi;kode_produk;satuan;jumlah;tgl_kedaluwarsa;harga_modal_per_satuan
XXX;DEC100;botol;1;30-06-2027;
NGW;DEC100;botol;1,5;30-06-2027;
NGW;DEC100;botol;2;;
NGW;DEC100;liter;2;30-06-2027;
NGW;DEC100;botol;2;01-12-2026;
NGW;ZZZ;botol;2;30-06-2027;
CSV;
        $r = $this->unggah('stok_awal', $this->csv($csv));
        $pesan = array_column($r->json('data.galat'), 'pesan');
        $this->assertContains("Baris 2: lokasi 'XXX' tidak dikenal.", $pesan);
        $this->assertContains('Baris 3: Decis 25 EC 100 ml tidak dijual curah, jadi jumlahnya harus bulat (sekarang 1,5 botol).', $pesan);
        $this->assertContains('Baris 4: Decis 25 EC 100 ml wajib punya tanggal kedaluwarsa.', $pesan);
        $this->assertContains("Baris 5: Decis 25 EC 100 ml tidak punya satuan 'liter'.", $pesan);
        $this->assertContains('Baris 7: kode_produk ZZZ tidak ada di katalog. Impor katalog dulu.', $pesan);
        $peringatan = array_column($r->json('data.peringatan'), 'pesan');
        $this->assertContains('Baris 6: Decis 25 EC 100 ml sudah kedaluwarsa (2026-12-01); stok tercatat tapi tidak bisa dijual.', $peringatan);
    }

    public function test_impor_stok_awal_kedua_kali_diberi_peringatan_menambah(): void
    {
        $this->masukSebagai('owner');
        $this->siapkanKatalog();
        $this->cabang();
        $csv = "kode_lokasi;kode_produk;jumlah;tgl_kedaluwarsa\nNGW;SPR16;3;\n";
        $this->terapkan($this->unggah('stok_awal', $this->csv($csv))->json('data.id'))->assertOk();
        $r = $this->unggah('stok_awal', $this->csv($csv));
        $this->assertContains('Lokasi Cabang Ngawi sudah pernah diimpor stok awalnya. Impor ini akan MENAMBAH stok, bukan mengganti.', array_column($r->json('data.peringatan'), 'pesan'));
    }

    public function test_impor_yang_sama_tidak_bisa_diterapkan_dua_kali(): void
    {
        $this->masukSebagai('owner');
        $id = $this->unggah('katalog', $this->csv(self::KATALOG))->json('data.id');
        $this->terapkan($id)->assertOk();
        $this->terapkan($id)->assertStatus(409)->assertJsonPath('pesan', 'Impor ini sudah diterapkan.');
    }

    public function test_templat_bisa_diunduh(): void
    {
        $this->masukSebagai('owner');
        $r = $this->get('/api/v1/impor/templat/stok_awal')->assertOk();
        $this->assertStringContainsString('kode_lokasi;kode_produk;barcode;satuan;jumlah;tgl_kedaluwarsa;harga_modal_per_satuan', $r->getContent());
    }
}
