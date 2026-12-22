<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** K-615: bon awal = bon dari sebelum memakai sistem, tanpa transaksi. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE impor MODIFY jenis ENUM('katalog','stok_awal','pelanggan') NOT NULL");
        Schema::table('bon', function (Blueprint $t) {
            $t->unsignedBigInteger('transaksi_id')->nullable()->change();
            $t->date('tanggal_awal')->nullable()->after('transaksi_id')->comment('Hanya bon awal (tanpa transaksi)');
            $t->foreignId('impor_id')->nullable()->after('tanggal_awal')->constrained('impor');
            $t->char('sidik_awal', 64)->nullable()->unique()->after('impor_id')->comment('Sidik baris impor; mencegah bon awal ganda');
        });
        DB::statement('ALTER TABLE bon ADD CONSTRAINT bon_sumber_sah CHECK ((transaksi_id IS NULL) = (tanggal_awal IS NOT NULL AND sidik_awal IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bon DROP CONSTRAINT bon_sumber_sah');
        Schema::table('bon', function (Blueprint $t) {
            $t->dropForeign(['transaksi_id']);
            $t->dropConstrainedForeignId('impor_id');
            $t->dropColumn(['tanggal_awal', 'sidik_awal']);
            $t->unsignedBigInteger('transaksi_id')->nullable(false)->change();
            $t->foreign('transaksi_id')->references('id')->on('transaksi');
        });
        DB::statement("ALTER TABLE impor MODIFY jenis ENUM('katalog','stok_awal') NOT NULL");
    }
};
