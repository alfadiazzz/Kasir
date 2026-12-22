<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\Bon;
use App\Models\SesiKas;
use App\Models\SuratJalan;
use App\Models\Transaksi;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\MenjualPadaWaktu;
use Tests\Tahap4TestCase;

/** Delapan laporan dan ekspor Excel (rencana Tahap 5 C2, C5, B3, B4). */
class LaporanTest extends Tahap4TestCase
{
    use MenjualPadaWaktu;

    private const JENIS = ['penjualan', 'produk', 'laba', 'piutang', 'tutup-kas', 'mutasi-stok', 'nilai-stok', 'opname', 'hampir-ed'];

    private function laporan(string $jenis, string $q = 'dari=2026-12-01&sampai=2026-12-22'): array
    {
        return $this->getJson("/api/v1/laporan/$jenis?$q")->assertOk()->json('data');
    }

    private function angka(array $laporan, string $label): mixed
    {
        return collect($laporan['ringkasan'])->firstWhere('label', $label)['nilai'] ?? $this->fail("Tidak ada '$label': ".json_encode($laporan['ringkasan']));
    }

    private function tabel(array $laporan, string $kunci): array
    {
        return collect($laporan['tabel'])->firstWhere('kunci', $kunci)['baris'];
    }

    /** @return array<string, list<array>> nama lembar → baris */
    private function excel(string $jenis, string $q = 'dari=2026-12-01&sampai=2026-12-22'): array
    {
        $r = $this->get("/api/v1/laporan/$jenis/ekspor?$q")->assertOk();
        $this->assertStringContainsString('spreadsheetml', $r->headers->get('Content-Type'));
        $reader = new Reader;
        $reader->open($r->baseResponse->getFile()->getPathname());
        $hasil = [];
        foreach ($reader->getSheetIterator() as $s) {
            foreach ($s->getRowIterator() as $row) {
                $hasil[$s->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $hasil;
    }

    /** Dua cabang, bon, void, retur beda hari, retur rusak. */
    private function dataCampuran(): void
    {
        $mdn = $this->kasirMadiun();
        $a = $this->jualPada('2026-12-20 09:00:00', 5);
        $this->jualPada('2026-12-21 10:00:00', 3, null, ['pelanggan_id' => $this->budi->id, 'bon' => true, 'pembayaran' => $this->tunai(14000)]);
        $this->jualPada('2026-12-21 11:00:00', 7, $mdn);
        $this->jualPada('2026-12-21 12:00:00', 2)->update(['status' => 'batal']);
        $b = $this->jualPada('2026-12-22 09:00:00', 4);
        $this->returPada('2026-12-22 10:00:00', $a, '1');
        $this->returPada('2026-12-22 11:00:00', $b, '2', 'rusak');
    }

    public function test_beranda_laporan_dan_excel_menghasilkan_angka_yang_sama(): void
    {
        $this->dataCampuran();
        $this->ganti('owner');
        foreach (['2026-12-20', '2026-12-21', '2026-12-22'] as $tgl) {
            $beranda = $this->getJson("/api/v1/beranda?tanggal=$tgl")->json('data');
            $q = "dari=$tgl&sampai=$tgl";
            $jual = $this->laporan('penjualan', $q);
            $this->assertSame($beranda['omzet'], $this->angka($jual, 'Omzet'), $tgl);
            $this->assertSame($beranda['transaksi'], $this->angka($jual, 'Transaksi'), $tgl);
            $this->assertSame($beranda['bon_baru'], $this->angka($jual, 'Bon'), $tgl);
            $this->assertSame($beranda['omzet'], array_sum(array_column($this->tabel($jual, 'cabang'), 'omzet')));
            $this->assertSame($beranda['omzet'], $this->angka($this->laporan('produk', $q), 'Omzet'));
            $this->assertSame($beranda['omzet'], $this->angka($this->laporan('laba', $q), 'Omzet'));
            $xl = $this->excel('penjualan', $q);
            $this->assertSame($beranda['omzet'], array_sum(array_column(array_slice($xl['Per cabang'], 1), 1)));
        }
        $semua = $this->laporan('penjualan');
        $this->assertSame(16 * 38000, $this->angka($semua, 'Omzet')); // 5+3+7+4−1−2
        $this->assertCount(22, $this->tabel($semua, 'hari'));
        $this->assertSame($this->angka($semua, 'Omzet'), array_sum(array_column($this->tabel($semua, 'hari'), 'omzet')));
        $this->assertSame($this->angka($semua, 'Penjualan'), $this->angka($semua, 'Tunai') + $this->angka($semua, 'Transfer') + $this->angka($semua, 'Bon'));
        $this->assertSame((int) round(19 * 38000 / 4), $this->angka($semua, 'Rata-rata per transaksi'));
        $this->assertSame(['garis', 'batang'], array_column($semua['grafik'], 'jenis'));
    }

    public function test_filter_lokasi_dan_kategori(): void
    {
        $this->dataCampuran();
        $alat = $this->produk('Cangkul', [['nama' => 'unit', 'faktor' => 1, 'harga_eceran' => 95000]], ['kategori_id' => $this->kategori('Alat')->id, 'punya_kedaluwarsa' => false]);
        $this->isiStok($alat, $this->ngw, '5', null);
        // satu transaksi berisi dua kategori
        $this->jualPada('2026-12-22 13:00:00', 1, null, ['pembayaran' => $this->tunai(133000), 'baris' => [
            ['satuan_produk_id' => $alat->satuan[0]->id, 'jumlah' => '1', 'harga_satuan' => 95000],
            ['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => '1', 'harga_satuan' => 38000],
        ]]);
        $this->ganti('owner');
        $q = 'dari=2026-12-01&sampai=2026-12-22';
        $semua = $this->angka($this->laporan('penjualan', $q), 'Omzet');
        $k = fn (string $nama, string $jenis = 'penjualan') => $this->angka($this->laporan($jenis, "$q&kategori=".$this->kategori($nama)->id), 'Omzet');
        $this->assertSame(95000, $k('Alat'));
        $this->assertSame($semua, $k('Alat') + $k('Insektisida'));
        $this->assertSame(95000, $k('Alat', 'produk'));
        $this->assertSame(95000, $k('Alat', 'laba'));
        $this->assertSame(7 * 38000, $this->angka($this->laporan('penjualan', $q.'&lokasi='.$this->cabang('MDN')->id), 'Omzet'));
        $this->assertSame(['Alat', 'Insektisida'], collect($this->tabel($this->laporan('produk', $q), 'kategori'))->pluck('kategori')->sort()->values()->all());
    }

    public function test_laba_mengikuti_contoh_b3(): void
    {
        $this->decis->update(['hpp_rata' => '30000']);
        $t = $this->jualPada('2026-12-21 09:00:00', 10);
        $this->decis->update(['hpp_rata' => '35000']); // harga modal hari ini tidak mengubah laba penjualan lama
        $this->ganti('owner');
        $this->assertSame(80000, $this->angka($this->laporan('laba'), 'Laba kotor'));
        $this->returPada('2026-12-22 09:00:00', $t, '1');
        $l = $this->laporan('laba');
        $this->assertSame(72000, $this->angka($l, 'Laba kotor'));
        $this->assertSame(270000, $this->angka($l, 'Harga modal'));
        $this->assertSame(21, $this->angka($l, 'Persen laba')); // 72.000 / 342.000
        $this->returPada('2026-12-22 10:00:00', $t, '1', 'rusak');
        $l = $this->laporan('laba');
        $this->assertSame(72000 - 38000, $this->angka($l, 'Laba kotor'));
        foreach (['hari', 'cabang', 'produk'] as $tabel) {
            $this->assertSame(34000, array_sum(array_column($this->tabel($l, $tabel), 'laba')), $tabel);
        }
    }

    public function test_barang_tanpa_harga_modal_tidak_ikut_laba_dan_disebut(): void
    {
        $this->jualPada('2026-12-21 09:00:00', 2); // Decis belum punya HPP
        $regent = $this->produk('Regent', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 10000]], ['hpp_rata' => '7500.4567']);
        $this->isiStok($regent, $this->ngw, '10', '2027-06-30');
        $t = $this->jualPada('2026-12-21 10:00:00', 1, null, ['pembayaran' => $this->tunai(30000), 'baris' => [['satuan_produk_id' => $regent->satuan[0]->id, 'jumlah' => '3', 'harga_satuan' => 10000]]]);
        $rusak = Transaksi::where('id', '!=', $t->id)->sole();
        $this->returPada('2026-12-22 09:00:00', $rusak, '1', 'rusak'); // penjualannya tidak dihitung, jadi rugi-nya juga tidak
        $this->ganti('owner');
        $l = $this->laporan('laba');
        $this->assertSame(68000, $this->angka($l, 'Omzet'));
        $this->assertSame(22501, $this->angka($l, 'Harga modal'));
        $this->assertSame(7499, $this->angka($l, 'Laba kotor'));
        $this->assertSame(25, $this->angka($l, 'Persen laba'));
        $this->assertSame(38000, $this->angka($l, 'Belum ada harga modal'));
        $this->assertStringContainsString('Rp38.000 penjualan belum ada harga modalnya', $l['catatan'][0]);
        $this->assertSame(['Decis 25 EC 100 ml'], array_column($this->tabel($l, 'tanpa_modal'), 'nama'));
    }

    public function test_admin_tidak_pernah_menerima_laba_atau_harga_modal(): void
    {
        $this->decis->update(['hpp_rata' => '31234.5678']);
        $this->dataCampuran();
        $this->ganti('admin');
        $this->getJson('/api/v1/laporan/laba')->assertForbidden()->assertJsonPath('pesan', 'Anda tidak punya akses untuk tindakan ini.');
        $this->getJson('/api/v1/laporan/laba/ekspor')->assertForbidden();
        $this->assertNotContains('laba', array_column($this->getJson('/api/v1/laporan')->json('data'), 'jenis'));
        foreach (array_diff(self::JENIS, ['laba']) as $jenis) {
            foreach ([json_encode($this->laporan($jenis)), json_encode($this->excel($jenis))] as $isi) {
                $this->assertDoesNotMatchRegularExpression('/hpp|laba|harga modal|31234|31235/i', $isi, $jenis);
            }
        }
    }

    public function test_nilai_stok_modal_untuk_owner_dan_eceran_untuk_admin(): void
    {
        $this->decis->update(['hpp_rata' => '30000.5']);
        BatchStok::create(['produk_id' => $this->decis->id, 'lokasi_id' => $this->ngw->id, 'tgl_kedaluwarsa' => '2027-06-30', 'kondisi' => 'rusak', 'jumlah' => '2']);
        $tanpa = $this->produk('Tanpa modal', [['nama' => 'botol', 'faktor' => 1, 'harga_eceran' => 1000]]);
        $this->isiStok($tanpa, $this->ngw, '4', '2027-06-30');
        $sj = SuratJalan::create(['nomor' => 'SJ-1', 'asal_lokasi_id' => $this->pusat()->id, 'tujuan_lokasi_id' => $this->ngw->id, 'arah' => 'kirim', 'status' => 'dikirim', 'dibuat_oleh' => $this->owner->id]);
        $sj->baris()->create(['produk_id' => $this->decis->id, 'satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah_dikirim_dasar' => '10'])->batch()->create(['jumlah_dasar' => '10']);

        $this->ganti('owner');
        $l = $this->laporan('nilai-stok', '');
        $this->assertSame((int) round(55 * 30000.5), $this->angka($l, 'Nilai stok (harga modal)'));
        $this->assertSame(60001, $this->angka($l, 'Barang rusak'));
        $this->assertSame(300005, $this->angka($l, 'Dalam perjalanan'));
        $this->assertStringContainsString('1 barang', $l['catatan'][0]);
        $this->ganti('admin');
        $l = $this->laporan('nilai-stok', '');
        $this->assertSame(55 * 38000 + 4000, $this->angka($l, 'Nilai stok (harga eceran)'));
        $this->assertSame(76000, $this->angka($l, 'Barang rusak'));
        $ngw = collect($this->tabel($l, 'lokasi'))->firstWhere('lokasi', 'Cabang Ngawi');
        $this->assertSame([55 * 38000 + 4000, 76000, 380000], [$ngw['nilai'], $ngw['rusak'], $ngw['perjalanan']]);
        $this->assertSame('55.000', collect($this->tabel($l, 'produk'))->firstWhere('nama', $this->decis->nama)['jumlah']);
    }

    public function test_piutang_dikelompokkan_menurut_umur(): void
    {
        foreach ([[30, 1], [31, 2], [60, 3], [61, 4], [90, 5], [91, 6]] as [$hari, $botol]) {
            $this->jualPada(Carbon::parse(self::SEKARANG)->subDays($hari)->setTime(23, 0)->toDateTimeString(), $botol, null, ['pelanggan_id' => $this->budi->id, 'bon' => true, 'pembayaran' => []]);
        }
        $this->ganti('admin');
        $l = $this->laporan('piutang', '');
        $this->assertSame((int) Bon::sum('sisa'), $this->angka($l, 'Total piutang'));
        $this->assertSame([38000, 5 * 38000, 9 * 38000, 6 * 38000], array_column($l['grafik'][0]['data'], 'nilai'));
        $p = $this->tabel($l, 'pelanggan')[0];
        $this->assertSame(['Pak Budi', 6, 21 * 38000, 91], [$p['pelanggan'], $p['jumlah_bon'], $p['sisa'], $p['umur_hari']]);
        $this->assertSame(0, $this->angka($this->laporan('piutang', 'lokasi='.$this->cabang('MDN', 'Cabang Madiun')->id), 'Total piutang'));
    }

    public function test_tutup_kas_mutasi_dan_hampir_kedaluwarsa(): void
    {
        $t = $this->jualPada('2026-12-22 09:00:00', 6);
        $this->sesi->update(['status' => 'tutup', 'modal_awal' => 50000, 'uang_seharusnya' => 278000, 'uang_dihitung' => 258000, 'selisih' => -20000]);
        $this->jualPada('2026-12-21 09:00:00', 1);
        $this->ganti('admin');

        $l = $this->laporan('tutup-kas');
        $this->assertSame([1, 1, -20000, 0], array_map(fn ($x) => $this->angka($l, $x), ['Belum ditutup', 'Selisih di atas batas', 'Total kurang', 'Total lebih']));
        $b = $this->tabel($l, 'kas')[0]; // terbaru dulu
        $this->assertSame(['2026-12-22', 'tutup', 50000, 278000, 258000, -20000], [$b['tanggal'], $b['status'], $b['modal_awal'], $b['seharusnya'], $b['dihitung'], $b['selisih']]);
        $this->assertSame(1, SesiKas::where('status', 'buka')->count());

        $l = $this->laporan('mutasi-stok', 'dari=2026-12-22&sampai=2026-12-22&lokasi='.$this->ngw->id);
        $jual = array_values(array_filter($this->tabel($l, 'mutasi'), fn ($m) => $m['dokumen'] === $t->nomor));
        $this->assertSame(['-1.000', '-5.000'], array_column($jual, 'jumlah'));
        $this->assertSame(['Penjualan', 'Decis 25 EC 100 ml', '0.000'], [$jual[1]['jenis'], $jual[1]['nama'], $jual[1]['saldo']]);

        $this->isiStok($this->decis, $this->ngw, '3', '2027-02-15');
        $this->isiStok($this->decis, $this->ngw, '2', '2026-12-01');
        $l = $this->laporan('hampir-ed', '');
        $this->assertSame([-21, 55], array_column($this->tabel($l, 'batch'), 'sisa_hari'));
        $this->assertSame(1, $this->angka($l, 'Sudah lewat'));
    }

    public function test_tabel_berhalaman_tetapi_excel_lengkap(): void
    {
        foreach (range(1, 51) as $i) {
            $this->isiStok($this->decis, $this->ngw, '1', Carbon::parse('2027-07-01')->addDays($i)->toDateString());
        }
        $this->ganti('owner');
        $q = 'dari=2026-12-22&sampai=2026-12-22';
        $t = $this->laporan('mutasi-stok', $q)['tabel'][0];
        $this->assertSame([53, 50], [$t['jumlah_baris'], count($t['baris'])]);
        $l = $this->laporan('mutasi-stok', "$q&tabel=mutasi&halaman=2");
        $this->assertCount(1, $l['tabel']);
        $this->assertCount(3, $l['tabel'][0]['baris']);
        $this->assertCount(54, $this->excel('mutasi-stok', $q)['Mutasi stok']); // judul + 53
        $this->getJson("/api/v1/laporan/mutasi-stok?$q&tabel=xyz")->assertStatus(422);
        $this->patchJson('/api/v1/pengaturan', ['nilai' => ['laporan_ekspor_maks_baris' => 10]])->assertOk();
        $this->getJson("/api/v1/laporan/mutasi-stok/ekspor?$q")->assertStatus(422)->assertJsonPath('pesan', 'Laporan ini 53 baris, paling banyak 10 per berkas Excel. Perpendek periodenya atau pilih satu cabang.');
    }

    public function test_excel_berisi_angka_dan_teks_tidak_menjadi_rumus(): void
    {
        $this->decis->update(['nama' => '=1+1']);
        $this->jualPada('2026-12-22 09:00:00', 2);
        $this->ganti('owner');
        $xl = $this->excel('produk');
        $this->assertSame(['Ringkasan', 'Per produk', 'Per kategori'], array_keys($xl));
        $this->assertSame('=1+1', $xl['Per produk'][1][0]);
        $this->assertContains(76000, $xl['Per produk'][1]);
        $this->assertContains('2026-12-01 s.d. 2026-12-22', array_merge(...array_map('array_values', $xl['Ringkasan'])));
    }

    public function test_batas_periode_dan_jenis_tidak_dikenal(): void
    {
        $this->ganti('owner');
        $this->getJson('/api/v1/laporan/penjualan?dari=2025-12-22&sampai=2026-12-22')->assertOk(); // 366 hari
        $this->getJson('/api/v1/laporan/penjualan?dari=2025-12-21&sampai=2026-12-22')->assertStatus(422)->assertJsonPath('pesan', 'Periode paling panjang 366 hari.');
        $this->getJson('/api/v1/laporan/penjualan?dari=2026-12-22&sampai=2026-12-01')->assertStatus(422);
        $this->getJson('/api/v1/laporan/entah')->assertNotFound();
        $this->assertSame(self::JENIS, array_column($this->getJson('/api/v1/laporan')->json('data'), 'jenis'));
        foreach (self::JENIS as $jenis) {
            $this->excel($jenis); // tanpa data pun berkasnya sah
        }
    }
}
