<?php

namespace App\Services\Laporan;

use App\Support\Jumlah;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Penjualan per produk, sudah dikurangi retur, urut omzet terbesar (satuan dasar tiap produk berbeda, jadi bukan urut jumlah). */
class ProdukTerjualService
{
    /** @return Collection<int, array{produk_id: int, nama: string, kategori_id: int, kategori: string, satuan_dasar: ?string, jumlah: string, penjualan: int, retur: int, omzet: int}> */
    public function hitung(CarbonInterface $dari, CarbonInterface $sebelum, ?int $lokasi = null, ?int $kategori = null): Collection
    {
        $jual = OmzetService::penjualan($dari, $sebelum, $lokasi)->join('transaksi_baris AS b', 'b.transaksi_id', '=', 't.id')
            ->groupBy('b.produk_id')->selectRaw('b.produk_id, SUM(b.jumlah_dasar) AS jumlah, SUM(b.subtotal) AS nilai')->get()->keyBy('produk_id');
        $retur = OmzetService::retur($dari, $sebelum, $lokasi)->join('retur_baris AS rb', 'rb.retur_id', '=', 'r.id')->join('transaksi_baris AS b', 'b.id', '=', 'rb.transaksi_baris_id')
            ->groupBy('b.produk_id')->selectRaw('b.produk_id, SUM(rb.jumlah_dasar) AS jumlah, SUM(rb.nilai) AS nilai')->get()->keyBy('produk_id');

        return DB::table('produk AS p')->join('kategori AS k', 'k.id', '=', 'p.kategori_id')
            ->leftJoin('satuan_produk AS s', fn ($j) => $j->on('s.produk_id', '=', 'p.id')->where('s.adalah_dasar', true))
            ->whereIn('p.id', $jual->keys()->merge($retur->keys())->unique())->when($kategori, fn ($q) => $q->where('p.kategori_id', $kategori))
            ->get(['p.id', 'p.nama', 'p.kategori_id', 'k.nama AS kategori', 's.nama AS satuan'])
            ->map(fn ($p) => [
                'produk_id' => $p->id, 'nama' => $p->nama, 'kategori_id' => $p->kategori_id, 'kategori' => $p->kategori, 'satuan_dasar' => $p->satuan,
                'jumlah' => Jumlah::kurang($jual[$p->id]->jumlah ?? '0', $retur[$p->id]->jumlah ?? '0'),
                'penjualan' => (int) ($jual[$p->id]->nilai ?? 0), 'retur' => (int) ($retur[$p->id]->nilai ?? 0),
                'omzet' => (int) ($jual[$p->id]->nilai ?? 0) - (int) ($retur[$p->id]->nilai ?? 0),
            ])->sortBy([['omzet', 'desc'], ['nama', 'asc']])->values();
    }
}
