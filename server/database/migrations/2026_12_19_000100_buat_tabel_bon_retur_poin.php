<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Skema Tahap 4: bon, pelunasan, retur, poin (rencana C2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pelanggan', function (Blueprint $t) {
            $t->unsignedBigInteger('batas_bon')->default(0)->after('tingkat');
            $t->unsignedInteger('saldo_poin')->default(0)->after('batas_bon')->comment('Cache dari poin_riwayat');
        });

        Schema::table('transaksi', function (Blueprint $t) {
            $t->unsignedBigInteger('bon')->default(0)->after('kembalian')->comment('Sisa yang jadi bon saat dibuat');
            $t->unsignedInteger('poin_tarif')->nullable()->after('bon')->comment('Potret poin_per_rupiah');
            $t->unsignedInteger('poin_diberikan')->default(0)->after('poin_tarif');
        });

        DB::statement("ALTER TABLE persetujuan MODIFY jenis ENUM('harga_cabang','bon_lewat_batas','retur') NOT NULL");
        Schema::table('persetujuan', function (Blueprint $t) {
            $t->timestamp('berlaku_sampai')->nullable()->after('catatan');
            $t->timestamp('dipakai_pada')->nullable()->after('berlaku_sampai');
        });

        // Bertanda (signed) supaya kolom turunan `sisa` aman; CHECK menjaga tidak negatif.
        Schema::create('bon', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transaksi_id')->unique()->constrained('transaksi');
            $t->foreignId('pelanggan_id')->constrained('pelanggan');
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->bigInteger('jumlah');
            $t->bigInteger('terbayar')->default(0);
            $t->bigInteger('berkurang_retur')->default(0);
            $t->bigInteger('sisa')->storedAs('jumlah - terbayar - berkurang_retur');
            $t->enum('status', ['belum_lunas', 'lunas', 'batal'])->default('belum_lunas');
            $t->foreignId('persetujuan_id')->nullable()->constrained('persetujuan');
            $t->foreignId('diizinkan_oleh')->nullable()->constrained('pengguna')->comment('Owner yang mengizinkan lewat batas');
            $t->timestamps();
            $t->index(['pelanggan_id', 'status']);
            $t->index(['lokasi_id', 'status']);
        });
        DB::statement('ALTER TABLE bon ADD CONSTRAINT bon_angka_sah CHECK (jumlah > 0 AND terbayar >= 0 AND berkurang_retur >= 0 AND terbayar + berkurang_retur <= jumlah)');

        Schema::create('pelunasan', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('pelanggan_id')->constrained('pelanggan');
            $t->foreignId('lokasi_id')->constrained('lokasi')->comment('Cabang tempat membayar');
            $t->foreignId('perangkat_id')->constrained('perangkat');
            $t->foreignId('sesi_kas_id')->constrained('sesi_kas');
            $t->foreignId('kasir_id')->constrained('pengguna');
            $t->unsignedBigInteger('jumlah');
            $t->enum('metode', ['tunai', 'transfer']);
            $t->unsignedBigInteger('uang_diterima')->nullable();
            $t->unsignedBigInteger('kembalian')->default(0);
            $t->foreignId('rekening_id')->nullable()->constrained('rekening');
            $t->string('referensi', 100)->nullable();
            $t->enum('status', ['selesai', 'batal'])->default('selesai');
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->foreignId('dibatalkan_oleh')->nullable()->constrained('pengguna');
            $t->foreignId('diotorisasi_oleh')->nullable()->constrained('pengguna');
            $t->string('alasan_batal', 255)->nullable();
            $t->unsignedSmallInteger('cetak_ulang')->default(0);
            $t->timestamp('dibuat_pada')->useCurrent();
            $t->index(['lokasi_id', 'dibuat_pada']);
            $t->index('pelanggan_id');
        });

        Schema::create('pelunasan_alokasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pelunasan_id')->constrained('pelunasan');
            $t->foreignId('bon_id')->constrained('bon');
            $t->unsignedBigInteger('jumlah');
        });

        Schema::create('retur', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('transaksi_id')->constrained('transaksi');
            $t->foreignId('pelanggan_id')->nullable()->constrained('pelanggan');
            $t->foreignId('lokasi_id')->constrained('lokasi')->comment('Cabang tempat retur');
            $t->foreignId('perangkat_id')->constrained('perangkat');
            $t->foreignId('sesi_kas_id')->nullable()->constrained('sesi_kas')->comment('Diisi saat diproses');
            $t->foreignId('kasir_id')->constrained('pengguna');
            $t->unsignedBigInteger('nilai');
            $t->unsignedBigInteger('kurangi_bon')->default(0);
            $t->unsignedBigInteger('uang_kembali')->default(0);
            $t->enum('metode_uang', ['tunai', 'transfer'])->default('tunai');
            $t->string('referensi', 100)->nullable();
            $t->string('alasan', 255)->nullable();
            $t->enum('status', ['menunggu', 'disetujui', 'ditolak', 'selesai', 'batal']);
            $t->json('pengecualian')->nullable()->comment('Syarat yang tidak terpenuhi');
            $t->foreignId('persetujuan_id')->nullable()->constrained('persetujuan');
            $t->foreignId('diotorisasi_oleh')->nullable()->constrained('pengguna');
            $t->timestamp('diproses_pada')->nullable();
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->foreignId('dibatalkan_oleh')->nullable()->constrained('pengguna');
            $t->foreignId('batal_diotorisasi_oleh')->nullable()->constrained('pengguna');
            $t->string('alasan_batal', 255)->nullable();
            $t->unsignedSmallInteger('cetak_ulang')->default(0);
            $t->timestamp('dibuat_pada')->useCurrent();
            $t->index(['lokasi_id', 'dibuat_pada']);
            $t->index(['transaksi_id', 'status']);
        });

        Schema::create('retur_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('retur_id')->constrained('retur');
            $t->foreignId('transaksi_baris_id')->constrained('transaksi_baris');
            $t->decimal('jumlah', 15, 3);
            $t->decimal('jumlah_dasar', 15, 3);
            $t->enum('kondisi', ['baik', 'rusak']);
            $t->unsignedBigInteger('nilai');
        });

        Schema::create('retur_baris_batch', function (Blueprint $t) {
            $t->id();
            $t->foreignId('retur_baris_id')->constrained('retur_baris');
            $t->foreignId('batch_asal_id')->constrained('batch_stok');
            $t->foreignId('batch_tujuan_id')->constrained('batch_stok');
            $t->decimal('jumlah_dasar', 15, 3);
        });

        // Hanya ditambah, seperti mutasi_stok.
        Schema::create('poin_riwayat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pelanggan_id')->constrained('pelanggan');
            $t->integer('perubahan');
            $t->unsignedInteger('saldo_setelah');
            $t->enum('sumber', ['transaksi', 'pelunasan', 'retur', 'void', 'batal_pelunasan', 'batal_retur']);
            $t->unsignedBigInteger('sumber_id');
            $t->foreignId('transaksi_id')->constrained('transaksi');
            $t->foreignId('pengguna_id')->nullable()->constrained('pengguna');
            $t->timestamp('dibuat_pada')->useCurrent();
            $t->index(['pelanggan_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['poin_riwayat', 'retur_baris_batch', 'retur_baris', 'retur', 'pelunasan_alokasi', 'pelunasan', 'bon'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
        Schema::table('persetujuan', fn (Blueprint $t) => $t->dropColumn(['berlaku_sampai', 'dipakai_pada']));
        DB::table('persetujuan')->where('jenis', '!=', 'harga_cabang')->delete(); // enum lama tidak mengenal jenis ini
        DB::statement("ALTER TABLE persetujuan MODIFY jenis ENUM('harga_cabang') NOT NULL");
        Schema::table('transaksi', fn (Blueprint $t) => $t->dropColumn(['bon', 'poin_tarif', 'poin_diberikan']));
        Schema::table('pelanggan', fn (Blueprint $t) => $t->dropColumn(['batas_bon', 'saldo_poin']));
    }
};
