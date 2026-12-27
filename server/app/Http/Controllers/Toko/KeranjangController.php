<?php

namespace App\Http\Controllers\Toko;

use App\Http\Controllers\Controller;
use App\Services\Online\KatalogOnlineService;
use App\Services\Online\Keranjang;
use Illuminate\Http\Request;

class KeranjangController extends Controller
{
    public function lihat(Keranjang $keranjang, KatalogOnlineService $katalog)
    {
        $baris = $keranjang->baris();
        $ada = $baris->pluck('barang.id');

        return view('toko.keranjang', ['baris' => $baris, 'lain' => $katalog->daftar()->whereNotIn('id', $ada)->where('habis', false)->take(5)]);
    }

    /** `jumlah` menggantikan isi keranjang; dengan `tambah`, ditambahkan ke yang sudah ada (boleh minus). */
    public function atur(Request $request, Keranjang $keranjang)
    {
        $v = $request->validate(['satuan_id' => 'required|integer', 'jumlah' => 'required|integer|min:-9999|max:9999', 'tambah' => 'nullable|boolean']);
        $jumlah = (int) $v['jumlah'] + (empty($v['tambah']) ? 0 : $keranjang->jumlah((int) $v['satuan_id']));
        $cukup = $keranjang->atur((int) $v['satuan_id'], $jumlah);

        return $cukup ? back() : back()->withErrors(['umum' => 'Stoknya tidak cukup. Jumlah di keranjang disesuaikan dengan stok yang ada.']);
    }
}
