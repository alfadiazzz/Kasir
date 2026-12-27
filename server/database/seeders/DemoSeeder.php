<?php

namespace Database\Seeders;

use App\Enums\JenisPerangkat;
use App\Enums\Peran;
use App\Enums\Tingkat;
use App\Models\BatchStok;
use App\Models\Bon;
use App\Models\Impor;
use App\Models\Kategori;
use App\Models\Lokasi;
use App\Models\Opname;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\Produk;
use App\Models\Rekening;
use App\Models\SesiKas;
use App\Models\StokMinimum;
use App\Models\Supplier;
use App\Services\Bon\BonService;
use App\Services\Bon\PelunasanService;
use App\Services\Gudang\OpnameService;
use App\Services\Gudang\PermintaanService;
use App\Services\Gudang\SuratJalanService;
use App\Services\HargaService;
use App\Services\KasService;
use App\Services\KatalogService;
use App\Services\OtorisasiService;
use App\Services\PelangganService;
use App\Services\PengajuanHargaService;
use App\Services\Retur\ReturService;
use App\Services\StokService;
use App\Services\TransaksiService;
use App\Support\Barcode;
use App\Support\Jumlah;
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
            $pelanggan = $this->pelanggan($owner);
            $this->rekening();
            $baru = SesiKas::doesntExist();
            $this->kasKemarin($lokasi, $staf, $produk, $pelanggan);
            $this->gudang($lokasi, $staf, $produk);
            $this->bonDanRetur($lokasi, $staf, $produk, $pelanggan);
            if ($baru) {
                $this->penjualanPembanding($lokasi, $staf, $produk);
            }
            $this->opname($lokasi['MDN'], $staf['MDN'][0], $produk);
            Konteks::saat()->pengguna = $owner;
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
        if (Persetujuan::exists()) {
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

    /** @return list<Pelanggan> ±20 pelanggan tiga tingkat, sebagian tanpa nomor HP. */
    private function pelanggan(Pengguna $owner): array
    {
        if (Pelanggan::exists()) {
            return Pelanggan::orderBy('id')->get()->all();
        }
        $layanan = app(PelangganService::class);
        $owner = $owner->fresh(); // atribut `aktif` (default DB) baru ada setelah dimuat ulang; dicek Gate
        Konteks::saat()->pengguna = $owner;
        // [nama, no HP, tingkat, alamat]
        $data = [
            ['Pak Slamet', '081234500001', 'langganan', 'Desa Kedunggalar'], ['Bu Katmi', '081234500002', 'langganan', 'Desa Paron'],
            ['Pak Darmo', '081234500003', 'langganan', 'Desa Karangjati'], ['Pak Sugeng', '085234500004', 'langganan', 'Desa Widodaren'],
            ['Pak Harto', null, 'langganan', 'Desa Ngrambe'], ['Bu Painem', '081234500006', 'langganan', 'Desa Sine'],
            ['Kios Tani Makmur', '082134500007', 'grosir', 'Pasar Ngawi'], ['Kios Subur Jaya', '082134500008', 'grosir', 'Pasar Madiun'],
            ['Toko Sari Tani', '082134500009', 'grosir', 'Caruban'], ['UD Maju Bersama', '082134500010', 'grosir', 'Maospati'],
            ['Pak Warno', '081234500011', 'eceran', null], ['Bu Tumini', null, 'eceran', 'Desa Geneng'],
            ['Pak Mulyadi', '081234500013', 'eceran', null], ['Pak Joko Santoso', null, 'eceran', 'Desa Mantingan'],
            ['Bu Sumarni', '081234500015', 'eceran', null], ['Pak Rohmat', '085234500016', 'eceran', 'Desa Pangkur'],
            ['Pak Basuki', null, 'eceran', null], ['Bu Lestari', '081234500018', 'eceran', 'Desa Jogorogo'],
            ['Pak Kasno', '081234500019', 'eceran', null], ['Pak Tarjo', null, 'eceran', 'Desa Karanganyar'],
        ];
        $hasil = [];
        foreach ($data as [$nama, $hp, $tingkat, $alamat]) {
            $hasil[] = $layanan->buat($owner, ['nama' => $nama, 'no_hp' => $hp, 'alamat' => $alamat, 'tingkat' => $tingkat]);
        }

        return $hasil;
    }

    private function rekening(): void
    {
        if (Rekening::exists()) {
            return;
        }
        Rekening::create(['bank' => 'BCA', 'nomor' => '0123456789', 'atas_nama' => 'Toko Tani 99', 'urutan' => 1]);
        Rekening::create(['bank' => 'BRI', 'nomor' => '009876543210', 'atas_nama' => 'Toko Tani 99', 'urutan' => 2]);
    }

    /**
     * Kas kemarin yang sudah ditutup di Ngawi (selisih kecil, rincian pecahan) dan Madiun (selisih besar),
     * dengan transaksi tunai/transfer/campuran dan satu void. Lewat layanan yang sama dengan aplikasi.
     */
    private function kasKemarin(array $lokasi, array $staf, array $produk, array $pelanggan): void
    {
        if (SesiKas::exists()) {
            return;
        }
        $kas = app(KasService::class);
        $transaksi = app(TransaksiService::class);
        $harga = app(HargaService::class);
        $rek = Rekening::orderBy('urutan')->get();
        $k = Konteks::saat();
        $langganan = collect($pelanggan)->firstWhere('tingkat', 'langganan');
        $grosir = collect($pelanggan)->firstWhere('tingkat', 'grosir');

        $baris = function (string $kode, string $jumlah, int $lokasiId, ?Pelanggan $p, int $urutSatuan = 0) use ($produk, $harga) {
            $satuan = $produk[$kode]->satuan[$urutSatuan];

            return ['satuan_produk_id' => $satuan->id, 'jumlah' => $jumlah,
                'harga_satuan' => $harga->efektif($satuan, $lokasiId, Tingkat::from($p?->tingkat ?? 'eceran'))];
        };
        $total = fn (array $b) => (int) array_sum(array_map(fn ($x) => round((float) $x['jumlah'] * $x['harga_satuan']), $b));
        $bulatkan = fn (int $n) => (int) (ceil($n / 5000) * 5000);

        $kemarin = Carbon::yesterday(); // dihitung sekali: Carbon::yesterday() relatif terhadap waktu uji yang sedang diset
        try {
            foreach (['NGW' => ['Kasir 1 Ngawi', 100000, 5000], 'MDN' => ['Kasir 1 Madiun', 150000, -30000]] as $kode => [$namaKasir, $modal, $selisih]) {
                Carbon::setTestNow($kemarin->copy()->setTime(7, 30));
                $l = $lokasi[$kode];
                $kasir = $staf[$kode][0];
                $perangkat = Perangkat::firstOrCreate(['nama' => $namaKasir], ['jenis' => JenisPerangkat::Kasir, 'lokasi_id' => $l->id, 'terdaftar_pada' => now()]);
                $k->pengguna = $kasir;
                $k->perangkat = $perangkat;
                $sesi = $kas->buka($perangkat, $kasir, $modal);

                $kirim = function (array $b, array $bayar, ?Pelanggan $p = null) use ($transaksi, $kasir, $perangkat) {
                    Carbon::setTestNow(now()->addMinutes(random_int(8, 25)));

                    return $transaksi->simpan($kasir, $perangkat, ['pelanggan_id' => $p?->id, 'baris' => $b, 'pembayaran' => $bayar]);
                };

                // tunai, pelanggan Umum
                $b = [$baris('DEC100', '2', $l->id, null), $baris('SRGT', '1', $l->id, null)];
                $kirim($b, [['metode' => 'tunai', 'uang_diterima' => $bulatkan($total($b))]]);
                // transfer penuh, pelanggan langganan
                $b = [$baris('GRM1', '1', $l->id, $langganan), $baris('GDS1', '2', $l->id, $langganan)];
                $kirim($b, [['metode' => 'transfer', 'jumlah' => $total($b), 'rekening_id' => $rek[0]->id, 'dikonfirmasi' => true, 'referensi' => 'TRF-'.$kode.'-001']], $langganan);
                // campuran, pelanggan grosir, barang curah
                $b = [$baris('UREA', '12.5', $l->id, $grosir), $baris('NPK16', '5', $l->id, $grosir)];
                $t = $total($b);
                $kirim($b, [
                    ['metode' => 'transfer', 'jumlah' => 100000, 'rekening_id' => $rek[1]->id, 'dikonfirmasi' => true],
                    ['metode' => 'tunai', 'uang_diterima' => $bulatkan($t - 100000)],
                ], $grosir);
                // satu transaksi yang dibatalkan (void) dengan PIN admin
                if ($kode === 'NGW') {
                    $b = [$baris('SPR16', '1', $l->id, null)];
                    $salah = $kirim($b, [['metode' => 'tunai', 'uang_diterima' => $bulatkan($total($b))]]);
                    [, $token] = app(OtorisasiService::class)->beri($perangkat, self::PIN_ADMIN, 'batalkan_transaksi', (string) $salah->id);
                    $transaksi->batalkan($salah, $kasir, $perangkat, $token, 'Pelanggan batal beli');
                }

                // tutup kas: hitung uang yang seharusnya, lalu "dihitung" kasir dengan selisih contoh
                Carbon::setTestNow($kemarin->copy()->setTime(20, 0));
                $dihitung = $kas->ringkasan($sesi)['uang_seharusnya'] + $selisih;
                if ($kode === 'NGW') {
                    $sisa = $dihitung;
                    $rincian = [];
                    foreach ([100000, 50000, 20000, 10000, 5000, 2000, 1000] as $pecahan) {
                        $rincian[(string) $pecahan] = intdiv($sisa, $pecahan);
                        $sisa %= $pecahan;
                    }
                    $rincian['koin'] = $sisa;
                    $kas->tutup($sesi, $kasir, $rincian, null, 'Selisih kecil, uang receh');
                } else {
                    $kas->tutup($sesi, $kasir, null, $dihitung, 'Selisih besar: uang kembalian salah hitung');
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Tahap 4: batas bon pelanggan langganan/grosir, bon di Ngawi (satu berumur 65 hari) dan Madiun, satu pelunasan
     * di Madiun untuk bon Ngawi, satu retur di Ngawi, dan satu permintaan izin bon yang menunggu owner.
     */
    private function bonDanRetur(array $lokasi, array $staf, array $produk, array $pelanggan): void
    {
        if (Bon::exists()) {
            return;
        }
        foreach ($pelanggan as $p) {
            $p->update(['batas_bon' => match ($p->tingkat) {
                'langganan' => 2000000, 'grosir' => 5000000, default => 0
            }]);
        }
        $kas = app(KasService::class);
        $transaksi = app(TransaksiService::class);
        $harga = app(HargaService::class);
        $k = Konteks::saat();
        $cari = fn (string $nama) => collect($pelanggan)->firstWhere('nama', $nama)->fresh();
        $slamet = $cari('Pak Slamet');
        $kios = $cari('Kios Tani Makmur');
        $katmi = $cari('Bu Katmi');
        $baris = function (string $kode, string $jumlah, int $lokasiId, Pelanggan $p) use ($produk, $harga) {
            $satuan = $produk[$kode]->satuan[0];

            return ['satuan_produk_id' => $satuan->id, 'jumlah' => $jumlah, 'harga_satuan' => $harga->efektif($satuan, $lokasiId, Tingkat::from($p->tingkat))];
        };
        // Satu hari kerja di satu kasir: buka kas, jalankan $isi, tutup kas tanpa selisih.
        $hariIni = Carbon::today(); // sekali: Carbon::today() ikut setTestNow yang sedang aktif
        $hari = function (int $mundur, string $kode, callable $isi) use ($kas, $k, $lokasi, $staf, $hariIni) {
            $tgl = $hariIni->copy()->subDays($mundur);
            Carbon::setTestNow($tgl->copy()->setTime(8, 0));
            $kasir = $staf[$kode][0];
            $perangkat = Perangkat::where('jenis', JenisPerangkat::Kasir)->where('lokasi_id', $lokasi[$kode]->id)->firstOrFail();
            $k->pengguna = $kasir;
            $k->perangkat = $perangkat;
            $sesi = $kas->buka($perangkat, $kasir, 100000);
            Carbon::setTestNow($tgl->copy()->setTime(10, 15));
            $isi($kasir, $perangkat);
            Carbon::setTestNow($tgl->copy()->setTime(20, 0));
            $kas->tutup($sesi, $kasir, null, $kas->ringkasan($sesi)['uang_seharusnya'], null);
        };

        try {
            $hari(65, 'NGW', function ($kasir, $perangkat) use ($transaksi, $baris, $slamet, $kios) {
                $l = $perangkat->lokasi_id;
                $transaksi->simpan($kasir, $perangkat, ['pelanggan_id' => $slamet->id, 'bon' => true, 'pembayaran' => [['metode' => 'tunai', 'uang_diterima' => 100000]],
                    'baris' => [$baris('GRM1', '4', $l, $slamet), $baris('NPK16', '10', $l, $slamet)]]);
                $transaksi->simpan($kasir, $perangkat, ['pelanggan_id' => $kios->id, 'bon' => true, 'pembayaran' => [],
                    'baris' => [$baris('DEC100', '12', $l, $kios)]]);
            });
            $hari(10, 'MDN', function ($kasir, $perangkat) use ($transaksi, $baris, $katmi, $slamet) {
                $transaksi->simpan($kasir, $perangkat, ['pelanggan_id' => $katmi->id, 'bon' => true, 'pembayaran' => [['metode' => 'tunai', 'uang_diterima' => 50000]],
                    'baris' => [$baris('GRM1', '3', $perangkat->lokasi_id, $katmi)]]);
                // Pak Slamet melunasi sebagian bon Ngawi-nya di Madiun
                app(PelunasanService::class)->buat($kasir, $perangkat, ['pelanggan_id' => $slamet->id, 'jumlah' => 150000, 'metode' => 'tunai', 'uang_diterima' => 150000]);
            });
            $hari(3, 'NGW', function ($kasir, $perangkat) use ($transaksi, $baris, $slamet) {
                $t = $transaksi->simpan($kasir, $perangkat, ['pelanggan_id' => $slamet->id, 'pembayaran' => [['metode' => 'tunai', 'uang_diterima' => 200000]],
                    'baris' => [$baris('DEC100', '3', $perangkat->lokasi_id, $slamet)]]);
                Carbon::setTestNow(now()->addHours(3));
                app(ReturService::class)->ajukan($kasir, $perangkat, ['transaksi_id' => $t->id, 'tersegel' => true, 'alasan' => 'Kelebihan beli',
                    'baris' => [['transaksi_baris_id' => $t->baris()->first()->id, 'jumlah' => '1', 'kondisi' => 'baik']]]);
            });
            // Menunggu owner: Pak Warno (eceran, batas Rp0) ingin bon Rp250.000 di Ngawi.
            Carbon::setTestNow();
            $perangkat = Perangkat::where('jenis', JenisPerangkat::Kasir)->where('lokasi_id', $lokasi['NGW']->id)->firstOrFail();
            $k->perangkat = $perangkat;
            app(BonService::class)->mintaIzin($staf['NGW'][0], $perangkat, $cari('Pak Warno'), 250000);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Tahap 5: penjualan tunai di semua cabang 1, 2, 7, dan 8 hari lalu, supaya beranda "Hari ini" dan "Kemarin"
     * punya pembanding kemarin dan minggu lalu. Kas yang sudah dibuat di hari itu tidak disentuh.
     */
    private function penjualanPembanding(array $lokasi, array $staf, array $produk): void
    {
        $kas = app(KasService::class);
        $transaksi = app(TransaksiService::class);
        $harga = app(HargaService::class);
        $stok = app(StokService::class);
        $k = Konteks::saat();
        $hariIni = Carbon::today();
        try {
            foreach ([8, 7, 2, 1] as $mundur) {
                foreach (array_slice(array_keys($lokasi), 1) as $urut => $kode) {
                    $l = $lokasi[$kode];
                    $kasir = $staf[$kode][0];
                    $perangkat = Perangkat::firstOrCreate(['nama' => 'Kasir 1 '.str_replace('Cabang ', '', $l->nama)], ['jenis' => JenisPerangkat::Kasir, 'lokasi_id' => $l->id, 'terdaftar_pada' => now()]);
                    Carbon::setTestNow($hariIni->copy()->subDays($mundur)->setTime(7, 30));
                    if (SesiKas::where('perangkat_id', $perangkat->id)->whereDate('tanggal', today())->exists()) {
                        continue;
                    }
                    $k->pengguna = $kasir;
                    $k->perangkat = $perangkat;
                    $sesi = $kas->buka($perangkat, $kasir, 100000);
                    foreach (['GRM1', 'ANT1', 'NPK16', 'SCR100', 'RDP1'] as $i => $kp) {
                        $jumlah = (string) (1 + ($mundur + $urut + $i) % 3);
                        if (Jumlah::banding($stok->tersedia($produk[$kp], $l->id), $jumlah) < 0) {
                            continue; // stok contoh acak; lewati daripada gagal
                        }
                        Carbon::setTestNow($hariIni->copy()->subDays($mundur)->setTime(8 + $i * 2, 10 * $urut));
                        $satuan = $produk[$kp]->satuan[0];
                        $h = $harga->efektif($satuan, $l->id, Tingkat::Eceran);
                        $transaksi->simpan($kasir, $perangkat, ['pelanggan_id' => null, 'pembayaran' => [['metode' => 'tunai', 'uang_diterima' => $h * (int) $jumlah]],
                            'baris' => [['satuan_produk_id' => $satuan->id, 'jumlah' => $jumlah, 'harga_satuan' => $h]]]);
                    }
                    Carbon::setTestNow($hariIni->copy()->subDays($mundur)->setTime(20, 0));
                    $kas->tutup($sesi, $kasir, null, $kas->ringkasan($sesi)['uang_seharusnya'], null);
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Tahap 3: supplier, 2 surat jalan dalam perjalanan ke Ngawi, 1 permintaan barang, stok minimum. */
    /** Opname "Barang pilihan" di Madiun: 4 barang dihitung, 2 berselisih, menunggu persetujuan pusat. */
    private function opname(Lokasi $mdn, Pengguna $staf, array $produk): void
    {
        if (Opname::exists()) {
            return;
        }
        $pda = Perangkat::firstOrCreate(['nama' => 'PDA Madiun'], ['jenis' => JenisPerangkat::Gudang, 'lokasi_id' => $mdn->id, 'terdaftar_pada' => now()]);
        $k = Konteks::saat();
        $k->pengguna = $staf;
        $k->perangkat = $pda;
        $layanan = app(OpnameService::class);
        $stok = app(StokService::class);
        $barang = array_slice(array_values(array_filter($produk, fn (Produk $p) => Jumlah::banding($stok->tersedia($p, $mdn->id), '5') >= 0)), 0, 4);
        $o = $layanan->mulai($staf, $pda, 'pilihan', null);
        foreach ($barang as $i => $p) {
            $batch = BatchStok::where('lokasi_id', $mdn->id)->where('produk_id', $p->id)->where('jumlah', '>', 0)->orderBy('ed_kunci')->get();
            $isi = $batch->groupBy('ed_kunci')->map(fn ($b) => ['tgl_kedaluwarsa' => $b[0]->tgl_kedaluwarsa?->toDateString()] + $b->pluck('jumlah', 'kondisi')->map(fn ($j) => (string) $j)->all())->values()->all();
            $kondisi = $batch[0]->kondisi;
            $isi[0][$kondisi] = match ($i) {
                0 => Jumlah::kurang($isi[0][$kondisi], '1'),
                1 => Jumlah::tambah($isi[0][$kondisi], '2'),
                default => $isi[0][$kondisi],
            };
            $layanan->hitung($o, $staf, $pda, $p, $layanan->barang($o, $p)['penanda'], 'baru', $isi);
        }
        $layanan->tutup($o, $staf, $pda);
        $beda = $o->hitungan()->where('selisih', '!=', 0)->get();
        $layanan->alasan($o, $staf, $pda, $beda->map(fn ($h) => ['id' => $h->id, 'alasan' => $h->selisih < 0 ? 'hilang' : 'salah_hitung'])->all());
        $layanan->kirim($o, $staf, $pda);
        $k->perangkat = null;
    }

    private function gudang(array $lokasi, array $staf, array $produk): void
    {
        if (Supplier::exists()) {
            return;
        }
        foreach (['PT Agro Makmur Sentosa', 'CV Tani Jaya Abadi', 'PT Pupuk Sriwijaya (distributor)'] as $nama) {
            Supplier::create(['nama' => $nama, 'telepon' => '031-'.random_int(5000000, 5999999)]);
        }
        $pst = $lokasi['PST'];
        $ngw = $lokasi['NGW'];
        $k = Konteks::saat();
        $stok = app(StokService::class);
        $adaDiPusat = array_values(array_filter($produk, fn (Produk $p) => Jumlah::banding($stok->tersedia($p, $pst->id), '10') >= 0));

        $pdaPusat = Perangkat::firstOrCreate(['nama' => 'PDA Gudang Pusat'], ['jenis' => JenisPerangkat::Gudang, 'lokasi_id' => $pst->id, 'terdaftar_pada' => now()]);
        $stafPusat = $staf['PST'][0];
        $k->pengguna = $stafPusat;
        $k->perangkat = $pdaPusat;
        $sj = app(SuratJalanService::class);
        foreach ([[0, 1], [2, 3, 4]] as $urut) {
            $baris = array_map(fn ($i) => ['satuan_produk_id' => $adaDiPusat[$i]->satuanDasar->id, 'jumlah' => '5'], $urut);
            $draf = $sj->buatDraf($stafPusat, ['tujuan_lokasi_id' => $ngw->id]);
            $sj->kirim($draf, $stafPusat, $pdaPusat, $baris);
        }

        // Toko Pusat aktif, jadi permintaan Ngawi di bawah menunggu persetujuan di Kasir Toko Pusat.
        $pst->update(['melayani_penjualan' => true, 'nama_toko' => 'Toko Pusat']);
        $k->pengguna = $staf['NGW'][0];
        $k->perangkat = null;
        app(PermintaanService::class)->buat($staf['NGW'][0], [
            'catatan' => 'Stok menipis menjelang musim tanam',
            'baris' => [['satuan_produk_id' => $adaDiPusat[5]->satuanDasar->id, 'jumlah' => '10']],
        ]);
        foreach (array_slice($adaDiPusat, 0, 3) as $p) {
            StokMinimum::create(['produk_id' => $p->id, 'lokasi_id' => $ngw->id, 'jumlah_dasar' => '1000']);
        }
    }
}
