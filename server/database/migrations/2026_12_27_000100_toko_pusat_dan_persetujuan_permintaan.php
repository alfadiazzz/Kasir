<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kasir Toko Pusat: gudang pusat boleh berjualan, dan permintaan barang cabang disetujui dulu sebelum ke gudang. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lokasi', function (Blueprint $t) {
            $t->boolean('melayani_penjualan')->default(false)->comment('Hanya gudang pusat; cabang selalu berjualan');
            $t->string('nama_toko', 100)->nullable()->comment('Nama di struk dan laporan penjualan');
        });

        // Satu baris yang dikunci bergantian oleh penjualan di pusat dan persetujuan permintaan, supaya jatah cabang
        // tidak terjual di sela-selanya. Bukan baris lokasi: baris itu ikut terkunci oleh foreign key mutasi stok.
        Schema::create('kunci_proses', function (Blueprint $t) {
            $t->string('nama', 30)->primary();
        });
        DB::table('kunci_proses')->insert(['nama' => 'jatah_cabang']);

        DB::statement("ALTER TABLE permintaan_barang MODIFY status ENUM('menunggu','disetujui','diproses','ditolak','selesai') NOT NULL DEFAULT 'menunggu'");
        Schema::table('permintaan_barang', function (Blueprint $t) {
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('pengguna')->comment('NULL + disetujui = otomatis, Toko Pusat belum aktif');
            $t->timestamp('diputuskan_pada')->nullable();
            $t->string('catatan_gudang', 255)->nullable()->comment('Alasan gudang mengembalikan permintaan');
        });
        Schema::table('permintaan_barang_baris', function (Blueprint $t) {
            $t->decimal('jumlah_disetujui', 15, 3)->nullable()->comment('NULL = belum diputuskan, 0 = tidak diberikan');
        });

        // Permintaan lama memang sudah ditujukan ke gudang.
        DB::statement("UPDATE permintaan_barang_baris b JOIN permintaan_barang p ON p.id = b.permintaan_barang_id SET b.jumlah_disetujui = b.jumlah WHERE p.status <> 'ditolak'");
        DB::table('permintaan_barang')->where('status', 'menunggu')->update(['status' => 'disetujui']);
    }

    public function down(): void
    {
        Schema::table('permintaan_barang_baris', fn (Blueprint $t) => $t->dropColumn('jumlah_disetujui'));
        DB::table('permintaan_barang')->where('status', 'disetujui')->update(['status' => 'menunggu']);
        Schema::table('permintaan_barang', function (Blueprint $t) {
            $t->dropConstrainedForeignId('diputuskan_oleh');
            $t->dropColumn(['diputuskan_pada', 'catatan_gudang']);
        });
        DB::statement("ALTER TABLE permintaan_barang MODIFY status ENUM('menunggu','diproses','ditolak','selesai') NOT NULL DEFAULT 'menunggu'");
        Schema::dropIfExists('kunci_proses');
        Schema::table('lokasi', fn (Blueprint $t) => $t->dropColumn(['melayani_penjualan', 'nama_toko']));
    }
};
