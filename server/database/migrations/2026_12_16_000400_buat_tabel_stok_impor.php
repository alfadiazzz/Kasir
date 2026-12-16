<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impor', function (Blueprint $t) {
            $t->id();
            $t->enum('jenis', ['katalog', 'stok_awal']);
            $t->string('nama_file', 255);
            $t->enum('status', ['pratinjau', 'diterapkan', 'dibatalkan'])->default('pratinjau');
            $t->json('ringkasan')->nullable();
            $t->json('galat')->nullable();
            $t->json('peringatan')->nullable();
            $t->longText('baris')->nullable()->comment('Baris yang sudah dinormalkan (JSON), dipakai saat diterapkan');
            $t->foreignId('pengguna_id')->constrained('pengguna');
            $t->timestamp('diterapkan_pada')->nullable();
            $t->timestamps();
        });

        Schema::create('batch_stok', function (Blueprint $t) {
            $t->id();
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->date('tgl_kedaluwarsa')->nullable();
            $t->enum('kondisi', ['baik', 'rusak'])->default('baik');
            $t->decimal('jumlah', 15, 3)->default(0)->comment('Dalam satuan dasar');
            $t->timestamps();
            $t->index(['lokasi_id', 'produk_id']);
        });
        DB::statement('ALTER TABLE batch_stok ADD CONSTRAINT batch_stok_tidak_negatif CHECK (jumlah >= 0)');
        // ED kosong tetap unik (K-106).
        DB::statement("ALTER TABLE batch_stok ADD ed_kunci DATE AS (COALESCE(tgl_kedaluwarsa, '9999-12-31')) STORED, ADD UNIQUE KEY batch_unik (produk_id, lokasi_id, ed_kunci, kondisi)");

        // Hanya ditambah. Setiap perubahan stok = satu baris di sini.
        Schema::create('mutasi_stok', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('batch_stok');
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->enum('jenis', ['stok_awal', 'penjualan', 'void', 'penerimaan', 'kirim', 'terima', 'opname', 'retur', 'rusak']);
            $t->decimal('jumlah', 15, 3)->comment('Bertanda: + masuk, - keluar. Satuan dasar');
            $t->decimal('saldo_setelah', 15, 3);
            $t->morphs('referensi');
            $t->foreignId('pengguna_id')->nullable()->constrained('pengguna');
            $t->foreignId('perangkat_id')->nullable()->constrained('perangkat');
            $t->string('catatan', 255)->nullable();
            $t->timestamp('dibuat_pada')->useCurrent();
            $t->index(['lokasi_id', 'produk_id', 'dibuat_pada']);
        });
        DB::statement('ALTER TABLE mutasi_stok ADD CONSTRAINT mutasi_tidak_nol CHECK (jumlah <> 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_stok');
        Schema::dropIfExists('batch_stok');
        Schema::dropIfExists('impor');
    }
};
