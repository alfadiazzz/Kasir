<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class Pepper extends Command
{
    protected $signature = 'tani99:pepper';

    protected $description = 'Buat nilai acak untuk PIN_PEPPER di .env (sekali saja, sebelum ada akun)';

    public function handle(): int
    {
        if (config('tani99.pin_pepper')) {
            $this->warn('PIN_PEPPER sudah terisi. Mengganti nilainya membuat semua PIN lama tidak berlaku.');
        }
        $this->line('PIN_PEPPER='.base64_encode(random_bytes(32)));
        $this->line('Salin baris di atas ke file .env.');

        return self::SUCCESS;
    }
}
