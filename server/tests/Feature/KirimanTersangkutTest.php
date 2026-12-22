<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnisException;
use App\Models\Bon;
use App\Models\KunciIdempotensi;
use App\Models\MutasiStok;
use App\Models\Pelanggan;
use App\Models\Pelunasan;
use App\Models\Pembayaran;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\PoinRiwayat;
use App\Models\Retur;
use App\Models\Transaksi;
use App\Support\KunciKirim;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Tahap4TestCase;

/** K-614: server mati di tengah kiriman; kiriman ulang dengan kunci yang sama tercatat tepat sekali. */
class KirimanTersangkutTest extends Tahap4TestCase
{
    /** true = "server mati": catatan kunci tertinggal tanpa respons (tidak diperbarui, tidak dihapus). */
    private bool $mati = false;

    protected function setUp(): void
    {
        parent::setUp();
        KunciIdempotensi::updating(fn () => $this->mati ? false : null);
        KunciIdempotensi::deleting(fn () => $this->mati ? false : null);
    }

    private function isiJual(int $botol = 5): array
    {
        return [
            'pelanggan_id' => $this->budi->id, 'bon' => true, 'pembayaran' => $this->tunai(100000),
            'baris' => [['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => (string) $botol, 'harga_satuan' => 38000]],
        ];
    }

    private function kirim(string $jalur, array $isi, string $kunci)
    {
        return $this->postJson("/api/v1/$jalur", $isi, ['Idempotency-Key' => $kunci]);
    }

    /** Server mati setelah data tersimpan, sebelum responsnya tersimpan. */
    private function kirimLaluMati(string $jalur, array $isi, string $kunci): void
    {
        $this->mati = true;
        $this->kirim($jalur, $isi, $kunci)->assertCreated();
        $this->mati = false;
        $this->assertNull(KunciIdempotensi::where('kunci', $kunci)->sole()->status_respons);
    }

    /** Server mati sebelum data tersimpan: transaksi database batal, catatan kunci tertinggal. */
    private function matiSebelumTersimpan(string $model, string $jalur, array $isi, string $kunci): void
    {
        $this->mati = true;
        $batal = true;
        $model::created(function () use (&$batal) {
            if ($batal) {
                throw new \RuntimeException('listrik mati');
            }
        });
        $this->kirim($jalur, $isi, $kunci)->assertStatus(500);
        $this->mati = $batal = false;
        $this->assertSame(0, $model::count());
        $this->assertNull(KunciIdempotensi::where('kunci', $kunci)->sole()->status_respons);
    }

    /** Semua angka yang hanya boleh berubah sekali. */
    private function keadaan(): array
    {
        return [
            Transaksi::count(), Pelunasan::count(), Retur::count(), $this->stokNgw(), MutasiStok::count(), Pembayaran::count(), (int) Pembayaran::sum('jumlah'),
            Bon::get(['jumlah', 'terbayar', 'berkurang_retur', 'status'])->toArray(), (int) Pelanggan::find($this->budi->id)->saldo_poin, PoinRiwayat::count(),
            $this->getJson("/api/v1/kas/{$this->sesi->id}/ringkasan")->json('data.uang_seharusnya'),
        ];
    }

    public function test_penjualan_yang_sudah_tersimpan_dikembalikan_struknya(): void
    {
        $k = (string) Str::uuid();
        $this->kirimLaluMati('transaksi', $this->isiJual(), $k);
        $sebelum = $this->keadaan();

        $this->kirim('transaksi', $this->isiJual(), $k)->assertCreated()->assertJsonPath('data.id', Transaksi::sole()->id)
            ->assertJsonPath('data.total', 190000)->assertJsonPath('data.bon', 90000)->assertJsonPath('data.baris.0.jumlah', '5.000');
        $this->assertSame($sebelum, $this->keadaan());
        $this->assertSame([1, '50.000', 100000], [$sebelum[0], $sebelum[3], $sebelum[10]]);
        $this->kirim('transaksi', $this->isiJual(), $k)->assertCreated()->assertHeader('Idempotent-Replay', 'true');
    }

    public function test_penjualan_yang_belum_tersimpan_disimpan_tepat_sekali(): void
    {
        $k = (string) Str::uuid();
        $this->matiSebelumTersimpan(Transaksi::class, 'transaksi', $this->isiJual(), $k);
        $this->assertSame('55.000', $this->stokNgw());

        $this->kirim('transaksi', $this->isiJual(), $k)->assertCreated();
        $sesudah = $this->keadaan();
        $this->assertSame([1, '50.000', 100000], [$sesudah[0], $sesudah[3], $sesudah[10]]);
        $this->kirim('transaksi', $this->isiJual(), $k)->assertCreated();
        $this->assertSame($sesudah, $this->keadaan());
    }

    public function test_struk_tetap_ditemukan_walau_catatan_kunci_sudah_hilang_dan_kas_sudah_ditutup(): void
    {
        $k = (string) Str::uuid();
        $id = $this->kirim('transaksi', $this->isiJual(), $k)->assertCreated()->json('data.id');
        KunciIdempotensi::query()->delete();
        $this->sesi->update(['status' => 'tutup']);
        $this->kirim('transaksi', $this->isiJual(), $k)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertSame(1, Transaksi::count());
    }

    public function test_kunci_sama_dengan_isi_berbeda_ditolak(): void
    {
        $k = (string) Str::uuid();
        $this->kirimLaluMati('transaksi', $this->isiJual(), $k);
        $this->kirim('transaksi', $this->isiJual(6), $k)->assertStatus(409)->assertJsonPath('data.kode', 'kunci_dipakai');
        KunciIdempotensi::query()->delete(); // tinggal kunci di baris transaksi
        $this->kirim('transaksi', $this->isiJual(6), $k)->assertStatus(409)->assertJsonPath('data.kode', 'kunci_dipakai');
        $this->assertSame([1, '50.000'], [Transaksi::count(), $this->stokNgw()]);
    }

    public function test_kunci_dari_perangkat_lain_ditolak(): void
    {
        $k = (string) Str::uuid();
        $this->kirimLaluMati('transaksi', $this->isiJual(), $k);
        $nomor = Transaksi::sole()->nomor;

        $this->ganti('staf', $this->ngw);
        $lain = Perangkat::where('jenis', 'kasir')->latest('id')->firstOrFail();
        $this->assertNotSame($this->kasir->id, $lain->id);
        $this->bukaKas($lain);
        $r = $this->kirim('transaksi', $this->isiJual(), $k)->assertStatus(409)->assertJsonPath('data.kode', 'kunci_dipakai');
        $this->assertStringContainsString($nomor, $r->json('pesan'));
        $this->assertSame([1, '50.000'], [Transaksi::count(), $this->stokNgw()]);
    }

    /** Kiriman pertama masih berjalan = baris catatannya sedang dikunci koneksi lain. */
    public function test_dua_kiriman_bersamaan_yang_kedua_diminta_menunggu(): void
    {
        $k = (string) Str::uuid();
        config(['database.connections.lain' => config('database.connections.'.config('database.default'))]);
        $lain = DB::connection('lain');
        // Baris ini harus benar-benar ter-commit supaya terlihat dari dua koneksi; kunci acak, dihapus di akhir.
        $id = $lain->table('kunci_idempotensi')->insertGetId([
            'kunci' => $k, 'pemilik' => 'perangkat:'.$this->kasir->id, 'rute' => 'POST api/v1/transaksi', 'dibuat_pada' => now(),
            'hash_isi' => str_repeat('a', 64),
        ]);
        try {
            $lain->beginTransaction();
            $lain->table('kunci_idempotensi')->where('id', $id)->lockForUpdate()->first();
            $mulai = microtime(true);
            $kirim = new KunciKirim($k, str_repeat('a', 64), $id);
            try {
                $kirim->cari(Transaksi::class, $this->kasir->id);
                $this->fail('Seharusnya diminta menunggu.');
            } catch (AturanBisnisException $e) {
                $this->assertSame([409, ['kode' => 'sedang_diproses'], true], [$e->status, $e->data, $kirim->sibuk]);
            }
            $this->assertLessThan(5, microtime(true) - $mulai);
            $lain->rollBack(); // kiriman pertama selesai atau mati: kuncinya lepas
            $this->assertNull((new KunciKirim($k, str_repeat('a', 64), $id))->cari(Transaksi::class, $this->kasir->id));
        } finally {
            DB::rollBack(); // lepaskan kunci baris milik koneksi test sebelum menghapus
            DB::beginTransaction();
            $lain->table('kunci_idempotensi')->where('id', $id)->delete();
            $lain->disconnect();
        }
    }

    public function test_baris_lama_tanpa_kunci_tetap_sah(): void
    {
        $this->jualBon(1);
        $this->jualBon(1);
        Transaksi::query()->update(['kunci_kirim' => null, 'hash_kirim' => null]);
        $this->assertSame(2, Transaksi::whereNull('kunci_kirim')->count());
        $this->kirim('transaksi', $this->isiJual(), (string) Str::uuid())->assertCreated();
        $this->assertSame(3, Transaksi::count());
    }

    public function test_pelunasan_tepat_sekali(): void
    {
        $this->jualBon(5);
        $isi = ['pelanggan_id' => $this->budi->id, 'jumlah' => 50000, 'metode' => 'tunai', 'uang_diterima' => 50000];
        $k = (string) Str::uuid();
        $this->matiSebelumTersimpan(Pelunasan::class, 'pelunasan', $isi, $k);
        $this->kirimLaluMati('pelunasan', $isi, $k);
        $sebelum = $this->keadaan();
        $this->kirim('pelunasan', $isi, $k)->assertCreated()->assertJsonPath('data.id', Pelunasan::sole()->id)->assertJsonPath('data.sisa_bon_pelanggan', 140000);
        $this->assertSame($sebelum, $this->keadaan());
        $this->kirim('pelunasan', ['jumlah' => 60000, 'uang_diterima' => 60000] + $isi, $k)->assertStatus(409);
    }

    public function test_retur_dan_proses_retur_tepat_sekali(): void
    {
        $t = Transaksi::with('baris')->findOrFail($this->jual(6, $this->tunai(228000), $this->budi->id)->assertCreated()->json('data.id'));
        $isi = fn (string $n) => ['transaksi_id' => $t->id, 'tersegel' => true, 'baris' => [['transaksi_baris_id' => $t->baris[0]->id, 'jumlah' => $n, 'kondisi' => 'baik']]];
        $k = (string) Str::uuid();
        $this->matiSebelumTersimpan(Retur::class, 'retur', $isi('1'), $k);
        $this->kirimLaluMati('retur', $isi('1'), $k);
        $sebelum = $this->keadaan();
        $this->assertSame('50.000', $sebelum[3]);
        $this->kirim('retur', $isi('1'), $k)->assertCreated()->assertJsonPath('data.id', Retur::sole()->id);
        $this->assertSame($sebelum, $this->keadaan());

        // Di luar syarat (lebih lama dari batas hari): menunggu persetujuan, lalu diproses.
        DB::table('transaksi')->where('id', $t->id)->update(['dibuat_pada' => now()->subDays(60)]);
        $k2 = (string) Str::uuid();
        $this->kirimLaluMati('retur', $isi('2'), $k2);
        $id = $this->kirim('retur', $isi('2'), $k2)->assertCreated()->assertJsonPath('data.status', 'menunggu')->json('data.id');
        $this->assertSame(1, Persetujuan::where('jenis', 'retur')->count());
        $this->ganti('admin');
        $this->postJson('/api/v1/persetujuan/'.Persetujuan::sole()->id.'/setujui')->assertOk();
        $this->kembaliKeKasir();

        $k3 = (string) Str::uuid();
        $this->mati = true;
        $this->kirim("retur/$id/proses", [], $k3)->assertSuccessful();
        $this->mati = false;
        $sebelum = $this->keadaan();
        $this->kirim("retur/$id/proses", [], $k3)->assertSuccessful()->assertJsonPath('data.status', 'selesai');
        $this->assertSame($sebelum, $this->keadaan());
        $this->assertSame('52.000', $sebelum[3]);
        $this->kirim("retur/$id/proses", [], (string) Str::uuid())->assertStatus(422);
    }
}
