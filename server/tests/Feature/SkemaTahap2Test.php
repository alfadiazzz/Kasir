<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SkemaTahap2Test extends TestCase
{
    public function test_tabel_tahap_2_ada(): void
    {
        foreach (['pelanggan', 'rekening', 'sesi_kas', 'pengeluaran_kas', 'penomoran', 'transaksi', 'transaksi_baris', 'transaksi_baris_batch', 'pembayaran', 'otorisasi'] as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), "tabel $tabel belum ada");
        }
    }

    public function test_satu_sesi_kas_per_perangkat_per_hari(): void
    {
        $lokasi = $this->cabang();
        $perangkat = $this->perangkat('kasir', $lokasi);
        $staf = $this->pengguna('staf', $lokasi);
        $baris = ['lokasi_id' => $lokasi->id, 'perangkat_id' => $perangkat->id, 'tanggal' => '2026-12-17', 'dibuka_oleh' => $staf->id, 'dibuka_pada' => now(), 'modal_awal' => 100000, 'status' => 'buka'];
        DB::table('sesi_kas')->insert($baris);

        $this->expectException(QueryException::class);
        DB::table('sesi_kas')->insert($baris);
    }

    public function test_nomor_transaksi_unik(): void
    {
        $this->assertTrue(collect(Schema::getIndexes('transaksi'))->contains(fn ($i) => $i['unique'] && $i['columns'] === ['nomor']));
    }

    public function test_penomoran_unik_per_lokasi_jenis_tanggal(): void
    {
        $this->assertTrue(collect(Schema::getIndexes('penomoran'))->contains(fn ($i) => $i['unique'] && $i['columns'] === ['lokasi_id', 'jenis', 'tanggal']));
    }

    public function test_hak_baru_terdaftar_dengan_peran_yang_benar(): void
    {
        $o = $this->pengguna('owner');
        $a = $this->pengguna('admin');
        $c = $this->pengguna('staf', $this->cabang());
        $g = $this->pengguna('staf', $this->pusat());

        // [hak => [owner, admin, staf cabang, staf gudang pusat]]
        $harapan = [
            'transaksi.buat' => [false, false, true, false],
            'transaksi.lihat' => [true, true, true, false],
            'transaksi.batalkan' => [false, false, true, false],
            'pelanggan.lihat' => [true, true, true, false],
            'pelanggan.tambah' => [true, true, true, false],
            'pelanggan.atur_tingkat' => [true, true, false, false],
            'rekening.lihat' => [true, true, true, false],
            'rekening.kelola' => [true, false, false, false],
            'kas.kelola' => [false, false, true, false],
            'kas.lihat' => [true, true, true, false],
            'katalog.sinkron' => [false, false, true, false],
        ];
        foreach ($harapan as $hak => $hasil) {
            foreach ([$o, $a, $c, $g] as $i => $p) {
                $this->assertSame($hasil[$i], Gate::forUser($p->fresh())->allows($hak), "$hak untuk ".['owner', 'admin', 'cabang', 'gudang'][$i]);
            }
        }
    }
}
