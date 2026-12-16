<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\HargaCabang;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Support\Pin;
use Database\Seeders\DemoSeeder;
use Tests\TestCase;

class SeederDanPasangTest extends TestCase
{
    public function test_demo_seeder_lengkap_dan_aman_dijalankan_ulang(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertSame(1, Lokasi::where('jenis', 'pusat')->count());
        $this->assertSame(5, Lokasi::where('jenis', 'cabang')->count());
        $this->assertSame(14, Pengguna::count());
        $this->assertTrue(Pengguna::where('pin_kunci', Pin::kunci(DemoSeeder::PIN_OWNER))->sole()->adalahOwner());
        $this->assertGreaterThan(0, BatchStok::whereNotNull('tgl_kedaluwarsa')->where('tgl_kedaluwarsa', '<', today())->count(), 'ada batch kedaluwarsa');
        $this->assertGreaterThan(0, BatchStok::whereNull('tgl_kedaluwarsa')->count(), 'ada barang tanpa ED');
        // Setiap batch punya mutasi stok_awal (tidak ada stok tanpa jejak)
        $this->assertSame(BatchStok::count(), MutasiStok::distinct('batch_id')->count('batch_id'));
        $this->assertSame(2, HargaCabang::count());
        $this->assertSame(1, Persetujuan::where('status', 'menunggu')->count());

        $mutasi = MutasiStok::count();
        $this->seed(DemoSeeder::class);
        $this->assertSame($mutasi, MutasiStok::count());
        $this->assertSame(14, Pengguna::count());
    }

    public function test_perintah_pasang_membuat_pusat_owner_dan_kode_perangkat(): void
    {
        $this->artisan('tani99:pasang', ['--owner' => 'Pak Owner', '--pin' => '583920'])
            ->expectsOutputToContain('PIN owner: 583920')
            ->expectsOutputToContain('Kode daftar perangkat Manajemen:')
            ->assertSuccessful();
        $this->assertNotNull(Lokasi::pusat());
        $this->assertSame('Pak Owner', Pengguna::where('peran', 'owner')->sole()->nama);
        $this->assertSame(1, Perangkat::where('jenis', 'manajemen')->whereNull('terdaftar_pada')->count());

        // Dijalankan ulang: owner tidak digandakan, kode perangkat baru dibuat.
        $this->artisan('tani99:pasang')->expectsOutputToContain('Owner sudah ada')->assertSuccessful();
        $this->assertSame(1, Pengguna::where('peran', 'owner')->count());
    }
}
