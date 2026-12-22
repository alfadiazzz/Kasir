<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 5 (rencana C3): alamat notifikasi HP dan indeks tanggal untuk beranda & laporan. Tidak mengubah kolom lama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('token_push', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perangkat_id')->unique()->constrained('perangkat')->cascadeOnDelete();
            $t->foreignId('pengguna_id')->constrained('pengguna')->cascadeOnDelete();
            $t->string('token', 512);
            $t->enum('platform', ['android', 'ios']);
            $t->timestamps();
        });
        // Dua yang pertama memuat semua kolom yang dijumlahkan, jadi omzet dihitung dari indeks saja.
        Schema::table('transaksi', fn (Blueprint $t) => $t->index(['dibuat_pada', 'status', 'lokasi_id', 'total', 'bon'], 'transaksi_omzet'));
        Schema::table('retur', fn (Blueprint $t) => $t->index(['diproses_pada', 'status', 'lokasi_id', 'nilai'], 'retur_omzet'));
        Schema::table('pelunasan', fn (Blueprint $t) => $t->index('dibuat_pada'));
        Schema::table('mutasi_stok', fn (Blueprint $t) => $t->index('dibuat_pada'));
    }

    public function down(): void
    {
        Schema::table('mutasi_stok', fn (Blueprint $t) => $t->dropIndex(['dibuat_pada']));
        Schema::table('pelunasan', fn (Blueprint $t) => $t->dropIndex(['dibuat_pada']));
        Schema::table('retur', fn (Blueprint $t) => $t->dropIndex('retur_omzet'));
        Schema::table('transaksi', fn (Blueprint $t) => $t->dropIndex('transaksi_omzet'));
        Schema::dropIfExists('token_push');
    }
};
