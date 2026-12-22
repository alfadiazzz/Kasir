<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class UjiBackup extends Command
{
    protected $signature = 'tani99:uji-backup {berkas? : Berkas .sql.gz; kosong = backup terbaru dari tempat terpisah}';

    protected $description = 'Kembalikan backup ke database uji (<database>_uji_backup) dan periksa isinya; database asli tidak disentuh';

    public function handle(BackupService $backup): int
    {
        try {
            $h = $backup->uji($this->argument('berkas'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Backup {$h['berkas']} BISA dikembalikan (database {$h['database']}).");
        $this->line("Tabel: {$h['tabel']}. Transaksi: {$h['transaksi']}, terakhir {$h['terakhir']}. Stok sama dengan jumlah mutasinya.");
        $this->line('Cocokkan waktu transaksi terakhir dengan jam tutup toko pada hari backup itu.');

        return self::SUCCESS;
    }
}
