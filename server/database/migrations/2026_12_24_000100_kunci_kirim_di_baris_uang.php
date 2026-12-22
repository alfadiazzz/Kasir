<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K-614: kunci kiriman disimpan bersama barisnya, supaya kiriman ulang setelah server mati tidak tercatat dua kali. */
return new class extends Migration
{
    private const KOLOM = ['transaksi' => ['kirim'], 'pelunasan' => ['kirim'], 'retur' => ['kirim', 'proses']];

    public function up(): void
    {
        foreach (self::KOLOM as $tabel => $daftar) {
            Schema::table($tabel, function (Blueprint $t) use ($daftar) {
                foreach ($daftar as $x) {
                    $t->uuid("kunci_$x")->nullable()->unique()->comment('Idempotency-Key; NULL untuk baris lama');
                    $t->char("hash_$x", 64)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::KOLOM as $tabel => $daftar) {
            Schema::table($tabel, function (Blueprint $t) use ($daftar) {
                foreach ($daftar as $x) {
                    $t->dropColumn(["kunci_$x", "hash_$x"]);
                }
            });
        }
    }
};
