<?php

namespace Tests\Concerns;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * K-318: memastikan baris penomoran hari itu dibuat dengan INSERT IGNORE sebelum transaksi database dibuka.
 * Di dalam test, RefreshDatabase sudah membuka satu transaksi, jadi "di luar transaksi layanan" = tingkat dasar test.
 */
trait MengamatiPenomoran
{
    protected function pastikanPenomoranDisiapkanDiLuarTransaksi(callable $aksi, int $jumlahInsert = 1): void
    {
        $dasar = DB::transactionLevel();
        $catat = [];
        DB::listen(function (QueryExecuted $q) use (&$catat) {
            if (preg_match('/^\s*insert\b.*\bpenomoran\b/is', $q->sql)) {
                $catat[] = ['sql' => strtolower(ltrim($q->sql)), 'tingkat' => $q->connection->transactionLevel()];
            }
        });

        $aksi();

        $this->assertCount($jumlahInsert, $catat, 'jumlah INSERT ke penomoran tidak sesuai (INSERT cadangan di dalam transaksi berarti siapkan() terlewat)');
        foreach ($catat as $c) {
            $this->assertStringStartsWith('insert ignore', $c['sql']);
            $this->assertSame($dasar, $c['tingkat'], 'INSERT penomoran harus terjadi sebelum DB::transaction milik layanan');
        }
    }
}
