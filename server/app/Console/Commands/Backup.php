<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/** Dijalankan otomatis setiap hari (routes/console.php). */
class Backup extends Command
{
    protected $signature = 'tani99:backup';

    protected $description = 'Backup database, kirim ke tempat terpisah, lalu hapus yang sudah lewat masa simpan';

    public function handle(BackupService $backup): int
    {
        try {
            $this->info('Backup selesai: '.$backup->buat());

            return self::SUCCESS;
        } catch (\RuntimeException $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
