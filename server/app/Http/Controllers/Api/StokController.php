<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BatchStok;
use App\Models\Lokasi;
use App\Models\Opname;
use App\Models\SuratJalanBaris;
use Illuminate\Http\Request;

class StokController extends Controller
{
    /**
     * Stok per batch. Semua peran boleh melihat stok semua lokasi (prd.md §7.10e "cek stok
     * di lokasi ini dan semua lokasi lain"); mengubah stok tetap hanya di lokasi sendiri.
     * Untuk PDA, lokasi yang sedang diopname disebut di `disembunyikan` tanpa batch-nya (K-613).
     */
    public function index(Request $request)
    {
        $v = $request->validate([
            'produk_id' => 'nullable|integer|exists:produk,id',
            'lokasi_id' => 'nullable|integer|exists:lokasi,id',
        ]);
        $sembunyi = Opname::lokasiTersembunyi();
        $q = BatchStok::with(['produk.satuanDasar', 'lokasi'])->where('jumlah', '>', 0)->whereNotIn('lokasi_id', $sembunyi)->orderBy('lokasi_id')->orderBy('ed_kunci');
        if (isset($v['produk_id'])) {
            $q->where('produk_id', $v['produk_id']);
        }
        if (isset($v['lokasi_id'])) {
            $q->where('lokasi_id', $v['lokasi_id']);
        }

        $hasil = ['data' => $q->limit(1000)->get()->map(fn (BatchStok $b) => [
            'id' => $b->id,
            'produk' => ['id' => $b->produk_id, 'nama' => $b->produk->nama, 'satuan_dasar' => $b->produk->satuanDasar?->nama],
            'lokasi' => ['id' => $b->lokasi_id, 'kode' => $b->lokasi->kode, 'nama' => $b->lokasi->nama],
            'tgl_kedaluwarsa' => $b->tgl_kedaluwarsa?->toDateString(),
            'kondisi' => $b->kondisi,
            'jumlah' => $b->jumlah,
        ]), 'disembunyikan' => Lokasi::whereIn('id', $sembunyi)->when($v['lokasi_id'] ?? null, fn ($w, $id) => $w->whereKey($id))->get(['id', 'nama'])];
        if (isset($v['produk_id'])) {
            // Barang yang sudah dikirim tapi belum diterima (surat jalan berstatus dikirim).
            $hasil['dalam_perjalanan'] = SuratJalanBaris::with('suratJalan.tujuan')->where('produk_id', $v['produk_id'])
                ->whereHas('suratJalan', fn ($w) => $w->where('status', 'dikirim'))->get()
                ->map(fn ($b) => [
                    'nomor' => $b->suratJalan->nomor, 'tujuan' => ['id' => $b->suratJalan->tujuan_lokasi_id, 'nama' => $b->suratJalan->tujuan->nama],
                    'jumlah' => (string) $b->jumlah_dikirim_dasar,
                ])->values();
        }

        return $hasil;
    }
}
