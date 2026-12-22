<?php

namespace App\Services\Laporan;

use App\Models\OpnameHitungan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Selisih opname yang sudah disetujui. Owner: harga modal; Admin: eceran pusat (K-503). Harga = saat disetujui. */
class LaporanOpname
{
    public function buat(Saringan $f): array
    {
        $harga = $f->lihatModal ? 'b.harga_modal' : 'b.harga_eceran';
        $rinci = DB::table('opname_hitungan AS h')->join('opname_baris AS b', 'b.id', '=', 'h.opname_baris_id')->join('opname AS o', 'o.id', '=', 'b.opname_id')
            ->join('produk AS p', 'p.id', '=', 'b.produk_id')->join('lokasi AS l', 'l.id', '=', 'o.lokasi_id')
            ->leftJoin('satuan_produk AS d', fn ($j) => $j->on('d.produk_id', '=', 'p.id')->where('d.adalah_dasar', true))
            ->where('o.status', 'selesai')->where('o.selesai_pada', '>=', $f->dari)->where('o.selesai_pada', '<', $f->sebelum)->where('h.selisih', '!=', 0)
            ->when($f->lokasi, fn ($q) => $q->where('o.lokasi_id', $f->lokasi))->when($f->kategori, fn ($q) => $q->where('p.kategori_id', $f->kategori))
            ->selectRaw("h.id, b.id AS baris, o.nomor, o.selesai_pada, l.nama AS lokasi, p.nama, d.nama AS satuan, h.tgl_kedaluwarsa, h.kondisi, h.sistem, h.fisik, h.selisih, h.alasan, h.catatan, ROUND(h.selisih * $harga) AS nilai");
        // Kurang/lebih dihitung bersih per barang per sesi: tertukar tanggal dan pindah ke stok rusak saling meniadakan.
        $barang = DB::query()->fromSub($rinci, 'r')->groupBy('baris', 'lokasi')->groupByRaw("DATE_FORMAT(selesai_pada, '%Y-%m')")
            ->selectRaw("baris, lokasi, DATE_FORMAT(selesai_pada, '%Y-%m') AS bulan, SUM(nilai) AS nilai, SUM(nilai IS NULL) AS tanpa_harga")->get();
        $jumlahkan = fn ($b) => ['kurang' => (int) $b->where('nilai', '<', 0)->sum('nilai'), 'lebih' => (int) $b->where('nilai', '>', 0)->sum('nilai')];
        $total = $jumlahkan($barang);
        $bulanan = $barang->groupBy(fn ($b) => "$b->bulan|$b->lokasi")->map(fn ($b) => ['bulan' => $b[0]->bulan, 'lokasi' => $b[0]->lokasi, 'barang' => $b->count()] + $jumlahkan($b) + ['nilai' => (int) $b->sum('nilai')])
            ->sortBy([['bulan', 'desc'], ['nilai', 'asc']])->values()
            ->map(fn ($b) => ['bulan' => Carbon::parse("{$b['bulan']}-01")->locale('id')->translatedFormat('F Y')] + $b);
        $alasan = DB::query()->fromSub($rinci, 'r')->groupBy('alasan')->selectRaw('alasan, COUNT(*) AS n, SUM(nilai) AS nilai')->orderBy('nilai')->get()
            ->map(fn ($a) => ['alasan' => OpnameHitungan::ALASAN[$a->alasan], 'catatan' => (int) $a->n, 'nilai' => (int) $a->nilai]);
        $tanpaHarga = $barang->where('tanpa_harga', '>', 0)->count();

        return [
            'ringkasan' => [
                ['label' => 'Barang berselisih', 'nilai' => $barang->count(), 'tipe' => 'angka'],
                ['label' => 'Nilai kurang', 'nilai' => $total['kurang'], 'tipe' => 'rupiah'],
                ['label' => 'Nilai lebih', 'nilai' => $total['lebih'], 'tipe' => 'rupiah'],
            ],
            'grafik' => [['judul' => 'Nilai kurang per lokasi', 'jenis' => 'batang', 'tipe' => 'rupiah',
                'data' => $barang->groupBy('lokasi')->map(fn ($b, $l) => ['label' => $l, 'nilai' => -$jumlahkan($b)['kurang']])->sortByDesc('nilai')->values()]],
            'tabel' => [
                new Tabel('bulanan', 'Per bulan dan lokasi', [['bulan', 'Bulan', 'teks'], ['lokasi', 'Lokasi', 'teks'], ['barang', 'Barang berselisih', 'angka'], ['kurang', 'Nilai kurang', 'rupiah'], ['lebih', 'Nilai lebih', 'rupiah'], ['nilai', 'Selisih bersih', 'rupiah']], $bulanan),
                new Tabel('alasan', 'Per alasan', [['alasan', 'Alasan', 'teks'], ['catatan', 'Jumlah catatan', 'angka'], ['nilai', 'Nilai', 'rupiah']], $alasan),
                new Tabel('barang', 'Per barang', [
                    ['waktu', 'Disetujui', 'waktu'], ['nama', 'Barang', 'teks'], ['lokasi', 'Lokasi', 'teks'], ['kedaluwarsa', 'Kedaluwarsa', 'tanggal'], ['kondisi', 'Kondisi', 'teks'], ['sistem', 'Tercatat', 'jumlah'], ['fisik', 'Fisik', 'jumlah'],
                    ['selisih', 'Selisih', 'jumlah'], ['satuan_dasar', 'Satuan', 'teks'], ['nilai', 'Nilai', 'rupiah'], ['alasan', 'Alasan', 'teks'], ['catatan', 'Keterangan', 'teks'], ['dokumen', 'Dokumen', 'teks'],
                ], $rinci->orderByDesc('o.selesai_pada')->orderBy('p.nama')->orderBy('h.id'), fn ($r) => [
                    'waktu' => $r->selesai_pada, 'nama' => $r->nama, 'lokasi' => $r->lokasi, 'kedaluwarsa' => $r->tgl_kedaluwarsa, 'kondisi' => $r->kondisi === 'baik' ? 'Baik' : 'Rusak', 'sistem' => $r->sistem, 'fisik' => $r->fisik,
                    'selisih' => $r->selisih, 'satuan_dasar' => $r->satuan, 'nilai' => $r->nilai === null ? null : (int) $r->nilai, 'alasan' => OpnameHitungan::ALASAN[$r->alasan], 'catatan' => $r->catatan, 'dokumen' => $r->nomor,
                ]),
            ],
            'catatan' => array_merge(
                $tanpaHarga ? ["$tanpaHarga barang belum ada ".($f->lihatModal ? 'harga modalnya' : 'harga ecerannya').', jadi nilainya belum ikut dihitung.'] : [],
                ['Hanya opname yang sudah disetujui. Nilai menurut '.($f->lihatModal ? 'harga modal rata-rata' : 'harga eceran pusat').' saat disetujui.',
                    'Kurang dan lebih dihitung bersih per barang, jadi barang yang tertukar tanggal atau pindah ke stok rusak tidak ikut menambah keduanya.'],
            ),
        ];
    }
}
