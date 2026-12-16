<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lokasi', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 5)->unique()->comment('Dipakai di nomor dokumen, mis. T99-NGW-...');
            $t->string('nama', 100);
            $t->enum('jenis', ['pusat', 'cabang']);
            $t->string('alamat', 255)->nullable();
            $t->string('telepon', 30)->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        // Hanya boleh ada satu gudang pusat.
        DB::statement("ALTER TABLE lokasi ADD penanda_pusat TINYINT AS (IF(jenis = 'pusat', 1, NULL)) STORED, ADD UNIQUE KEY lokasi_satu_pusat (penanda_pusat)");

        Schema::create('pengguna', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100);
            $t->enum('peran', ['owner', 'admin', 'staf']);
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi');
            $t->char('pin_kunci', 64)->unique()->comment('HMAC-SHA256(PIN_PEPPER, pin); lihat keputusan K-102');
            $t->boolean('aktif')->default(true);
            $t->timestamp('pin_diubah_pada')->nullable();
            $t->timestamps();
        });

        Schema::create('perangkat', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 100);
            $t->enum('jenis', ['kasir', 'gudang', 'manajemen']);
            $t->foreignId('lokasi_id')->nullable()->constrained('lokasi');
            $t->string('platform', 30)->nullable();
            $t->string('versi_aplikasi', 20)->nullable();
            $t->char('kode_daftar_hash', 64)->nullable()->unique();
            $t->timestamp('kode_kedaluwarsa')->nullable();
            $t->timestamp('terdaftar_pada')->nullable();
            $t->timestamp('terakhir_aktif')->nullable();
            $t->timestamp('dicabut_pada')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('pengguna');
            $t->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->foreignId('perangkat_id')->nullable()->constrained('perangkat')->cascadeOnDelete()
                ->comment('Perangkat tempat token pengguna dibuat (K-103)');
            $t->text('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('percobaan_pin', function (Blueprint $t) {
            $t->foreignId('perangkat_id')->primary()->constrained('perangkat')->cascadeOnDelete();
            $t->unsignedSmallInteger('jumlah_gagal')->default(0);
            $t->timestamp('terkunci_sampai')->nullable();
            $t->timestamp('diubah_pada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('percobaan_pin');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('perangkat');
        Schema::dropIfExists('pengguna');
        Schema::dropIfExists('lokasi');
    }
};
