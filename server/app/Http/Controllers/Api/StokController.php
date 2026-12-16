<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BatchStok;
use Illuminate\Http\Request;

class StokController extends Controller
{
    /**
     * Stok per batch. Semua peran boleh melihat stok semua lokasi (prd.md §7.10e "cek stok
     * di lokasi ini dan semua lokasi lain"); mengubah stok tetap hanya di lokasi sendiri.
     */
    public function index(Request $request)
    {
        $v = $request->validate([
            'produk_id' => 'nullable|integer|exists:produk,id',
            'lokasi_id' => 'nullable|integer|exists:lokasi,id',
        ]);
        $q = BatchStok::with(['produk.satuanDasar', 'lokasi'])->where('jumlah', '>', 0)->orderBy('lokasi_id')->orderBy('ed_kunci');
        if (isset($v['produk_id'])) {
            $q->where('produk_id', $v['produk_id']);
        }
        if (isset($v['lokasi_id'])) {
            $q->where('lokasi_id', $v['lokasi_id']);
        }

        return ['data' => $q->limit(1000)->get()->map(fn (BatchStok $b) => [
            'id' => $b->id,
            'produk' => ['id' => $b->produk_id, 'nama' => $b->produk->nama, 'satuan_dasar' => $b->produk->satuanDasar?->nama],
            'lokasi' => ['id' => $b->lokasi_id, 'kode' => $b->lokasi->kode, 'nama' => $b->lokasi->nama],
            'tgl_kedaluwarsa' => $b->tgl_kedaluwarsa?->toDateString(),
            'kondisi' => $b->kondisi,
            'jumlah' => $b->jumlah,
        ])];
    }
}
