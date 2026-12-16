<?php

namespace Tests\Feature;

use App\Models\Impor;
use App\Models\LogAktivitas;
use App\Models\Produk;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KatalogApiTest extends TestCase
{
    private function dataProduk(array $ubah = []): array
    {
        return array_merge([
            'nama' => 'Gramoxone 276 SL 1 L',
            'merek' => 'Syngenta',
            'kategori_id' => $this->kategori('Herbisida')->id,
            'bahan_aktif' => 'Parakuat diklorida',
            'satuan' => [
                ['nama' => 'botol', 'faktor' => 1, 'adalah_dasar' => true, 'barcode' => '8992761111014', 'harga_eceran' => 92000, 'harga_langganan' => 90000],
                ['nama' => 'dus', 'faktor' => 12, 'adalah_dasar' => false, 'harga_eceran' => 1080000],
            ],
        ], $ubah);
    }

    public function test_buat_produk_dengan_satuan_bertingkat_barcode_dan_harga(): void
    {
        $this->masukSebagai('admin');
        $r = $this->postJson('/api/v1/produk', $this->dataProduk())->assertCreated();

        $r->assertJsonPath('data.nama', 'Gramoxone 276 SL 1 L')
            ->assertJsonPath('data.satuan.0.nama', 'botol')
            ->assertJsonPath('data.satuan.0.faktor', '1.000')
            ->assertJsonPath('data.satuan.1.faktor', '12.000')
            ->assertJsonPath('data.satuan.1.harga_eceran', 1080000)
            ->assertJsonPath('data.satuan.1.bisa_dijual', true);
        $this->assertMatchesRegularExpression('/^20\d{11}$/', $r->json('data.kode_internal'));
        $this->assertMatchesRegularExpression('/^P\d{6}$/', $r->json('data.kode'));
        $this->assertTrue(LogAktivitas::where('aksi', 'produk.dibuat')->exists());
    }

    public function test_barcode_ean13_salah_ditolak_dengan_pesan_jelas(): void
    {
        $this->masukSebagai('owner');
        $data = $this->dataProduk();
        $data['satuan'][0]['barcode'] = '8992761111015';
        $this->postJson('/api/v1/produk', $data)->assertStatus(422)
            ->assertJsonPath('pesan', 'Barcode 8992761111015 digit ceknya salah. Periksa lagi angkanya.');
        $this->assertSame(0, Produk::count());
    }

    public function test_barcode_tidak_boleh_dipakai_dua_produk(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/produk', $this->dataProduk())->assertCreated();
        $this->postJson('/api/v1/produk', $this->dataProduk(['nama' => 'Lain']))->assertStatus(422)
            ->assertJsonPath('pesan', 'Barcode 8992761111014 sudah dipakai oleh Gramoxone 276 SL 1 L (botol).');
    }

    public function test_wajib_tepat_satu_satuan_dasar_berfaktor_1(): void
    {
        $this->masukSebagai('owner');
        $d = $this->dataProduk();
        $d['satuan'][1]['adalah_dasar'] = true;
        $this->postJson('/api/v1/produk', $d)->assertStatus(422)->assertJsonPath('pesan', 'Produk wajib punya tepat satu satuan dasar.');
        $d = $this->dataProduk();
        $d['satuan'][0]['faktor'] = 2;
        $this->postJson('/api/v1/produk', $d)->assertStatus(422)->assertJsonPath('pesan', 'Faktor satuan dasar harus 1.');
    }

    public function test_validasi_berbahasa_indonesia(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/produk', ['satuan' => []])->assertStatus(422)
            ->assertJsonPath('pesan', 'Nama wajib diisi.')
            ->assertJsonPath('galat.kategori_id.0', 'Kategori wajib diisi.');
    }

    public function test_cari_produk_dengan_barcode_satuan_dan_kode_internal(): void
    {
        $this->masukSebagai('owner');
        $p = $this->postJson('/api/v1/produk', $this->dataProduk())->json('data');
        $this->getJson('/api/v1/barcode/8992761111014')->assertOk()->assertJsonPath('satuan.nama', 'botol');
        $this->getJson('/api/v1/barcode/'.$p['kode_internal'])->assertOk()->assertJsonPath('satuan.adalah_dasar', true);
        $this->getJson('/api/v1/barcode/0000000000000')->assertNotFound()->assertJsonPath('pesan', 'Data tidak ditemukan.');
        $this->getJson('/api/v1/produk?cari=gramox')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_atur_harga_tingkat_dan_harga_efektif(): void
    {
        $this->masukSebagai('owner');
        $p = $this->postJson('/api/v1/produk', $this->dataProduk())->json('data');
        $botol = $p['satuan'][0]['id'];
        $this->putJson("/api/v1/satuan/{$botol}/harga", ['harga_eceran' => 95000, 'harga_langganan' => null, 'harga_grosir' => 91000])->assertOk();
        $ngw = $this->cabang();
        $this->getJson("/api/v1/harga/efektif?satuan_produk_id={$botol}&lokasi_id={$ngw->id}&tingkat=langganan")
            ->assertOk()->assertJson(['harga' => 95000, 'sumber' => 'pusat', 'tingkat_dipakai' => 'eceran']);
        $this->putJson("/api/v1/satuan/{$botol}/harga", ['harga_eceran' => null, 'harga_langganan' => 90000, 'harga_grosir' => null])
            ->assertStatus(422)->assertJsonPath('pesan', 'Isi harga Eceran dulu sebelum harga Langganan/Grosir.');
    }

    public function test_produk_dengan_riwayat_stok_tidak_bisa_dihapus_tapi_bisa_dinonaktifkan(): void
    {
        $owner = $this->masukSebagai('owner');
        $p = $this->produk();
        DB::transaction(fn () => app(StokService::class)->tambah($p, $this->cabang()->id, '5', '2027-01-01', 'stok_awal',
            Impor::create(['jenis' => 'stok_awal', 'nama_file' => 'x', 'pengguna_id' => $owner->id])));

        $this->deleteJson("/api/v1/produk/{$p->id}")->assertStatus(409)
            ->assertJsonPath('pesan', 'Decis 25 EC 100 ml sudah punya riwayat stok, jadi tidak bisa dihapus. Nonaktifkan saja.');
        $this->postJson("/api/v1/produk/{$p->id}/nonaktifkan")->assertOk()->assertJsonPath('data.status', 'nonaktif');
    }

    public function test_produk_tanpa_riwayat_bisa_dihapus(): void
    {
        $this->masukSebagai('owner');
        $p = $this->produk();
        $this->deleteJson("/api/v1/produk/{$p->id}")->assertOk();
        $this->assertSame(0, Produk::count());
    }

    public function test_satuan_dasar_tidak_bisa_dihapus_atau_diubah_faktornya(): void
    {
        $this->masukSebagai('owner');
        $p = $this->produk('Decis', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 38000], ['nama' => 'dus', 'faktor' => 40, 'harga_eceran' => 1480000]]);
        [$botol, $dus] = $p->satuan;
        $this->deleteJson("/api/v1/satuan/{$botol->id}")->assertStatus(422);
        $this->patchJson("/api/v1/satuan/{$botol->id}", ['faktor' => 2])->assertStatus(422)->assertJsonPath('pesan', 'Faktor satuan dasar selalu 1.');
        $this->patchJson("/api/v1/satuan/{$dus->id}", ['faktor' => 24])->assertOk()->assertJsonPath('data.faktor', '24.000');
        $this->postJson("/api/v1/produk/{$p->id}/satuan", ['nama' => 'pak', 'faktor' => 6, 'harga_eceran' => 225000])->assertCreated();
    }

    public function test_tambah_cabang_dan_kode_lokasi_unik(): void
    {
        $this->masukSebagai('owner');
        $this->postJson('/api/v1/lokasi', ['kode' => 'SNE', 'nama' => 'Cabang Sine', 'jenis' => 'cabang'])->assertCreated();
        $this->postJson('/api/v1/lokasi', ['kode' => 'SNE', 'nama' => 'Lain', 'jenis' => 'cabang'])->assertStatus(422)->assertJsonPath('pesan', 'Kode sudah dipakai.');
        $this->postJson('/api/v1/lokasi', ['kode' => 'sn', 'nama' => 'x', 'jenis' => 'cabang'])->assertStatus(422)->assertJsonPath('pesan', 'Kode lokasi harus 2–5 huruf kapital, mis. NGW.');
        $this->pusat();
        $this->postJson('/api/v1/lokasi', ['kode' => 'PS2', 'nama' => 'Pusat 2', 'jenis' => 'pusat'])->assertStatus(422);
    }
}
