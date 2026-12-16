<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder produksi: hanya data dasar yang aman untuk server sungguhan (kategori default).
 * Pengaturan memakai nilai bawaan di config/tani99.php sampai owner mengubahnya.
 * Data contoh: php artisan db:seed --class=DemoSeeder (ditolak di APP_ENV=production).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(KategoriSeeder::class);
    }
}
