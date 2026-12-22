<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tahap 6A: stok opname. Tabel lama tidak berubah selain jenis persetujuan `opname`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opname', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->enum('cakupan', ['semua', 'kategori', 'pilihan']);
            $t->foreignId('kategori_id')->nullable()->constrained('kategori');
            $t->enum('status', ['berjalan', 'ditutup', 'menunggu', 'selesai', 'batal'])->default('berjalan')->comment('ditutup = selisih tampil, alasan diisi; menunggu = di pusat');
            $t->unsignedSmallInteger('putaran')->default(1)->comment('Naik setiap ada barang yang dikembalikan untuk dihitung ulang');
            $t->foreignId('persetujuan_id')->nullable()->constrained('persetujuan');
            $t->string('catatan_pusat', 255)->nullable();
            $t->foreignId('dimulai_oleh')->constrained('pengguna');
            $t->foreignId('perangkat_id')->nullable()->constrained('perangkat');
            $t->timestamp('ditutup_pada')->nullable();
            $t->timestamp('selesai_pada')->nullable();
            $t->foreignId('disetujui_oleh')->nullable()->constrained('pengguna');
            $t->timestamps();
            $t->index('selesai_pada');
        });
        // Dua sesi sekaligus di satu lokasi bisa mengoreksi selisih yang sama dua kali.
        DB::statement("ALTER TABLE opname ADD penanda_aktif TINYINT AS (IF(status IN ('berjalan', 'ditutup', 'menunggu'), 1, NULL)) STORED, ADD UNIQUE KEY opname_aktif_unik (lokasi_id, penanda_aktif)");

        Schema::create('opname_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('opname_id')->constrained('opname');
            $t->foreignId('produk_id')->constrained('produk');
            $t->enum('status', ['dihitung', 'hitung_ulang'])->default('dihitung');
            $t->unsignedSmallInteger('putaran')->default(1);
            $t->unsignedBigInteger('penanda')->comment('id mutasi_stok terakhir barang ini di lokasi ini saat dihitung');
            $t->foreignId('dihitung_oleh')->constrained('pengguna');
            $t->timestamp('dihitung_pada')->useCurrent();
            $t->decimal('harga_modal', 15, 4)->nullable()->comment('Saat disetujui. Owner saja');
            $t->unsignedBigInteger('harga_eceran')->nullable()->comment('Eceran pusat satuan dasar saat disetujui');
            $t->unique(['opname_id', 'produk_id']);
        });

        Schema::create('opname_hitungan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('opname_baris_id')->constrained('opname_baris')->cascadeOnDelete();
            $t->date('tgl_kedaluwarsa')->nullable();
            $t->enum('kondisi', ['baik', 'rusak']);
            $t->decimal('fisik', 15, 3);
            $t->decimal('sistem', 15, 3)->comment('Stok tercatat saat dihitung');
            $t->decimal('selisih', 15, 3)->storedAs('fisik - sistem');
            $t->enum('alasan', ['hilang', 'rusak', 'salah_hitung', 'dimusnahkan', 'lainnya'])->nullable();
            $t->string('catatan', 200)->nullable();
        });
        DB::statement("ALTER TABLE opname_hitungan ADD ed_kunci DATE AS (COALESCE(tgl_kedaluwarsa, '9999-12-31')) STORED, ADD UNIQUE KEY hitungan_unik (opname_baris_id, ed_kunci, kondisi), ADD CONSTRAINT hitungan_tidak_negatif CHECK (fisik >= 0 AND sistem >= 0)");

        DB::statement("ALTER TABLE persetujuan MODIFY jenis ENUM('harga_cabang','bon_lewat_batas','retur','opname') NOT NULL");
    }

    public function down(): void
    {
        foreach (['opname_hitungan', 'opname_baris', 'opname'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('persetujuan')->where('jenis', 'opname')->delete(); // enum lama tidak mengenal jenis ini
        DB::statement("ALTER TABLE persetujuan MODIFY jenis ENUM('harga_cabang','bon_lewat_batas','retur') NOT NULL");
    }
};
