<?php

namespace App\Console\Commands;

use App\Enums\JenisPerangkat;
use App\Enums\Peran;
use App\Models\Lokasi;
use App\Models\Pengguna;
use App\Services\PenggunaService;
use App\Services\PerangkatService;
use Database\Seeders\KategoriSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Pemasangan awal server: gudang pusat, akun owner pertama, dan kode daftar untuk perangkat Manajemen pertama. */
class Pasang extends Command
{
    protected $signature = 'tani99:pasang
        {--owner= : Nama owner}
        {--pin= : PIN owner 6 digit (kosongkan agar dibuat acak)}
        {--pusat-kode=PST : Kode gudang pusat}
        {--pusat-nama=Gudang Pusat : Nama gudang pusat}';

    protected $description = 'Pemasangan awal: gudang pusat, owner pertama, kode daftar perangkat Manajemen';

    public function handle(PenggunaService $pengguna, PerangkatService $perangkat): int
    {
        if (! config('tani99.pin_pepper')) {
            $this->error('PIN_PEPPER belum diisi di .env. Jalankan: php artisan tani99:pepper');

            return self::FAILURE;
        }

        DB::transaction(function () use ($pengguna, $perangkat) {
            (new KategoriSeeder)->run();

            $pusat = Lokasi::pusat() ?? Lokasi::create(['kode' => strtoupper($this->option('pusat-kode')), 'nama' => $this->option('pusat-nama'), 'jenis' => 'pusat']);
            $this->info("Gudang pusat: {$pusat->nama} ({$pusat->kode})");

            $owner = Pengguna::where('peran', 'owner')->first();
            if ($owner) {
                $this->info("Owner sudah ada: {$owner->nama}. PIN tidak diubah.");
            } else {
                $nama = $this->option('owner') ?: $this->ask('Nama owner');
                $owner = $pengguna->buat($nama, Peran::Owner, null, $this->option('pin') ?: null);
                $this->info("Owner dibuat: {$owner->nama}");
                $this->warn("PIN owner: {$owner->pinPolos}  (catat sekarang, tidak ditampilkan lagi)");
            }

            [, $kode] = $perangkat->buat('Manajemen owner', JenisPerangkat::Manajemen, null, $owner);
            $this->newLine();
            $this->warn("Kode daftar perangkat Manajemen: {$kode}  (berlaku ".config('tani99.kode_daftar_menit').' menit)');
            $this->line('Buka aplikasi Tani 99 Manajemen, isi alamat server dan kode di atas, lalu masuk dengan PIN owner.');
        });

        return self::SUCCESS;
    }
}
