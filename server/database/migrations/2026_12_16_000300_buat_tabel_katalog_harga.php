<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 60)->unique();
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('produk', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 40)->nullable()->unique()->comment('Kode produk bisnis (dari sistem lama atau otomatis)');
            $t->char('kode_internal', 13)->nullable()->unique()->comment('EAN-13 awalan 20 (K-108)');
            $t->string('nama', 150);
            $t->string('merek', 80)->nullable();
            $t->foreignId('kategori_id')->constrained('kategori');
            $t->string('bahan_aktif', 150)->nullable();
            $t->string('foto', 255)->nullable();
            $t->enum('status', ['draft', 'aktif', 'nonaktif'])->default('aktif');
            $t->boolean('dijual_curah')->default(false);
            $t->boolean('punya_kedaluwarsa')->default(true);
            $t->decimal('hpp_rata', 15, 4)->nullable()->comment('Harga modal rata-rata tertimbang per satuan dasar. Owner saja.');
            $t->timestamps();
            $t->index('nama');
            $t->index('updated_at');
        });

        Schema::create('satuan_produk', function (Blueprint $t) {
            $t->id();
            $t->foreignId('produk_id')->constrained('produk');
            $t->string('nama', 30);
            $t->decimal('faktor', 12, 3)->comment('Jumlah satuan dasar dalam 1 satuan ini');
            $t->boolean('adalah_dasar')->default(false);
            $t->string('barcode', 40)->nullable()->unique();
            $t->unsignedBigInteger('harga_eceran')->nullable();
            $t->unsignedBigInteger('harga_langganan')->nullable();
            $t->unsignedBigInteger('harga_grosir')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->unique(['produk_id', 'nama']);
            $t->index('updated_at');
        });
        DB::statement('ALTER TABLE satuan_produk ADD CONSTRAINT satuan_faktor_positif CHECK (faktor > 0)');
        // Tepat satu satuan dasar per produk.
        DB::statement('ALTER TABLE satuan_produk ADD penanda_dasar TINYINT AS (IF(adalah_dasar, 1, NULL)) STORED, ADD UNIQUE KEY satuan_satu_dasar (produk_id, penanda_dasar)');

        Schema::create('persetujuan', function (Blueprint $t) {
            $t->id();
            $t->enum('jenis', ['harga_cabang']);
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->foreignId('diminta_oleh')->constrained('pengguna');
            $t->foreignId('perangkat_id')->nullable()->constrained('perangkat');
            $t->json('data');
            $t->enum('status', ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'])->default('menunggu');
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('pengguna');
            $t->timestamp('diputuskan_pada')->nullable();
            $t->string('catatan', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'jenis']);
        });

        Schema::create('harga_cabang', function (Blueprint $t) {
            $t->id();
            $t->foreignId('satuan_produk_id')->constrained('satuan_produk');
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->enum('tingkat', ['eceran', 'langganan', 'grosir']);
            $t->unsignedBigInteger('harga');
            $t->dateTime('berlaku_mulai');
            $t->date('berlaku_sampai')->nullable()->comment('Inklusif sampai 23:59:59 WIB. NULL = permanen');
            $t->foreignId('persetujuan_id')->unique()->constrained('persetujuan');
            $t->timestamp('dicabut_pada')->nullable();
            $t->timestamps();
            $t->index(['satuan_produk_id', 'lokasi_id', 'tingkat']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('harga_cabang');
        Schema::dropIfExists('persetujuan');
        Schema::dropIfExists('satuan_produk');
        Schema::dropIfExists('produk');
        Schema::dropIfExists('kategori');
    }
};
