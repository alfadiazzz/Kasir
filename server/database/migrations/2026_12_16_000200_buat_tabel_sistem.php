<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan', function (Blueprint $t) {
            $t->string('kunci', 80)->primary();
            $t->json('nilai');
            $t->foreignId('diubah_oleh')->nullable()->constrained('pengguna');
            $t->timestamps();
        });

        // Hanya ditambah, tidak pernah diubah atau dihapus.
        Schema::create('log_aktivitas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pengguna_id')->nullable()->constrained('pengguna');
            $t->foreignId('perangkat_id')->nullable()->constrained('perangkat');
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi');
            $t->string('aksi', 60);
            $t->string('subjek_type', 40)->nullable();
            $t->string('subjek_id', 64)->nullable();
            $t->index(['subjek_type', 'subjek_id']);
            $t->json('sebelum')->nullable();
            $t->json('sesudah')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('dibuat_pada')->useCurrent()->index();
            $t->index(['aksi', 'dibuat_pada']);
        });

        Schema::create('kunci_idempotensi', function (Blueprint $t) {
            $t->id();
            $t->uuid('kunci');
            $t->string('pemilik', 60)->comment('perangkat:<id> atau anon:<ip>');
            $t->string('rute', 255);
            $t->char('hash_isi', 64);
            $t->unsignedSmallInteger('status_respons')->nullable()->comment('NULL = sedang diproses');
            $t->longText('isi_respons')->nullable();
            $t->timestamp('dibuat_pada')->useCurrent()->index();
            $t->unique(['pemilik', 'kunci']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kunci_idempotensi');
        Schema::dropIfExists('log_aktivitas');
        Schema::dropIfExists('pengaturan');
    }
};
