<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Skema Tahap 2 (rencana C2). Tidak mengubah tabel Tahap 1. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pelanggan', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100);
            $t->string('no_hp', 20)->nullable()->unique()->comment('Ternormalisasi ke 08...');
            $t->string('alamat', 255)->nullable();
            $t->enum('tingkat', ['eceran', 'langganan', 'grosir'])->default('eceran');
            $t->string('catatan', 255)->nullable();
            $t->boolean('aktif')->default(true);
            $t->foreignId('didaftarkan_di')->nullable()->constrained('lokasi');
            $t->foreignId('dibuat_oleh')->nullable()->constrained('pengguna');
            $t->timestamps();
            $t->index('nama');
        });

        Schema::create('rekening', function (Blueprint $t) {
            $t->id();
            $t->string('bank', 50);
            $t->string('nomor', 50);
            $t->string('atas_nama', 100);
            $t->boolean('aktif')->default(true);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->timestamps();
        });

        Schema::create('sesi_kas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->foreignId('perangkat_id')->constrained('perangkat');
            $t->date('tanggal');
            $t->foreignId('dibuka_oleh')->constrained('pengguna');
            $t->timestamp('dibuka_pada');
            $t->unsignedBigInteger('modal_awal')->default(0);
            $t->foreignId('ditutup_oleh')->nullable()->constrained('pengguna');
            $t->timestamp('ditutup_pada')->nullable();
            $t->bigInteger('uang_dihitung')->nullable();
            $t->json('rincian_pecahan')->nullable();
            $t->bigInteger('uang_seharusnya')->nullable()->comment('Potret saat tutup');
            $t->bigInteger('selisih')->nullable();
            $t->string('catatan', 255)->nullable();
            $t->enum('status', ['buka', 'tutup'])->default('buka');
            $t->timestamps();
            $t->unique(['perangkat_id', 'tanggal']);
            $t->index(['lokasi_id', 'tanggal']);
        });

        // Hanya ditambah.
        Schema::create('pengeluaran_kas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sesi_kas_id')->constrained('sesi_kas');
            $t->unsignedBigInteger('jumlah');
            $t->string('keterangan', 255);
            $t->foreignId('pengguna_id')->constrained('pengguna');
            $t->timestamp('dibuat_pada')->useCurrent();
        });
        DB::statement('ALTER TABLE pengeluaran_kas ADD CONSTRAINT pengeluaran_positif CHECK (jumlah > 0)');

        Schema::create('penomoran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->string('jenis', 20);
            $t->date('tanggal');
            $t->unsignedInteger('terakhir')->default(0);
            $t->unique(['lokasi_id', 'jenis', 'tanggal']);
        });

        Schema::create('transaksi', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->foreignId('perangkat_id')->constrained('perangkat');
            $t->foreignId('sesi_kas_id')->constrained('sesi_kas');
            $t->foreignId('kasir_id')->constrained('pengguna');
            $t->foreignId('pelanggan_id')->nullable()->constrained('pelanggan')->comment('Kosong = Umum');
            $t->enum('tingkat', ['eceran', 'langganan', 'grosir']);
            $t->unsignedInteger('jumlah_item');
            $t->unsignedBigInteger('total');
            $t->unsignedBigInteger('dibayar');
            $t->unsignedBigInteger('kembalian')->default(0);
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

        Schema::create('transaksi_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transaksi_id')->constrained('transaksi');
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('satuan_produk_id')->constrained('satuan_produk');
            $t->string('nama_produk', 150)->comment('Potret');
            $t->string('nama_satuan', 50)->comment('Potret');
            $t->decimal('jumlah', 15, 3);
            $t->decimal('faktor', 12, 3);
            $t->decimal('jumlah_dasar', 15, 3);
            $t->unsignedBigInteger('harga_satuan');
            $t->enum('sumber_harga', ['pusat', 'cabang']);
            $t->unsignedBigInteger('subtotal');
            $t->decimal('hpp_dasar', 15, 4)->nullable()->comment('Potret produk.hpp_rata, hanya owner');
        });

        Schema::create('transaksi_baris_batch', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transaksi_baris_id')->constrained('transaksi_baris');
            $t->foreignId('batch_id')->constrained('batch_stok');
            $t->decimal('jumlah_dasar', 15, 3);
        });

        Schema::create('pembayaran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transaksi_id')->constrained('transaksi');
            $t->enum('metode', ['tunai', 'transfer']);
            $t->unsignedBigInteger('jumlah');
            $t->unsignedBigInteger('uang_diterima')->nullable()->comment('Tunai');
            $t->foreignId('rekening_id')->nullable()->constrained('rekening');
            $t->string('referensi', 100)->nullable();
            $t->boolean('dikonfirmasi')->default(true);
        });

        Schema::create('otorisasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pengguna_id')->constrained('pengguna')->comment('Owner/admin pemilik PIN');
            $t->foreignId('perangkat_id')->constrained('perangkat');
            $t->string('aksi', 50);
            $t->char('token_hash', 64)->unique();
            $t->timestamp('kedaluwarsa');
            $t->timestamp('dipakai_pada')->nullable();
            $t->string('subjek', 100)->nullable();
            $t->timestamp('dibuat_pada')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['otorisasi', 'pembayaran', 'transaksi_baris_batch', 'transaksi_baris', 'transaksi', 'penomoran', 'pengeluaran_kas', 'sesi_kas', 'rekening', 'pelanggan'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};
