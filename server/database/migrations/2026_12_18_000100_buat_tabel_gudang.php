<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tahap 3 (Gudang): supplier, barang masuk, surat jalan, permintaan barang, stok minimum (rencana C2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100)->unique();
            $t->string('telepon', 20)->nullable();
            $t->string('alamat', 255)->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('penerimaan', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->foreignId('supplier_id')->constrained('supplier');
            $t->string('no_faktur', 50);
            $t->date('tgl_faktur')->nullable();
            $t->foreignId('perangkat_id')->nullable()->constrained('perangkat');
            $t->foreignId('dibuat_oleh')->constrained('pengguna');
            $t->enum('status', ['selesai', 'batal'])->default('selesai');
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->foreignId('dibatalkan_oleh')->nullable()->constrained('pengguna');
            $t->foreignId('diotorisasi_oleh')->nullable()->constrained('pengguna');
            $t->string('alasan_batal', 255)->nullable();
            $t->timestamp('dibuat_pada')->useCurrent();
            $t->index('dibuat_pada');
        });
        // Satu faktur supplier hanya boleh masuk sekali selama penerimaannya belum dibatalkan (B3).
        DB::statement("ALTER TABLE penerimaan ADD penanda_aktif TINYINT AS (IF(status = 'selesai', 1, NULL)) STORED, ADD UNIQUE KEY faktur_unik (supplier_id, no_faktur, penanda_aktif)");

        Schema::create('penerimaan_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('penerimaan_id')->constrained('penerimaan');
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('satuan_produk_id')->constrained('satuan_produk');
            $t->decimal('jumlah', 15, 3);
            $t->decimal('faktor', 12, 3);
            $t->decimal('jumlah_dasar', 15, 3);
            $t->date('tgl_kedaluwarsa')->nullable();
            $t->unsignedBigInteger('harga_beli_satuan')->nullable()->comment('Owner saja (B1)');
            $t->decimal('harga_beli_dasar', 15, 4)->nullable()->comment('Owner saja (B1)');
            $t->foreignId('batch_id')->constrained('batch_stok');
        });

        Schema::create('permintaan_barang', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->enum('status', ['menunggu', 'diproses', 'ditolak', 'selesai'])->default('menunggu');
            $t->foreignId('dibuat_oleh')->constrained('pengguna');
            $t->foreignId('diproses_oleh')->nullable()->constrained('pengguna');
            $t->string('catatan', 255)->nullable();
            $t->string('alasan_tolak', 255)->nullable();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('permintaan_barang_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('permintaan_barang_id')->constrained('permintaan_barang');
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('satuan_produk_id')->constrained('satuan_produk');
            $t->decimal('jumlah', 15, 3);
        });

        Schema::create('surat_jalan', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('asal_lokasi_id')->constrained('lokasi');
            $t->foreignId('tujuan_lokasi_id')->constrained('lokasi');
            $t->enum('arah', ['kirim', 'kembali'])->comment('kirim = pusat → cabang, kembali = cabang → pusat');
            $t->enum('status', ['draf', 'dikirim', 'diterima', 'batal'])->default('draf');
            $t->foreignId('permintaan_id')->nullable()->constrained('permintaan_barang');
            $t->foreignId('dibuat_oleh')->constrained('pengguna');
            $t->foreignId('dikirim_oleh')->nullable()->constrained('pengguna');
            $t->timestamp('dikirim_pada')->nullable();
            $t->foreignId('diterima_oleh')->nullable()->constrained('pengguna');
            $t->timestamp('diterima_pada')->nullable();
            $t->boolean('ada_selisih')->default(false);
            $t->foreignId('selisih_dicek_oleh')->nullable()->constrained('pengguna');
            $t->timestamp('selisih_dicek_pada')->nullable();
            $t->string('catatan', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'tujuan_lokasi_id']);
        });

        Schema::create('surat_jalan_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('surat_jalan_id')->constrained('surat_jalan');
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('satuan_produk_id')->constrained('satuan_produk');
            $t->decimal('jumlah_rencana', 15, 3)->nullable()->comment('Dalam satuan_produk_id, dari draf');
            $t->decimal('jumlah_dikirim_dasar', 15, 3)->default(0);
            $t->decimal('jumlah_diterima_dasar', 15, 3)->nullable()->comment('Baik + rusak yang datang');
            $t->decimal('jumlah_rusak_dasar', 15, 3)->default(0);
            $t->string('alasan_selisih', 255)->nullable();
        });

        Schema::create('surat_jalan_batch', function (Blueprint $t) {
            $t->id();
            $t->foreignId('surat_jalan_baris_id')->constrained('surat_jalan_baris');
            $t->foreignId('batch_asal_id')->nullable()->constrained('batch_stok');
            $t->date('tgl_kedaluwarsa')->nullable();
            $t->decimal('jumlah_dasar', 15, 3);
        });

        Schema::create('stok_minimum', function (Blueprint $t) {
            $t->id();
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->decimal('jumlah_dasar', 15, 3);
            $t->timestamps();
            $t->unique(['produk_id', 'lokasi_id']);
        });
    }

    public function down(): void
    {
        foreach (['stok_minimum', 'surat_jalan_batch', 'surat_jalan_baris', 'surat_jalan', 'permintaan_barang_baris', 'permintaan_barang', 'penerimaan_baris', 'penerimaan', 'supplier'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
