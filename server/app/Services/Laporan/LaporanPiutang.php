<?php

namespace App\Services\Laporan;

use Illuminate\Support\Facades\DB;

/** Keadaan sekarang: semua bon yang belum lunas, umur dihitung dari tanggal transaksinya (atau tanggal bon awal). */
class LaporanPiutang
{
    /** Batas atas umur (hari) → judul; rencana C2. */
    private const UMUR = [30 => '0–30 hari', 60 => '31–60 hari', 90 => '61–90 hari', PHP_INT_MAX => '> 90 hari'];

    public function buat(Saringan $f): array
    {
        $bon = DB::table('bon AS b')->leftJoin('transaksi AS t', 't.id', '=', 'b.transaksi_id')->join('pelanggan AS p', 'p.id', '=', 'b.pelanggan_id')->join('lokasi AS l', 'l.id', '=', 'b.lokasi_id')
            ->where('b.status', 'belum_lunas')->when($f->lokasi, fn ($q) => $q->where('b.lokasi_id', $f->lokasi))
            ->selectRaw('b.pelanggan_id, p.nama AS pelanggan, p.no_hp, b.lokasi_id, COALESCE(l.nama_toko, l.nama) AS lokasi, b.sisa, DATE(COALESCE(t.dibuat_pada, b.tanggal_awal)) AS tanggal, DATEDIFF(?, COALESCE(t.dibuat_pada, b.tanggal_awal)) AS umur', [today()->toDateString()])->get()
            ->map(function ($b) {
                $b->kelompok = array_find_key(self::UMUR, fn ($_, $batas) => (int) $b->umur <= $batas);

                return $b;
            });
        $umur = collect(self::UMUR)->map(fn ($judul, $batas) => ['label' => $judul, 'nilai' => (int) $bon->where('kelompok', $batas)->sum('sisa')])->values();
        $isi = fn ($g) => ['sisa' => (int) $g->sum('sisa'), 'jumlah_bon' => $g->count(), 'tertua' => $g->min('tanggal'), 'umur_hari' => (int) $g->max('umur')];
        $kolom = [['sisa', 'Sisa bon', 'rupiah'], ['jumlah_bon', 'Jumlah bon', 'angka'], ['tertua', 'Bon tertua', 'tanggal'], ['umur_hari', 'Umur (hari)', 'angka']];

        return [
            'ringkasan' => [
                ['label' => 'Total piutang', 'nilai' => (int) $bon->sum('sisa'), 'tipe' => 'rupiah'],
                ['label' => 'Pelanggan', 'nilai' => $bon->unique('pelanggan_id')->count(), 'tipe' => 'angka'],
                ['label' => 'Jumlah bon', 'nilai' => $bon->count(), 'tipe' => 'angka'],
                ...$umur->map(fn ($u) => $u + ['tipe' => 'rupiah']),
            ],
            'grafik' => [['judul' => 'Umur bon', 'jenis' => 'batang', 'tipe' => 'rupiah', 'data' => $umur]],
            'tabel' => [
                new Tabel('pelanggan', 'Per pelanggan', [['pelanggan', 'Pelanggan', 'teks'], ['no_hp', 'No. HP', 'teks'], ...$kolom],
                    $bon->groupBy('pelanggan_id')->map(fn ($g) => ['pelanggan' => $g[0]->pelanggan, 'no_hp' => $g[0]->no_hp] + $isi($g))->sortByDesc('sisa')->values()),
                new Tabel('cabang', 'Per cabang', [['lokasi', 'Cabang', 'teks'], ...$kolom],
                    $bon->groupBy('lokasi_id')->map(fn ($g) => ['lokasi' => $g[0]->lokasi] + $isi($g))->sortByDesc('sisa')->values()),
            ],
            'catatan' => ['Keadaan sekarang. Cabang = tempat bon dibuat.'],
        ];
    }
}
