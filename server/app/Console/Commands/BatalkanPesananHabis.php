<?php

namespace App\Console\Commands;

use App\Services\Online\PesananOnlineService;
use Illuminate\Console\Command;

class BatalkanPesananHabis extends Command
{
    protected $signature = 'tani99:batalkan-pesanan-habis';

    protected $description = 'Batalkan pesanan online yang lewat batas bayar dan kembalikan stoknya';

    public function handle(PesananOnlineService $pesanan): int
    {
        $this->info($pesanan->batalkanYangHabis().' pesanan dibatalkan.');

        return self::SUCCESS;
    }
}
