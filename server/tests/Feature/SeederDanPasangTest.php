<?php

namespace Tests\Feature;

use App\Models\BatchStok;
use App\Models\Bon;
use App\Models\HargaCabang;
use App\Models\Lokasi;
use App\Models\MutasiStok;
use App\Models\Opname;
use App\Models\Pelanggan;
use App\Models\Pelunasan;
use App\Models\Pembayaran;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\PermintaanBarang;
use App\Models\Persetujuan;
use App\Models\PoinRiwayat;
use App\Models\Rekening;
use App\Models\Retur;
use App\Models\SesiKas;
use App\Models\StokMinimum;
use App\Models\Supplier;
use App\Models\SuratJalan;
use App\Models\Transaksi;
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
        $this->assertSame(1, Persetujuan::where('status', 'menunggu')->where('jenis', 'harga_cabang')->count());

        // Tahap 2: pelanggan, rekening, kas kemarin yang sudah ditutup, transaksi, dan satu void
        $this->assertSame(20, Pelanggan::count());
        $this->assertEqualsCanonicalizing(['eceran', 'langganan', 'grosir'], Pelanggan::distinct()->pluck('tingkat')->all());
        $this->assertGreaterThan(0, Pelanggan::whereNull('no_hp')->count());
        $this->assertSame(2, Rekening::count());
        $this->assertSame(5, SesiKas::where('status', 'tutup')->whereDate('tanggal', today()->subDay())->count());
        $this->assertSame(1, SesiKas::whereRaw('ABS(selisih) > 10000')->count(), 'tepat satu kas selisih di atas ambang');
        $this->assertEqualsCanonicalizing(['tunai', 'transfer'], Pembayaran::distinct()->pluck('metode')->all());
        $this->assertTrue(Transaksi::where('status', 'batal')->exists());
        $this->assertSame(1, MutasiStok::where('jenis', 'void')->distinct('referensi_id')->count('referensi_id'));
        $this->assertSame(0, SesiKas::where('status', 'buka')->count(), 'kas hari ini belum dibuka');

        // Tahap 3: supplier, 2 surat jalan dalam perjalanan ke Ngawi, 1 permintaan, stok minimum
        $this->assertSame(3, Supplier::count());
        $this->assertSame(2, SuratJalan::where('status', 'dikirim')->count());
        $this->assertSame(1, PermintaanBarang::where('status', 'menunggu')->count());
        $this->assertSame(3, StokMinimum::count());

        // Tahap 4: bon (satu > 60 hari), pelunasan, retur, izin bon menunggu
        $this->assertSame(3, Bon::count());
        $this->assertTrue(Bon::where('status', 'belum_lunas')->where('created_at', '<', now()->subDays(60))->exists());
        $this->assertSame(1, Pelunasan::count());
        $this->assertSame('selesai', Retur::sole()->status);
        $this->assertSame(1, Persetujuan::where('status', 'menunggu')->where('jenis', 'bon_lewat_batas')->count());
        $this->assertGreaterThan(0, Pelanggan::where('saldo_poin', '>', 0)->count());
        $this->assertSame((int) PoinRiwayat::sum('perubahan'), (int) Pelanggan::sum('saldo_poin'));

        // Tahap 5: setiap cabang punya omzet kemarin, lusa, dan hari yang sama minggu lalu untuk pembanding beranda
        foreach ([1, 2, 7, 8] as $mundur) {
            $this->assertSame(5, Transaksi::where('status', 'selesai')->whereDate('dibuat_pada', today()->subDays($mundur))->distinct()->count('lokasi_id'), "$mundur hari lalu");
        }

        // Tahap 6: satu opname di Madiun menunggu persetujuan, stoknya belum berubah
        $this->assertSame('menunggu', Opname::sole()->status);
        $this->assertSame(2, Persetujuan::where('status', 'menunggu')->where('jenis', 'opname')->sole()->data['berselisih']);
        $this->assertSame(0, MutasiStok::where('jenis', 'opname')->count());

        $mutasi = MutasiStok::count();
        $transaksi = Transaksi::count();
        $this->seed(DemoSeeder::class);
        $this->assertSame($mutasi, MutasiStok::count());
        $this->assertSame($transaksi, Transaksi::count());
        $this->assertSame(20, Pelanggan::count());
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
