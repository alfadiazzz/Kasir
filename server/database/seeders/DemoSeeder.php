<?php

namespace Database\Seeders;

use App\Enums\Peran;
use App\Enums\Tingkat;
use App\Models\Impor;
use App\Models\Kategori;
use App\Models\Lokasi;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Services\KatalogService;
use App\Services\PengajuanHargaService;
use App\Services\StokService;
use App\Support\Barcode;
use App\Support\Konteks;
use App\Support\Pin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data contoh toko tani untuk pengembangan & demo. Nama cabang, orang, dan angka hanyalah contoh.
 * PIN demo tercantum di README. JANGAN dijalankan di server produksi.
 */
class DemoSeeder extends Seeder
{
    public const LOKASI = [
        ['PST', 'Gudang Pusat', 'pusat', 'Jl. Raya Ngawi–Madiun Km 3'],
        ['NGW', 'Cabang Ngawi', 'cabang', 'Jl. Yos Sudarso 12, Ngawi'],
        ['MDN', 'Cabang Madiun', 'cabang', 'Jl. Panglima Sudirman 88, Madiun'],
        ['CRB', 'Cabang Caruban', 'cabang', 'Jl. Raya Caruban 45'],
        ['MSP', 'Cabang Maospati', 'cabang', 'Jl. Raya Maospati 7'],
        ['SNE', 'Cabang Sine', 'cabang', 'Jl. Raya Sine 21'],
    ];

    public const PIN_OWNER = '271828';

    public const PIN_ADMIN = '314159';

    /** PIN staf: 4{n}0{n}0{1|2}, n = urutan lokasi (1 = pusat). */
    public static function pinStaf(int $urutLokasi, int $ke): string
    {
        return "4{$urutLokasi}0{$urutLokasi}0{$ke}";
    }

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di produksi.');
        }
        $this->call(KategoriSeeder::class);

        DB::transaction(function () {
            $lokasi = [];
            foreach (self::LOKASI as [$kode, $nama, $jenis, $alamat]) {
                $lokasi[$kode] = Lokasi::firstOrCreate(['kode' => $kode], ['nama' => $nama, 'jenis' => $jenis, 'alamat' => $alamat, 'telepon' => '0351-'.random_int(700000, 799999)]);
            }

            $owner = $this->akun('Pak Syahrial', Peran::Owner, null, self::PIN_OWNER);
            $this->akun('Bu Wulan', Peran::Admin, null, self::PIN_ADMIN);
            $namaStaf = [['Joko', 'Slamet'], ['Rina', 'Dewi'], ['Andi', 'Sri'], ['Budi', 'Tutik'], ['Agus', 'Lilis'], ['Eko', 'Yanti']];
            $staf = [];
            foreach (array_values($lokasi) as $i => $l) {
                foreach ([1, 2] as $ke) {
                    $staf[$l->kode][] = $this->akun($namaStaf[$i][$ke - 1], Peran::Staf, $l->id, self::pinStaf($i + 1, $ke));
                }
            }

            Konteks::saat()->pengguna = $owner;
            $produk = $this->katalog();
            $this->stokAwal($owner, $lokasi, $produk);
            $this->hargaCabang($owner, $staf, $produk);
        });
    }

    private function akun(string $nama, Peran $peran, ?int $lokasiId, string $pin): Pengguna
    {
        if (Pin::terlaluMudah($pin)) {
            throw new RuntimeException("PIN demo $pin terlalu mudah.");
        }

        return Pengguna::firstOrCreate(['pin_kunci' => Pin::kunci($pin)], ['nama' => $nama, 'peran' => $peran, 'lokasi_id' => $lokasiId, 'pin_diubah_pada' => now()]);
    }

    /** @return array<string, Produk> kode → produk */
    private function katalog(): array
    {
        $k = Kategori::pluck('id', 'nama');
        // [kode, nama, merek, kategori, bahan aktif, curah, punya ED, [[satuan, faktor, eceran, langganan, grosir, barcode?]...]]
        $data = [
            ['DEC100', 'Decis 25 EC 100 ml', 'Bayer', 'Insektisida', 'Deltametrin 25 g/l', false, true, [['botol', 1, 38000, 36500, null, true], ['dus', 40, 1480000, null, 1440000, true]]],
            ['DEC250', 'Decis 25 EC 250 ml', 'Bayer', 'Insektisida', 'Deltametrin 25 g/l', false, true, [['botol', 1, 86000, 84000, 82000, true], ['dus', 24, 2016000, null, null, false]]],
            ['RGT50', 'Regent 50 SC 100 ml', 'BASF', 'Insektisida', 'Fipronil 50 g/l', false, true, [['botol', 1, 52000, 50000, 48500, true], ['dus', 40, 2040000, null, null, false]]],
            ['CRT500', 'Curacron 500 EC 250 ml', 'Syngenta', 'Insektisida', 'Profenofos 500 g/l', false, true, [['botol', 1, 74000, 72000, null, true], ['dus', 24, 1740000, null, null, false]]],
            ['VRT5', 'Virtako 300 SC 50 ml', 'Syngenta', 'Insektisida', 'Klorantraniliprol + tiametoksam', false, true, [['botol', 1, 118000, 115000, 112000, true]]],
            ['FRD2', 'Furadan 3 GR 2 kg', 'FMC', 'Insektisida', 'Karbofuran 3%', false, true, [['bungkus', 1, 48000, 46500, null, true], ['karung', 10, 465000, null, 455000, false]]],
            ['ANT1', 'Antracol 70 WP 1 kg', 'Bayer', 'Fungisida', 'Propineb 70%', false, true, [['bungkus', 1, 128000, 125000, 122000, true], ['dus', 10, 1260000, null, null, false]]],
            ['ANT250', 'Antracol 70 WP 250 g', 'Bayer', 'Fungisida', 'Propineb 70%', false, true, [['bungkus', 1, 36000, 35000, null, true], ['dus', 40, 1400000, null, null, false]]],
            ['SCR100', 'Score 250 EC 100 ml', 'Syngenta', 'Fungisida', 'Difenokonazol 250 g/l', false, true, [['botol', 1, 89000, 87000, 85000, true], ['dus', 40, 3520000, null, null, false]]],
            ['DTH1', 'Dithane M-45 80 WP 1 kg', 'Corteva', 'Fungisida', 'Mankozeb 80%', false, true, [['bungkus', 1, 96000, 94000, null, true]]],
            ['AMS250', 'Amistartop 325 SC 250 ml', 'Syngenta', 'Fungisida', 'Azoksistrobin + difenokonazol', false, true, [['botol', 1, 168000, 164000, 160000, true]]],
            ['GRM1', 'Gramoxone 276 SL 1 L', 'Syngenta', 'Herbisida', 'Parakuat diklorida 276 g/l', false, true, [['botol', 1, 92000, 90000, 88000, true], ['dus', 12, 1080000, null, 1044000, true]]],
            ['RDP1', 'Roundup 486 SL 1 L', 'Bayer', 'Herbisida', 'Isopropilamina glifosat 486 g/l', false, true, [['botol', 1, 98000, 96000, null, true], ['dus', 12, 1150000, null, null, false]]],
            ['SBN400', 'Sidabas 400 SL 400 ml', 'Petrokimia Kayaku', 'Herbisida', '2,4-D dimetil amina', false, true, [['botol', 1, 42000, 41000, null, false]]],
            ['AHN1', 'Ally Plus 77 WP 100 g', 'FMC', 'Herbisida', 'Metsulfuron + klorimuron', false, true, [['bungkus', 1, 58000, 56000, 54000, true]]],
            ['UREA', 'Urea Non-Subsidi', 'Pupuk Indonesia', 'Pupuk', null, true, true, [['kg', 1, 9000, null, 8600, false], ['sak', 50, 425000, 418000, 410000, false]]],
            ['NPK16', 'NPK Mutiara 16-16-16', 'Meroke', 'Pupuk', null, true, true, [['kg', 1, 18500, 18000, null, false], ['sak', 50, 890000, null, 870000, true]]],
            ['ZA', 'ZA (Amonium Sulfat)', 'Petrokimia Gresik', 'Pupuk', null, true, true, [['kg', 1, 6500, null, null, false], ['sak', 50, 310000, null, 300000, false]]],
            ['KCL', 'KCl Mahkota', 'Mahkota', 'Pupuk', null, true, true, [['kg', 1, 14000, null, 13500, false], ['sak', 50, 680000, null, null, false]]],
            ['GDS1', 'Gandasil D 500 g', 'Kalbe', 'Pupuk', null, false, true, [['bungkus', 1, 32000, 31000, null, true], ['dus', 24, 744000, null, null, false]]],
            ['INP32', 'Benih Padi Inpari 32 5 kg', 'BBPadi', 'Benih', null, false, true, [['bungkus', 1, 75000, 72500, 70000, false]]],
            ['BISI18', 'Benih Jagung BISI 18 1 kg', 'BISI', 'Benih', null, false, true, [['bungkus', 1, 92000, 90000, 88000, true], ['dus', 20, 1800000, null, null, false]]],
            ['CBRK', 'Benih Cabai Rawit Dewata 10 g', 'Panah Merah', 'Benih', null, false, true, [['bungkus', 1, 54000, null, null, true]]],
            ['SPR16', 'Sprayer Swan 16 L', 'Swan', 'Alat', null, false, false, [['unit', 1, 365000, 355000, null, true]]],
            ['SPRE16', 'Sprayer Elektrik CBA 16 L', 'CBA', 'Alat', null, false, false, [['unit', 1, 585000, 570000, null, false]]],
            ['CGK', 'Cangkul Baja Cap Buaya', 'Cap Buaya', 'Alat', null, false, false, [['unit', 1, 95000, null, null, false]]],
            ['SRB', 'Sabit Rumput', null, 'Alat', null, false, false, [['unit', 1, 35000, null, null, false]]],
            ['MSKR', 'Masker Kain Penyemprot', null, 'Alat', null, false, false, [['buah', 1, 7500, null, null, false], ['pak', 12, 80000, null, null, false]]],
            ['SRGT', 'Sarung Tangan Karet', null, 'Alat', null, false, false, [['pasang', 1, 15000, null, null, false]]],
            ['NOZ', 'Nozzle Sprayer Kuningan', null, 'Alat', null, false, false, [['buah', 1, 25000, null, null, false]]],
        ];

        $katalog = app(KatalogService::class);
        $hasil = [];
        $urutBarcode = 1000;
        foreach ($data as [$kode, $nama, $merek, $kat, $bahan, $curah, $ed, $satuan]) {
            $hasil[$kode] = Produk::where('kode', $kode)->first() ?? $katalog->buatProduk([
                'kode' => $kode, 'nama' => $nama, 'merek' => $merek, 'kategori_id' => $k[$kat], 'bahan_aktif' => $bahan,
                'status' => 'aktif', 'dijual_curah' => $curah, 'punya_kedaluwarsa' => $ed,
                'satuan' => array_map(function ($s) use (&$urutBarcode) {
                    [$n, $f, $e, $l, $g, $bc] = $s;
                    // Barcode contoh berawalan 899 (Indonesia) dengan digit cek yang sah.
                    $dasar = '899'.str_pad((string) ($urutBarcode++), 9, '0', STR_PAD_LEFT);

                    return ['nama' => $n, 'faktor' => $f, 'adalah_dasar' => $f === 1, 'harga_eceran' => $e, 'harga_langganan' => $l, 'harga_grosir' => $g,
                        'barcode' => $bc ? $dasar.Barcode::digitCek($dasar) : null];
                }, $satuan),
            ]);
        }

        // Satu produk draft dari gudang (belum ada harga) dan satu nonaktif.
        if (! Produk::where('kode', 'DRAFT1')->exists()) {
            $katalog->buatProduk(['kode' => 'DRAFT1', 'nama' => 'Pupuk Organik Cair (baru datang)', 'kategori_id' => $k['Pupuk'], 'status' => 'draft',
                'satuan' => [['nama' => 'botol', 'faktor' => 1, 'adalah_dasar' => true]]]);
            $katalog->buatProduk(['kode' => 'LAMA1', 'nama' => 'Insektisida Lama (tidak dijual lagi)', 'kategori_id' => $k['Insektisida'], 'status' => 'nonaktif',
                'satuan' => [['nama' => 'botol', 'faktor' => 1, 'adalah_dasar' => true, 'harga_eceran' => 30000]]]);
        }

        return $hasil;
    }

    private function stokAwal(Pengguna $owner, array $lokasi, array $produk): void
    {
        if (Impor::where('nama_file', 'seeder-demo')->exists()) {
            return;
        }
        $dok = Impor::create(['jenis' => 'stok_awal', 'nama_file' => 'seeder-demo', 'status' => 'diterapkan', 'pengguna_id' => $owner->id, 'diterapkan_pada' => now(), 'ringkasan' => ['catatan' => 'Data contoh DemoSeeder']]);
        $stok = app(StokService::class);
        mt_srand(99); // angka stabil setiap kali seeder dijalankan
        $hari = fn (int $n) => Carbon::today()->addDays($n)->toDateString();

        foreach ($lokasi as $kode => $l) {
            $kali = $l->adalahPusat() ? 6 : 1;
            foreach ($produk as $p) {
                $dasar = $p->satuanDasar;
                if (! $p->punya_kedaluwarsa) {
                    $stok->tambah($p, $l->id, (string) (mt_rand(2, 8) * $kali), null, 'stok_awal', $dok);

                    continue;
                }
                $batchEd = [$hari(mt_rand(400, 720)), $hari(mt_rand(120, 360))];
                if (mt_rand(1, 4) === 1) {
                    $batchEd[] = $hari(mt_rand(40, 85));   // hampir ED (< 90 hari)
                }
                if (mt_rand(1, 6) === 1) {
                    $batchEd[] = $hari(mt_rand(5, 25));    // peringatan kasir (< 30 hari)
                }
                foreach ($batchEd as $ed) {
                    $jumlah = $p->dijual_curah ? (mt_rand(40, 300) * $kali).'.5' : (string) (mt_rand(3, 30) * $kali);
                    $stok->tambah($p, $l->id, $jumlah, $ed, 'stok_awal', $dok);
                }
            }
        }
        // Satu batch yang sudah kedaluwarsa di Ngawi (tidak bisa dijual).
        $stok->tambah($produk['DEC100'], $lokasi['NGW']->id, '4', $hari(-10), 'stok_awal', $dok, 'baik', 'Contoh batch kedaluwarsa');

        // HPP awal kira-kira 82% harga eceran per satuan dasar.
        foreach ($produk as $p) {
            $p->update(['hpp_rata' => (string) round($p->satuanDasar->harga_eceran * 0.82, 4)]);
        }
    }

    private function hargaCabang(Pengguna $owner, array $staf, array $produk): void
    {
        if (\App\Models\Persetujuan::exists()) {
            return;
        }
        $layanan = app(PengajuanHargaService::class);
        $k = Konteks::saat();

        // 1) Harga cabang permanen di Ngawi
        $k->pengguna = $staf['NGW'][0];
        $p = $layanan->ajukan($staf['NGW'][0], $produk['DEC100']->satuanDasar, Tingkat::Eceran, 36000, 'Toko sebelah jual Rp36.000', null);
        $k->pengguna = $owner;
        $layanan->setujui($owner, $p, 'Oke, ikuti pasar.');

        // 2) Harga cabang sementara di Caruban, habis 3 hari lagi
        $k->pengguna = $staf['CRB'][0];
        $p = $layanan->ajukan($staf['CRB'][0], $produk['GRM1']->satuanDasar, Tingkat::Eceran, 89000, 'Promo musim tanam', Carbon::today()->addDays(3)->toDateString());
        $k->pengguna = $owner;
        $layanan->setujui($owner, $p, null);

        // 3) Pengajuan yang masih menunggu dari Madiun
        $k->pengguna = $staf['MDN'][0];
        $layanan->ajukan($staf['MDN'][0], $produk['RGT50']->satuanDasar, Tingkat::Langganan, 48000, 'Pelanggan tetap minta harga lebih murah', null);
        $k->pengguna = $owner;
    }
}
