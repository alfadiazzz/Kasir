<?php

namespace App\Services\Laporan;

use App\Models\Lokasi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Keadaan sekarang. Owner: menurut harga modal; Admin: menurut harga eceran pusat, harga modal tidak dikirim (B4). */
class LaporanNilaiStok
{
    public function buat(Saringan $f): array
    {
        $dasar = $f->lihatModal ? 'harga modal' : 'harga eceran';
        $stok = $this->bernilai(DB::table('batch_stok AS b')->where('b.jumlah', '>', 0), 'b.lokasi_id', "SUM(IF(b.kondisi = 'baik', b.jumlah, 0))", "SUM(IF(b.kondisi = 'rusak', b.jumlah, 0))", $f);
        $jalan = $this->bernilai(DB::table('surat_jalan_batch AS sb')->join('surat_jalan_baris AS b', 'b.id', '=', 'sb.surat_jalan_baris_id')
            ->join('surat_jalan AS sj', 'sj.id', '=', 'b.surat_jalan_id')->where('sj.status', 'dikirim'), 'sj.tujuan_lokasi_id', 'SUM(sb.jumlah_dasar)', '0', $f);
        $per = DB::query()->fromSub($stok, 's')->groupBy('lokasi_id')->selectRaw('lokasi_id, SUM(jumlah > 0) AS barang, SUM(nilai) AS nilai, SUM(nilai_rusak) AS rusak')->get()->keyBy('lokasi_id');
        $perjalanan = DB::query()->fromSub($jalan, 's')->groupBy('lokasi_id')->selectRaw('lokasi_id, SUM(nilai) AS nilai')->pluck('nilai', 'lokasi_id');
        $tanpaHarga = DB::query()->fromSub($stok, 's')->whereNull('harga')->distinct()->count('produk_id');
        $lokasi = Lokasi::when($f->lokasi, fn ($q) => $q->whereKey($f->lokasi))->orderBy('nama')->get()->filter(fn ($l) => $l->aktif || isset($per[$l->id]))->map(fn ($l) => [
            'lokasi' => $l->nama, 'barang' => (int) ($per[$l->id]->barang ?? 0), 'nilai' => (int) ($per[$l->id]->nilai ?? 0),
            'rusak' => (int) ($per[$l->id]->rusak ?? 0), 'perjalanan' => (int) ($perjalanan[$l->id] ?? 0),
        ])->sortByDesc('nilai')->values();

        return [
            'ringkasan' => [
                ['label' => "Nilai stok ($dasar)", 'nilai' => $lokasi->sum('nilai'), 'tipe' => 'rupiah'],
                ['label' => 'Barang rusak', 'nilai' => $lokasi->sum('rusak'), 'tipe' => 'rupiah'],
                ['label' => 'Dalam perjalanan', 'nilai' => $lokasi->sum('perjalanan'), 'tipe' => 'rupiah'],
            ],
            'grafik' => [['judul' => 'Nilai stok per lokasi', 'jenis' => 'batang', 'tipe' => 'rupiah', 'data' => $lokasi->map(fn ($l) => ['label' => $l['lokasi'], 'nilai' => $l['nilai']])]],
            'tabel' => [
                new Tabel('lokasi', 'Per lokasi', [['lokasi', 'Lokasi', 'teks'], ['nilai', 'Nilai stok', 'rupiah'], ['barang', 'Jenis barang', 'angka'], ['rusak', 'Barang rusak', 'rupiah'], ['perjalanan', 'Dalam perjalanan ke sini', 'rupiah']], $lokasi),
                new Tabel('produk', 'Per barang', [
                    ['nama', 'Barang', 'teks'], ['lokasi', 'Lokasi', 'teks'], ['jumlah', 'Jumlah', 'jumlah'], ['satuan_dasar', 'Satuan', 'teks'], ['nilai', 'Nilai stok', 'rupiah'], ['jumlah_rusak', 'Jumlah rusak', 'jumlah'], ['nilai_rusak', 'Nilai rusak', 'rupiah'],
                ], DB::query()->fromSub($stok, 's')->join('lokasi AS l', 'l.id', '=', 's.lokasi_id')->orderByDesc('s.nilai')->orderBy('s.nama')->orderBy('s.lokasi_id')->select('s.*', 'l.nama AS lokasi'), fn ($s) => [
                    'nama' => $s->nama, 'lokasi' => $s->lokasi, 'jumlah' => $s->jumlah, 'satuan_dasar' => $s->satuan, 'nilai' => $s->nilai === null ? null : (int) $s->nilai,
                    'jumlah_rusak' => $s->jumlah_rusak, 'nilai_rusak' => $s->nilai_rusak === null ? null : (int) $s->nilai_rusak,
                ]),
            ],
            'catatan' => array_merge(
                $tanpaHarga ? ["$tanpaHarga barang belum ada ".($f->lihatModal ? 'harga modalnya' : 'harga ecerannya').', jadi nilainya belum ikut dihitung.'] : [],
                [$f->lihatModal ? 'Keadaan sekarang, menurut harga modal rata-rata saat ini.' : 'Keadaan sekarang, menurut harga eceran pusat satuan dasar.'],
            ),
        ];
    }

    /**
     * Jumlah dan nilai (rupiah bulat) per produk per lokasi. `b` harus punya produk_id. Dikelompokkan dulu, baru digabung
     * dengan produk, supaya 10.000 produk × 20 lokasi tidak ikut terurut dengan nama dan harganya.
     */
    private function bernilai(Builder $q, string $lokasi, string $jumlah, string $rusak, Saringan $f): Builder
    {
        $harga = $f->lihatModal ? 'p.hpp_rata' : 'd.harga_eceran';
        $q->when($f->lokasi, fn ($q) => $q->where($lokasi, $f->lokasi))->groupByRaw("$lokasi, b.produk_id")
            ->selectRaw("$lokasi AS lokasi_id, b.produk_id, $jumlah AS jumlah, $rusak AS jumlah_rusak");

        return DB::query()->fromSub($q, 'g')->join('produk AS p', 'p.id', '=', 'g.produk_id')
            ->leftJoin('satuan_produk AS d', fn ($j) => $j->on('d.produk_id', '=', 'p.id')->where('d.adalah_dasar', true))
            ->when($f->kategori, fn ($q) => $q->where('p.kategori_id', $f->kategori))
            ->selectRaw("g.*, p.nama, d.nama AS satuan, $harga AS harga, ROUND(g.jumlah * $harga) AS nilai, ROUND(g.jumlah_rusak * $harga) AS nilai_rusak");
    }
}
