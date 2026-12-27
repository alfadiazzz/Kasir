<?php

use App\Http\Controllers\Toko\KeranjangController;
use App\Http\Controllers\Toko\PesananController;
use App\Http\Controllers\Toko\StafController;
use App\Http\Controllers\Toko\TokoController;
use Illuminate\Support\Facades\Route;

// Toko Online (docs/rencana/toko-online.md). Aplikasi Kasir, Gudang, dan Manajemen memakai routes/api.php.
Route::get('/', [TokoController::class, 'beranda'])->name('toko');
Route::get('produk', [TokoController::class, 'daftar'])->name('toko.daftar');
Route::get('produk/{produk}/{nama?}', [TokoController::class, 'detail'])->whereNumber('produk')->name('toko.detail');
Route::get('bantuan', [TokoController::class, 'bantuan'])->name('bantuan');

Route::get('keranjang', [KeranjangController::class, 'lihat'])->name('keranjang');
Route::post('keranjang', [KeranjangController::class, 'atur'])->name('keranjang.atur');

Route::get('checkout', [PesananController::class, 'checkout'])->name('checkout');
Route::post('checkout', [PesananController::class, 'simpan'])->middleware('throttle:10,1')->name('checkout.simpan');
Route::view('lacak', 'toko.cari-pesanan')->name('lacak');
Route::post('lacak', [PesananController::class, 'cari'])->middleware('throttle:10,1')->name('lacak.cari');
Route::prefix('pesanan/{token}')->name('pesanan.')->group(function () {
    Route::get('/', [PesananController::class, 'lacak'])->name('lacak');
    Route::get('bayar', [PesananController::class, 'bayar'])->name('bayar');
    Route::get('bukti', [PesananController::class, 'bukti'])->name('bukti');
    Route::post('bukti', [PesananController::class, 'kirimBukti'])->middleware('throttle:10,1')->name('bukti.kirim');
    Route::post('lagi', [PesananController::class, 'pesanLagi'])->name('lagi');
});

Route::prefix('staf')->name('staf.')->group(function () {
    Route::get('masuk', [StafController::class, 'formMasuk'])->name('masuk');
    Route::post('daftarkan', [StafController::class, 'daftarkan'])->middleware('throttle:10,1')->name('daftarkan');
    Route::post('masuk', [StafController::class, 'masuk'])->middleware('throttle:30,1')->name('pin');
    Route::middleware('staf-online')->group(function () {
        Route::get('/', [StafController::class, 'daftar'])->name('pesanan');
        Route::post('keluar', [StafController::class, 'keluar'])->name('keluar');
        Route::get('barang', [StafController::class, 'barang'])->name('barang');
        Route::post('barang/{produk}', [StafController::class, 'ubahBarang'])->name('barang.ubah');
        Route::get('pesanan/{pesanan}', [StafController::class, 'lihat'])->whereNumber('pesanan')->name('lihat');
        Route::get('pesanan/{pesanan}/bukti', [StafController::class, 'bukti'])->whereNumber('pesanan')->name('bukti');
        Route::post('pesanan/{pesanan}/{aksi}', [StafController::class, 'ubah'])->whereNumber('pesanan')
            ->whereIn('aksi', ['terima', 'tolak', 'kirim', 'selesai', 'batalkan'])->name('ubah');
    });
});
