<?php

namespace App\Services\Gudang;

use App\Models\Lokasi;
use App\Support\Jumlah;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Jatah cabang: barang di gudang pusat yang sudah disetujui untuk cabang tetapi belum dikirim, jadi tidak boleh dijual
 * di Toko Pusat. Dihitung dari dokumennya (permintaan `disetujui` + draf surat jalan dari pusat), bukan disimpan sebagai
 * stok. Permintaan yang diproses berpindah ke draf surat jalannya, sehingga tidak pernah terhitung dua kali.
 */
class JatahCabangService
{
    /**
     * Wajib menjadi perintah pertama di DB::transaction yang menjual dari pusat atau menambah jatah. Karena diambil
     * sebelum pembacaan apa pun, jatah dan stok yang dibaca sesudahnya pasti yang terbaru.
     */
    public function kunci(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Kunci jatah cabang wajib di dalam DB::transaction.');
        }
        DB::table('kunci_proses')->where('nama', 'jatah_cabang')->lockForUpdate()->first();
    }

    /** @return array<int, string> produk_id → jumlah dalam satuan dasar, hanya yang lebih dari 0 */
    public function perProduk(): array
    {
        $hasil = [];
        foreach ($this->rincian() as $r) {
            $hasil[$r['produk_id']] = Jumlah::tambah($hasil[$r['produk_id']] ?? '0', $r['jumlah']);
        }

        return $hasil;
    }

    /** @return list<array{produk_id: int, lokasi: string, jumlah: string}> per dokumen, untuk menjelaskan jatah itu milik siapa */
    public function rincian(?int $produkId = null): array
    {
        $pusat = Lokasi::pusat();
        if (! $pusat) {
            return [];
        }
        $permintaan = DB::table('permintaan_barang_baris AS b')->join('permintaan_barang AS d', 'd.id', '=', 'b.permintaan_barang_id')
            ->join('lokasi AS l', 'l.id', '=', 'd.lokasi_id')->where('d.status', 'disetujui')->where('b.jumlah_disetujui', '>', 0)
            ->select('b.produk_id', 'b.satuan_produk_id', 'l.nama AS lokasi', 'b.jumlah_disetujui AS jumlah');
        $draf = DB::table('surat_jalan_baris AS b')->join('surat_jalan AS d', 'd.id', '=', 'b.surat_jalan_id')
            ->join('lokasi AS l', 'l.id', '=', 'd.tujuan_lokasi_id')->where('d.status', 'draf')->where('d.asal_lokasi_id', $pusat->id)->where('b.jumlah_rencana', '>', 0)
            ->select('b.produk_id', 'b.satuan_produk_id', 'l.nama AS lokasi', 'b.jumlah_rencana AS jumlah');

        return DB::query()->fromSub($permintaan->unionAll($draf), 'j')->join('satuan_produk AS s', 's.id', '=', 'j.satuan_produk_id')
            ->when($produkId, fn ($q) => $q->where('j.produk_id', $produkId))->get(['j.produk_id', 'j.lokasi', 'j.jumlah', 's.faktor'])
            ->map(fn ($x) => ['produk_id' => (int) $x->produk_id, 'lokasi' => $x->lokasi, 'jumlah' => Jumlah::keDasar((string) $x->jumlah, (string) $x->faktor)])->all();
    }
}
