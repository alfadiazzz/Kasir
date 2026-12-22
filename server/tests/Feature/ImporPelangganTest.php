<?php

namespace Tests\Feature;

use App\Models\Bon;
use App\Models\Pelanggan;
use App\Models\PoinRiwayat;
use Illuminate\Http\UploadedFile;
use Tests\Tahap4TestCase;

/** K-615, K-616. */
class ImporPelangganTest extends Tahap4TestCase
{
    private const KEPALA = "nama;no_hp;desa;tingkat;batas_bon;sisa_bon;tanggal_bon;kode_lokasi\n";

    private const ISI = self::KEPALA."Pak Tarno;+62 812-3456-7890;Karangasri;langganan;2.000.000;750.000;15-10-2026;NGW\nBu Sri;;Beran;;;;;\nBu Sri;;Beran;;;120.000;01/11/2026;ngw\n";

    private function unggah(string $isi, string $peran = 'owner')
    {
        $this->ganti($peran);
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $isi);

        return $this->post('/api/v1/impor/pelanggan', ['file' => new UploadedFile($path, 'pelanggan.csv', 'text/csv', null, true)], ['Accept' => 'application/json']);
    }

    private function terapkan(int $id)
    {
        return $this->postJson("/api/v1/impor/$id/terapkan", [], $this->kunci());
    }

    private function galat(string $baris, string $peran = 'owner'): string
    {
        return collect($this->unggah(self::KEPALA.$baris, $peran)->assertCreated()->assertJsonPath('data.bisa_diterapkan', false)->json('data.galat'))->pluck('pesan')->implode(' ');
    }

    public function test_pratinjau_tidak_menulis_lalu_terapkan_membuat_pelanggan_dan_bon_awal(): void
    {
        $r = $this->unggah(self::ISI)->assertCreated()->assertJsonPath('data.galat', [])->assertJsonPath('data.ringkasan.pelanggan_baru', 2)
            ->assertJsonPath('data.ringkasan.bon_awal', 2)->assertJsonPath('data.ringkasan.total_bon_awal', 'Rp870.000');
        $this->assertSame([1, 0], [Pelanggan::count(), Bon::count()]);
        $this->terapkan($r->json('data.id'))->assertOk()->assertJsonPath('data.status', 'diterapkan');

        $t = Pelanggan::where('no_hp', '081234567890')->sole();
        $this->assertSame(['Pak Tarno', 'Karangasri', 'langganan', 2000000, 0], [$t->nama, $t->alamat, $t->tingkat, (int) $t->batas_bon, (int) $t->saldo_poin]);
        $this->assertSame(1, Pelanggan::where('nama', 'Bu Sri')->count());
        $this->getJson("/api/v1/pelanggan/{$t->id}/bon")->assertOk()->assertJsonPath('data.sisa_bon', 750000)->assertJsonPath('data.bon.0.nomor_transaksi', 'Bon awal')
            ->assertJsonPath('data.bon.0.transaksi_id', null)->assertJsonPath('data.bon.0.lokasi.kode', 'NGW');
        $this->assertStringStartsWith('2026-10-15', $this->getJson('/api/v1/bon')->assertOk()->json('data.0.tanggal'));
    }

    public function test_masuk_piutang_tetapi_bukan_omzet_laba_kas_atau_poin(): void
    {
        $uang = fn () => [
            $this->getJson('/api/v1/laporan/penjualan?dari=2026-10-01&sampai='.today()->toDateString())->assertOk()->json('data.ringkasan'),
            $this->getJson('/api/v1/laporan/laba?dari=2026-10-01&sampai='.today()->toDateString())->assertOk()->json('data.ringkasan'),
            $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertOk()->json('data.uang_seharusnya'),
        ];
        $this->ganti('owner');
        $sebelum = $uang();
        $this->terapkan($this->unggah(self::ISI)->json('data.id'))->assertOk();
        $this->assertSame($sebelum, $uang());
        $this->assertSame(0, PoinRiwayat::count());
        $this->getJson('/api/v1/laporan/piutang')->assertOk()->assertJsonPath('data.ringkasan.0.nilai', 870000);
        $this->getJson('/api/v1/bon/ringkasan')->assertOk()->assertJsonPath('data.total', 870000);
        $this->getJson('/api/v1/beranda')->assertOk()->assertJsonPath('data.piutang', 870000)->assertJsonPath('data.omzet', 0);
    }

    public function test_dilunasi_bersama_bon_biasa_yang_tertua_dulu_tanpa_poin_dan_bisa_dibatalkan(): void
    {
        $this->terapkan($this->unggah(self::KEPALA."Pak Budi;;;;;50.000;01-10-2026;NGW\n")->assertJsonPath('data.galat', [])->json('data.id'))->assertOk();
        $this->assertSame(1, Pelanggan::where('nama', 'Pak Budi')->count());
        $this->kembaliKeKasir();
        $this->jualBon(1); // 38.000, lebih baru
        $r = $this->postJson('/api/v1/pelunasan', ['pelanggan_id' => $this->budi->id, 'jumlah' => 60000, 'metode' => 'tunai', 'uang_diterima' => 60000], $this->kunci())->assertCreated()
            ->assertJsonPath('data.alokasi.0.nomor_transaksi', 'Bon awal')->assertJsonPath('data.alokasi.0.lunas', true)->assertJsonPath('data.alokasi.0.jumlah', 50000)
            ->assertJsonPath('data.alokasi.1.jumlah', 10000)->assertJsonPath('data.sisa_bon_pelanggan', 28000);
        $this->assertSame(1, (int) $this->budi->fresh()->saldo_poin); // hanya dari Rp10.000 bon biasa
        $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->assertJsonPath('data.uang_seharusnya', 60000);

        $id = $r->json('data.id');
        $token = $this->token($this->admin, 'batalkan_pelunasan', (string) $id);
        $this->postJson("/api/v1/pelunasan/$id/batalkan", ['token' => $token, 'alasan' => 'Salah'])->assertOk();
        $this->assertSame([88000, 0], [(int) Bon::where('status', 'belum_lunas')->sum('sisa'), (int) $this->budi->fresh()->saldo_poin]);
    }

    public function test_bon_awal_ikut_menghitung_batas_bon(): void
    {
        $this->terapkan($this->unggah(self::KEPALA."Pak Budi;;;;;990.000;01-10-2026;NGW\n")->json('data.id'))->assertOk();
        $this->kembaliKeKasir();
        $this->jual(1, [], $this->budi->id, ['bon' => true])->assertStatus(422)->assertJsonPath('data.izin_bon.sisa_bon', 990000);
    }

    public function test_berkas_yang_sama_dua_kali_tidak_menggandakan(): void
    {
        $a = $this->unggah(self::ISI)->json('data.id');
        $b = $this->unggah(self::ISI)->json('data.id'); // diperiksa sebelum yang pertama diterapkan
        $this->terapkan($a)->assertOk();
        $this->terapkan($b)->assertStatus(409);
        $keadaan = fn () => [Pelanggan::count(), Bon::count(), (int) Bon::sum('sisa')];
        $this->assertSame([3, 2, 870000], $keadaan());

        // Datanya berubah di aplikasi dan bonnya sudah lunas: tetap tidak masuk lagi.
        Pelanggan::where('nama', 'Pak Tarno')->sole()->update(['no_hp' => '089999999999', 'nama' => 'H. Tarno']);
        Bon::query()->update(['terbayar' => 0, 'status' => 'batal']);
        $r = $this->unggah(self::ISI)->assertCreated()->assertJsonPath('data.ringkasan.dilewati', 2)->assertJsonPath('data.ringkasan.pelanggan_baru', 0)->assertJsonPath('data.galat', []);
        $this->terapkan($r->json('data.id'))->assertOk();
        $this->assertSame([3, 2, 870000], $keadaan());
    }

    public function test_jumlah_bon_awal_yang_diubah_ditolak_supaya_tidak_dobel(): void
    {
        $this->terapkan($this->unggah(self::ISI)->json('data.id'))->assertOk();
        $this->assertStringContainsString('sudah punya bon awal di cabang ini', $this->galat("Pak Tarno;081234567890;Karangasri;;;700.000;15-10-2026;NGW\n"));
        $this->cabang('MDN', 'Cabang Madiun'); // cabang lain: buku bon lain, boleh
        $this->unggah(self::KEPALA."Pak Tarno;081234567890;Karangasri;;;700.000;15-10-2026;MDN\n")->assertJsonPath('data.galat', []);
    }

    public function test_pelanggan_yang_sudah_ada_tidak_diubah(): void
    {
        $r = $this->unggah(self::KEPALA."pak budi;;;grosir;5.000.000;10.000;01-10-2026;NGW\n")->assertJsonPath('data.galat', [])->assertJsonPath('data.ringkasan.pelanggan_baru', 0);
        $this->assertStringContainsString('Datanya tidak diubah', $r->json('data.peringatan.0.pesan'));
        $this->terapkan($r->json('data.id'))->assertOk();
        $b = $this->budi->fresh();
        $this->assertSame(['Pak Budi', 'eceran', 1000000], [$b->nama, $b->tingkat, (int) $b->batas_bon]);
    }

    public function test_galat_per_baris(): void
    {
        $this->budi->update(['no_hp' => '081111111111']);
        $g = $this->galat(";;;;;;;\nx;;;;;;;\n;0812;Y;;;;;\nA;123;;;;;;\nB;;;vip;;;;\nC;;;;abc;;;\nD;;;;;10.000;;NGW\nE;;;;;10.000;01-01-2099;NGW\nF;;;;;10.000;01-10-2026;XXX\nPak Lain;081111111111;;;;;;\nG;;;;;;;\nG;;;;;;;\nUmum;;;;;;;\n");
        foreach (['Baris 4: nama wajib', 'Baris 5: no_hp "123"', 'tingkat "vip"', 'batas_bon "abc" bukan angka', 'Baris 8: tanggal_bon dan kode_lokasi wajib', 'belum terjadi', "'XXX' bukan cabang", 'atas nama Pak Budi', 'sama persis dengan baris 12', '"Umum"'] as $harap) {
            $this->assertStringContainsString($harap, $g);
        }
        $this->assertSame(1, Pelanggan::count());
    }

    public function test_hp_dari_sel_angka_excel_tanpa_nol_di_depan(): void
    {
        $this->terapkan($this->unggah(self::KEPALA."Pak Hp;81234567899;;;;;;\n")->assertJsonPath('data.galat', [])->json('data.id'))->assertOk();
        $this->assertTrue(Pelanggan::where('no_hp', '081234567899')->exists());
    }

    public function test_hak_akses_admin_boleh_kecuali_batas_bon_dan_staf_tidak(): void
    {
        $this->assertStringContainsString('hanya bisa diisi Owner', $this->galat("Pak A;;;;500.000;;;\n", 'admin'));
        $this->terapkan($this->unggah(self::KEPALA."Pak A;;;grosir;;;;\n", 'admin')->assertJsonPath('data.galat', [])->json('data.id'))->assertOk();
        $this->unggah(self::ISI, 'staf')->assertForbidden();
        $this->ganti('admin');
        $this->assertStringContainsString('nama;no_hp;desa;tingkat;batas_bon;sisa_bon;tanggal_bon;kode_lokasi', $this->get('/api/v1/impor/templat/pelanggan')->assertOk()->getContent());
    }
}
