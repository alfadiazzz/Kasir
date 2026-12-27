<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BerandaController;
use App\Http\Controllers\Api\BonController;
use App\Http\Controllers\Api\GudangController;
use App\Http\Controllers\Api\ImporController;
use App\Http\Controllers\Api\KasController;
use App\Http\Controllers\Api\KatalogSinkronController;
use App\Http\Controllers\Api\KategoriController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\LogAktivitasController;
use App\Http\Controllers\Api\LokasiController;
use App\Http\Controllers\Api\OpnameController;
use App\Http\Controllers\Api\OtorisasiController;
use App\Http\Controllers\Api\PelangganController;
use App\Http\Controllers\Api\PelunasanController;
use App\Http\Controllers\Api\PengajuanHargaController;
use App\Http\Controllers\Api\PengaturanController;
use App\Http\Controllers\Api\PenggunaController;
use App\Http\Controllers\Api\PerangkatController;
use App\Http\Controllers\Api\PersetujuanController;
use App\Http\Controllers\Api\ProdukController;
use App\Http\Controllers\Api\RekeningController;
use App\Http\Controllers\Api\ReturController;
use App\Http\Controllers\Api\StokController;
use App\Http\Controllers\Api\SuratJalanController;
use App\Http\Controllers\Api\TransaksiController;
use App\Http\Controllers\Api\VersiController;
use Illuminate\Support\Facades\Route;

/*
| API Tani 99 — prefiks /api/v1. Hak akses dicek di sini (can:<hak>, lihat App\Support\Hak)
| dan pembatasan lokasi di controller/layanan.
*/

// Tanpa login
Route::get('versi/{aplikasi}', [VersiController::class, 'show']);
Route::post('perangkat/daftar', [PerangkatController::class, 'daftar'])->middleware('throttle:10,1');

// Dengan token perangkat (sebelum login PIN)
Route::middleware(['auth:sanctum', 'perangkat'])->group(function () {
    Route::get('auth/perangkat', [AuthController::class, 'perangkat']);
    Route::post('auth/pin', [AuthController::class, 'pin'])->middleware('throttle:30,1');
});

// Dengan token pengguna (sesudah login PIN)
Route::middleware(['auth:sanctum', 'pengguna', 'idempotensi'])->group(function () {
    Route::get('auth/saya', [AuthController::class, 'saya']);
    Route::post('auth/keluar', [AuthController::class, 'keluar']);

    // Lokasi
    Route::get('lokasi', [LokasiController::class, 'index']);
    Route::post('lokasi', [LokasiController::class, 'store'])->can('lokasi.kelola');
    Route::patch('lokasi/{lokasi}', [LokasiController::class, 'update'])->can('lokasi.kelola');

    // Akun
    Route::middleware('can:pengguna.kelola')->group(function () {
        Route::get('pengguna', [PenggunaController::class, 'index']);
        Route::post('pengguna', [PenggunaController::class, 'store']);
        Route::patch('pengguna/{pengguna}', [PenggunaController::class, 'update']);
        Route::post('pengguna/{pengguna}/reset-pin', [PenggunaController::class, 'resetPin']);
        Route::post('pengguna/{pengguna}/nonaktifkan', [PenggunaController::class, 'nonaktifkan']);
        Route::post('pengguna/{pengguna}/aktifkan', [PenggunaController::class, 'aktifkan']);
    });

    // Perangkat
    Route::put('perangkat/token-push', [PerangkatController::class, 'tokenPush'])->can('persetujuan.lihat');
    Route::middleware('can:perangkat.kelola')->group(function () {
        Route::get('perangkat', [PerangkatController::class, 'index']);
        Route::post('perangkat', [PerangkatController::class, 'store']);
        Route::patch('perangkat/{perangkat}', [PerangkatController::class, 'update']);
        Route::post('perangkat/{perangkat}/kode-baru', [PerangkatController::class, 'kodeBaru']);
        Route::post('perangkat/{perangkat}/cabut', [PerangkatController::class, 'cabut']);
    });

    // Katalog
    Route::get('kategori', [KategoriController::class, 'index']);
    Route::get('produk', [ProdukController::class, 'index']);
    Route::get('produk/{produk}', [ProdukController::class, 'show']);
    Route::get('barcode/{kode}', [ProdukController::class, 'barcode']);
    Route::get('harga/efektif', [ProdukController::class, 'hargaEfektif']);
    Route::middleware('can:katalog.kelola')->group(function () {
        Route::post('kategori', [KategoriController::class, 'store']);
        Route::patch('kategori/{kategori}', [KategoriController::class, 'update']);
        Route::post('produk', [ProdukController::class, 'store']);
        Route::patch('produk/{produk}', [ProdukController::class, 'update']);
        Route::post('produk/{produk}/nonaktifkan', [ProdukController::class, 'nonaktifkan']);
        Route::delete('produk/{produk}', [ProdukController::class, 'destroy']);
        Route::post('produk/{produk}/satuan', [ProdukController::class, 'tambahSatuan']);
        Route::patch('satuan/{satuan}', [ProdukController::class, 'ubahSatuan']);
        Route::delete('satuan/{satuan}', [ProdukController::class, 'hapusSatuan']);
    });
    Route::put('satuan/{satuan}/harga', [ProdukController::class, 'aturHarga'])->can('harga.kelola');

    // Harga cabang
    Route::get('pengajuan-harga', [PengajuanHargaController::class, 'index']);
    Route::post('pengajuan-harga', [PengajuanHargaController::class, 'store'])->can('harga.ajukan')->middleware('idempotensi:wajib');
    Route::post('pengajuan-harga/{persetujuan}/batalkan', [PengajuanHargaController::class, 'batalkan'])->can('harga.ajukan');
    Route::get('persetujuan', [PersetujuanController::class, 'index'])->can('persetujuan.lihat');
    // Putusan per jenis dicek di PersetujuanService (harga & bon = Owner, retur & opname = Owner/Admin).
    Route::post('persetujuan/{persetujuan}/setujui', [PersetujuanController::class, 'setujui'])->can('persetujuan.lihat')->whereNumber('persetujuan');
    Route::post('persetujuan/{persetujuan}/tolak', [PersetujuanController::class, 'tolak'])->can('persetujuan.lihat')->whereNumber('persetujuan');
    Route::get('persetujuan/{persetujuan}', [PersetujuanController::class, 'show'])->whereNumber('persetujuan');
    Route::post('persetujuan/bon', [PersetujuanController::class, 'mintaBon'])->can('persetujuan.minta');
    Route::post('persetujuan/{persetujuan}/batalkan', [PersetujuanController::class, 'batalkan'])->can('persetujuan.minta')->whereNumber('persetujuan');

    // Katalog untuk cache lokal komputer kasir
    Route::get('katalog/sinkron', [KatalogSinkronController::class, 'index'])->can('katalog.sinkron');

    // Pelanggan (berlaku di semua cabang)
    Route::get('pelanggan', [PelangganController::class, 'index'])->can('pelanggan.lihat');
    Route::get('pelanggan/{pelanggan}', [PelangganController::class, 'show'])->can('pelanggan.lihat');
    Route::post('pelanggan', [PelangganController::class, 'store'])->can('pelanggan.tambah');
    Route::patch('pelanggan/{pelanggan}', [PelangganController::class, 'update'])->can('pelanggan.tambah');

    // Kas (satu sesi per komputer per hari)
    Route::get('kas', [KasController::class, 'index'])->can('kas.lihat');
    Route::get('kas/aktif', [KasController::class, 'aktif'])->can('kas.kelola');
    Route::post('kas/buka', [KasController::class, 'buka'])->can('kas.kelola');
    Route::get('kas/{sesi}/ringkasan', [KasController::class, 'ringkasan'])->can('kas.lihat')->whereNumber('sesi');
    Route::post('kas/{sesi}/pengeluaran', [KasController::class, 'pengeluaran'])->can('kas.kelola')->whereNumber('sesi');
    Route::post('kas/{sesi}/tutup', [KasController::class, 'tutup'])->can('kas.kelola')->whereNumber('sesi');

    // Transaksi penjualan
    Route::post('transaksi', [TransaksiController::class, 'store'])->can('transaksi.buat')->middleware('idempotensi:tercatat');
    Route::get('transaksi', [TransaksiController::class, 'index'])->can('transaksi.lihat');
    Route::get('transaksi/{transaksi}', [TransaksiController::class, 'show'])->can('transaksi.lihat')->whereNumber('transaksi');
    Route::post('transaksi/{transaksi}/batalkan', [TransaksiController::class, 'batalkan'])->can('transaksi.batalkan')->whereNumber('transaksi');
    Route::post('otorisasi', [OtorisasiController::class, 'store'])->can('otorisasi.minta');
    Route::post('transaksi/{transaksi}/cetak-ulang', [TransaksiController::class, 'cetakUlang'])->can('transaksi.buat')->whereNumber('transaksi');

    // Tahap 4 · Bon, pelunasan, retur, poin
    Route::get('pelanggan/{pelanggan}/bon', [BonController::class, 'pelanggan'])->can('bon.lihat');
    Route::get('pelanggan/{pelanggan}/poin', [BonController::class, 'poin'])->can('pelanggan.lihat');
    Route::get('bon', [BonController::class, 'index'])->can('bon.laporan');
    Route::get('bon/ringkasan', [BonController::class, 'ringkasan'])->can('bon.laporan');
    Route::post('pelunasan', [PelunasanController::class, 'store'])->can('pelunasan.buat')->middleware('idempotensi:tercatat');
    Route::get('pelunasan', [PelunasanController::class, 'index'])->can('bon.lihat');
    Route::get('pelunasan/{pelunasan}', [PelunasanController::class, 'show'])->can('bon.lihat')->whereNumber('pelunasan');
    Route::post('pelunasan/{pelunasan}/batalkan', [PelunasanController::class, 'batalkan'])->can('pelunasan.batalkan')->whereNumber('pelunasan');
    Route::post('pelunasan/{pelunasan}/cetak-ulang', [PelunasanController::class, 'cetakUlang'])->can('pelunasan.buat')->whereNumber('pelunasan');
    Route::get('retur/cari', [ReturController::class, 'cari'])->can('retur.ajukan');
    Route::post('retur', [ReturController::class, 'store'])->can('retur.ajukan')->middleware('idempotensi:tercatat');
    Route::get('retur', [ReturController::class, 'index'])->can('retur.lihat');
    Route::get('retur/{retur}', [ReturController::class, 'show'])->can('retur.lihat')->whereNumber('retur');
    Route::post('retur/{retur}/proses', [ReturController::class, 'proses'])->can('retur.ajukan')->whereNumber('retur')->middleware('idempotensi:tercatat');
    Route::post('retur/{retur}/batalkan', [ReturController::class, 'batalkan'])->can('retur.batalkan')->whereNumber('retur');
    Route::post('retur/{retur}/cetak-ulang', [ReturController::class, 'cetakUlang'])->can('retur.ajukan')->whereNumber('retur');

    // Rekening transfer
    Route::get('rekening', [RekeningController::class, 'index'])->can('rekening.lihat');
    Route::post('rekening', [RekeningController::class, 'store'])->can('rekening.kelola');
    Route::patch('rekening/{rekening}', [RekeningController::class, 'update'])->can('rekening.kelola');

    // Stok (baca)
    Route::get('stok', [StokController::class, 'index'])->can('stok.lihat');

    // Tahap 3 · Gudang
    Route::get('supplier', [GudangController::class, 'supplier'])->can('supplier.lihat');
    Route::post('supplier', [GudangController::class, 'tambahSupplier'])->can('supplier.lihat');
    Route::patch('supplier/{supplier}', [GudangController::class, 'ubahSupplier'])->can('supplier.kelola');
    Route::post('penerimaan', [GudangController::class, 'simpanPenerimaan'])->can('penerimaan.buat')->middleware('idempotensi:wajib');
    Route::get('penerimaan', [GudangController::class, 'penerimaan'])->can('penerimaan.lihat');
    Route::get('penerimaan/{penerimaan}', [GudangController::class, 'lihatPenerimaan'])->can('penerimaan.lihat')->whereNumber('penerimaan');
    Route::post('penerimaan/{penerimaan}/batalkan', [GudangController::class, 'batalkanPenerimaan'])->can('penerimaan.batalkan')->whereNumber('penerimaan');
    Route::post('produk/draft', [GudangController::class, 'produkDraft'])->can('produk.draft');
    Route::post('produk/{produk}/hubungkan-barcode', [GudangController::class, 'hubungkanBarcode'])->can('produk.draft');
    Route::get('stok/hampir-ed', [GudangController::class, 'hampirEd'])->can('stok.lihat');
    Route::get('stok/menipis', [GudangController::class, 'menipis'])->can('stok.lihat');
    Route::get('stok/ringkasan-gudang', [GudangController::class, 'ringkasan'])->can('stok.lihat');
    Route::get('stok-minimum', [GudangController::class, 'stokMinimum'])->can('stok.lihat');
    Route::put('stok-minimum', [GudangController::class, 'aturStokMinimum'])->can('stok.atur_minimum');

    Route::get('surat-jalan', [SuratJalanController::class, 'index'])->can('suratjalan.lihat');
    Route::post('surat-jalan', [SuratJalanController::class, 'store'])->can('suratjalan.buat');
    Route::get('surat-jalan/{suratJalan}', [SuratJalanController::class, 'show'])->can('suratjalan.lihat')->whereNumber('suratJalan');
    Route::patch('surat-jalan/{suratJalan}', [SuratJalanController::class, 'update'])->can('suratjalan.buat')->whereNumber('suratJalan');
    Route::post('surat-jalan/{suratJalan}/batal', [SuratJalanController::class, 'batal'])->can('suratjalan.buat')->whereNumber('suratJalan');
    Route::post('surat-jalan/{suratJalan}/kirim', [SuratJalanController::class, 'kirim'])->can('suratjalan.kirim')->whereNumber('suratJalan')->middleware('idempotensi:wajib');
    Route::post('surat-jalan/{suratJalan}/terima', [SuratJalanController::class, 'terima'])->can('suratjalan.terima')->whereNumber('suratJalan')->middleware('idempotensi:wajib');
    Route::post('surat-jalan/{suratJalan}/selisih-dicek', [SuratJalanController::class, 'selisihDicek'])->can('suratjalan.cek_selisih')->whereNumber('suratJalan');
    Route::get('permintaan-barang', [SuratJalanController::class, 'permintaan'])->can('permintaan.lihat');
    Route::post('permintaan-barang', [SuratJalanController::class, 'mintaBarang'])->can('permintaan.buat')->middleware('idempotensi:wajib');
    Route::post('permintaan-barang/{permintaan}/proses', [SuratJalanController::class, 'prosesPermintaan'])->can('permintaan.proses')->whereNumber('permintaan');
    Route::post('permintaan-barang/{permintaan}/tolak', [SuratJalanController::class, 'tolakPermintaan'])->can('permintaan.putuskan')->whereNumber('permintaan');
    Route::get('permintaan-barang/menunggu', [SuratJalanController::class, 'permintaanMenunggu'])->can('permintaan.putuskan');
    Route::get('permintaan-barang/{permintaan}', [SuratJalanController::class, 'lihatPermintaan'])->can('permintaan.putuskan')->whereNumber('permintaan');
    Route::post('permintaan-barang/{permintaan}/setujui', [SuratJalanController::class, 'setujuiPermintaan'])->can('permintaan.putuskan')->whereNumber('permintaan');
    Route::post('permintaan-barang/{permintaan}/kembalikan', [SuratJalanController::class, 'kembalikanPermintaan'])->can('permintaan.proses')->whereNumber('permintaan');

    // Tahap 6 · Stok opname
    Route::middleware('can:opname.kelola')->whereNumber(['opname', 'produk'])->group(function () {
        Route::get('opname/aktif', [OpnameController::class, 'aktif']);
        Route::get('opname/{opname}', [OpnameController::class, 'show']);
        Route::get('opname/{opname}/belum', [OpnameController::class, 'belum']);
        Route::get('opname/{opname}/barang/{produk}', [OpnameController::class, 'barang']);
        Route::middleware('idempotensi:wajib')->group(function () {
            Route::post('opname', [OpnameController::class, 'store']);
            Route::post('opname/{opname}/hitung', [OpnameController::class, 'hitung']);
            Route::post('opname/{opname}/tidak-ada', [OpnameController::class, 'tidakAda']);
            Route::post('opname/{opname}/tutup', [OpnameController::class, 'tutup']);
            Route::post('opname/{opname}/alasan', [OpnameController::class, 'alasan']);
            Route::post('opname/{opname}/kirim', [OpnameController::class, 'kirim']);
            Route::post('opname/{opname}/batalkan', [OpnameController::class, 'batalkan']);
        });
    });
    Route::get('opname/{opname}/selisih', [OpnameController::class, 'selisih'])->can('opname.lihat')->whereNumber('opname');

    // Tahap 5 · Beranda & laporan
    Route::middleware('can:beranda.lihat')->group(function () {
        Route::get('beranda', [BerandaController::class, 'index']);
        Route::get('beranda/cabang/{lokasi}', [BerandaController::class, 'cabang'])->whereNumber('lokasi');
    });

    Route::middleware('can:laporan.lihat')->group(function () {
        Route::get('laporan', [LaporanController::class, 'daftar']);
        Route::get('laporan/{jenis}', [LaporanController::class, 'show']);
        Route::get('laporan/{jenis}/ekspor', [LaporanController::class, 'ekspor']);
    });

    // Impor
    Route::middleware('can:impor.kelola')->group(function () {
        Route::get('impor/templat/{jenis}', [ImporController::class, 'templat']);
        Route::post('impor/{jenis}', [ImporController::class, 'unggah'])->whereIn('jenis', ['katalog', 'stok_awal', 'pelanggan']);
        Route::get('impor/{impor}', [ImporController::class, 'show'])->whereNumber('impor');
        Route::post('impor/{impor}/terapkan', [ImporController::class, 'terapkan'])->whereNumber('impor')->middleware('idempotensi:wajib');
        Route::post('impor/{impor}/batalkan', [ImporController::class, 'batalkan'])->whereNumber('impor');
    });

    // Pengaturan & log
    Route::get('pengaturan', [PengaturanController::class, 'index']);
    Route::patch('pengaturan', [PengaturanController::class, 'update'])->can('pengaturan.kelola');
    Route::get('log-aktivitas', [LogAktivitasController::class, 'index'])->can('log.lihat');
});
