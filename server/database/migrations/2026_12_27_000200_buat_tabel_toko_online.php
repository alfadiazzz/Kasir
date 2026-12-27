<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Toko Online: pesanan yang disiapkan dan dikirim dari gudang pusat (K-801 dst). */
return new class extends Migration
{
    public function up(): void
    {
        // Halaman web memakai sesi; server ini sebelumnya hanya API dan belum punya tabelnya.
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::table('produk', function (Blueprint $t) {
            $t->boolean('dijual_online')->default(true);
        });

        Schema::create('pesanan_online', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 30)->unique();
            $t->string('token', 40)->unique()->comment('Alamat halaman pesanan milik pembeli');
            $t->uuid('kunci_kirim')->unique()->comment('Checkout yang terkirim dua kali tidak menjadi dua pesanan');
            $t->foreignId('lokasi_id')->constrained('lokasi');
            $t->string('nama', 100);
            $t->string('hp', 20);
            $t->string('alamat', 255);
            $t->string('kecamatan', 100);
            $t->string('kabupaten', 100);
            $t->string('kode_pos', 5);
            $t->string('catatan', 255)->nullable();
            $t->enum('pengiriman', ['reguler', 'kargo']);
            $t->enum('metode', ['transfer', 'cod']);
            $t->unsignedBigInteger('subtotal');
            $t->unsignedBigInteger('ongkir');
            $t->unsignedBigInteger('total');
            $t->enum('status', ['menunggu_bayar', 'diperiksa', 'diproses', 'dikirim', 'selesai', 'batal']);
            $t->timestamp('batas_bayar')->nullable();
            $t->string('bukti')->nullable();
            $t->timestamp('bukti_dikirim_pada')->nullable();
            $t->string('bukti_ditolak')->nullable()->comment('Alasan bukti terakhir ditolak');
            $t->string('resi', 60)->nullable();
            $t->timestamp('dibayar_pada')->nullable();
            $t->timestamp('dikirim_pada')->nullable();
            $t->timestamp('selesai_pada')->nullable();
            $t->timestamp('dibatalkan_pada')->nullable();
            $t->string('alasan_batal')->nullable()->comment('NULL + batal = lewat batas bayar');
            $t->timestamps();
            $t->index(['status', 'batas_bayar']);
        });

        Schema::create('pesanan_online_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pesanan_online_id')->constrained('pesanan_online');
            $t->foreignId('produk_id')->constrained('produk');
            $t->foreignId('satuan_produk_id')->constrained('satuan_produk');
            $t->string('nama_produk', 170);
            $t->string('nama_satuan', 50);
            $t->unsignedInteger('jumlah');
            $t->decimal('jumlah_dasar', 15, 3);
            $t->unsignedBigInteger('harga_satuan');
            $t->unsignedBigInteger('subtotal');
            $t->decimal('hpp_dasar', 15, 4)->nullable();
        });

        Schema::create('pesanan_online_batch', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pesanan_online_baris_id')->constrained('pesanan_online_baris');
            $t->foreignId('batch_id')->constrained('batch_stok');
            $t->decimal('jumlah_dasar', 15, 3);
        });
    }

    public function down(): void
    {
        foreach (['pesanan_online_batch', 'pesanan_online_baris', 'pesanan_online', 'sessions'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('produk', fn (Blueprint $t) => $t->dropColumn('dijual_online'));
    }
};
