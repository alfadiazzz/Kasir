<?php

namespace Database\Seeders;

use App\Models\Kategori;
use Illuminate\Database\Seeder;

class KategoriSeeder extends Seeder
{
    public const KATEGORI = ['Insektisida', 'Fungisida', 'Herbisida', 'Pupuk', 'Benih', 'Alat'];

    public function run(): void
    {
        foreach (self::KATEGORI as $i => $nama) {
            Kategori::firstOrCreate(['nama' => $nama], ['urutan' => $i + 1]);
        }
    }
}
