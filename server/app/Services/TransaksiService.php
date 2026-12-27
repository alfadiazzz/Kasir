<?php

namespace App\Services;

use App\Enums\Tingkat;
use App\Exceptions\AturanBisnisException;
use App\Models\BatchStok;
use App\Models\Bon;
use App\Models\LogAktivitas;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Produk;
use App\Models\Rekening;
use App\Models\Retur;
use App\Models\SatuanProduk;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Models\TransaksiBaris;
use App\Services\Bon\BonService;
use App\Services\Bon\PoinService;
use App\Services\Gudang\JatahCabangService;
use App\Support\Jumlah;
use App\Support\KunciKirim;
use App\Support\Rupiah;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan penjualan (rencana C6): harga dan stok ditentukan server, semua dalam satu transaksi database.
 * Harga dari aplikasi hanya tampilan; kalau berbeda → 409 berisi harga terbaru.
 */
class TransaksiService
{
    public function __construct(
        private HargaService $harga, private StokService $stok, private Penomoran $nomor, private OtorisasiService $otorisasi,
        private KasService $kas, private BonService $bon, private PoinService $poin, private PengaturanService $pengaturan,
        private JatahCabangService $jatah,
    ) {}

    /**
     * Bon (Tahap 4): kalau `bon` true, pembayaran boleh kurang dari total (DP) dan sisanya menjadi satu baris bon.
     * Lewat batas bon perlu `persetujuan_id` (izin Owner dari HP) atau `token` PIN Owner.
     *
     * @param  array{pelanggan_id?: ?int, baris: list<array>, pembayaran: list<array>, bon?: bool, persetujuan_id?: ?int, token?: ?string}  $in
     */
    public function simpan(Pengguna $kasir, Perangkat $perangkat, array $in, ?KunciKirim $kunci = null): Transaksi
    {
        $tanggal = today();
        $this->nomor->siapkan($perangkat->lokasi_id, 'transaksi', $tanggal); // di luar transaksi (K-318)

        $diPusat = $perangkat->lokasi->adalahPusat(); // dibaca di luar transaksi: di dalam, kunci jatah harus yang pertama

        // 3 percobaan: bila MySQL tetap memilih transaksi ini sebagai korban deadlock, seluruhnya diulang dari awal.
        return DB::transaction(function () use ($kasir, $perangkat, $in, $tanggal, $kunci, $diPusat) {
            if ($diPusat) {
                $this->jatah->kunci(); // jatah cabang tidak boleh disetujui di sela pemeriksaan stok di bawah
            }
            if ($lama = $kunci?->cari(Transaksi::class, $perangkat->id)) {
                return $lama;
            }
            $sesi = $this->kas->sesiTerbuka($perangkat);
            $pelanggan = $this->pelanggan($in['pelanggan_id'] ?? null);
            $pakaiBon = ! empty($in['bon']);
            if ($pakaiBon && $pelanggan === null) {
                throw new AturanBisnisException('Bon hanya untuk pelanggan terdaftar, bukan Umum.');
            }
            $tingkat = Tingkat::from($pelanggan?->tingkat ?? 'eceran');
            $lokasiId = $perangkat->lokasi_id;

            $baris = $this->siapkanBaris($in['baris'], $lokasiId, $tingkat);
            $this->cekStok($baris, $lokasiId, $diPusat ? $this->jatah->perProduk() : []);
            $total = array_sum(array_column($baris, 'subtotal'));
            $bayar = $pakaiBon ? $this->hitungDp($in['pembayaran'], $total) : $this->hitungPembayaran($in['pembayaran'], $total);
            $bon = $total - $bayar['dibayar'];
            $izin = ['persetujuan_id' => null, 'diizinkan_oleh' => null];
            if ($pakaiBon) {
                $pelanggan = Pelanggan::lockForUpdate()->findOrFail($pelanggan->id); // dua cabang tidak bisa sama-sama lewat batas
                $izin = $this->bon->izinkan($pelanggan, $bon, $perangkat, $in['persetujuan_id'] ?? null, $in['token'] ?? null);
            } else {
                $bon = 0;
            }

            $urut = $this->nomor->berikut($lokasiId, 'transaksi', $tanggal);
            $kode = $perangkat->lokasi->kode;
            $t = Transaksi::create([
                'nomor' => sprintf('T99-%s-%s-%03d', $kode, $tanggal->format('ymd'), $urut),
                'lokasi_id' => $lokasiId, 'perangkat_id' => $perangkat->id, 'sesi_kas_id' => $sesi->id, 'kasir_id' => $kasir->id,
                'pelanggan_id' => $pelanggan?->id, 'tingkat' => $tingkat->value, 'jumlah_item' => count($baris),
                'total' => $total, 'dibayar' => $bayar['dibayar'], 'kembalian' => $bayar['kembalian'], 'status' => 'selesai',
                'bon' => $bon, 'poin_tarif' => $pelanggan ? (int) $this->pengaturan->get('poin_per_rupiah') : null,
                'dibuat_pada' => now(),
            ] + ($kunci?->kolom() ?? []));

            foreach ($baris as $b) {
                $tb = TransaksiBaris::create([
                    'transaksi_id' => $t->id, 'produk_id' => $b['produk']->id, 'satuan_produk_id' => $b['satuan']->id,
                    'nama_produk' => $b['produk']->nama, 'nama_satuan' => $b['satuan']->nama, 'jumlah' => $b['jumlah'],
                    'faktor' => $b['satuan']->faktor, 'jumlah_dasar' => $b['dasar'], 'harga_satuan' => $b['harga'],
                    'sumber_harga' => $b['sumber'], 'subtotal' => $b['subtotal'], 'hpp_dasar' => $b['produk']->hpp_rata,
                ]);
                foreach ($this->stok->kurangiFefo($b['produk'], $lokasiId, $b['dasar'], 'penjualan', $t) as $ambil) {
                    $tb->batch()->create(['batch_id' => $ambil['batch']->id, 'jumlah_dasar' => $ambil['jumlah']]);
                }
            }
            foreach ($bayar['baris'] as $p) {
                $t->pembayaran()->create($p);
            }
            if ($bon > 0) {
                Bon::create(['transaksi_id' => $t->id, 'pelanggan_id' => $pelanggan->id, 'lokasi_id' => $lokasiId, 'jumlah' => $bon, 'status' => 'belum_lunas'] + $izin);
            }
            $this->poin->hitungUlang($t, 'transaksi', $t->id, $kasir->id);

            return $t->refresh();
        }, 3);
    }

    /**
     * Void: hanya di hari yang sama dan selama kas transaksinya masih terbuka (B2), dengan token PIN Owner/Admin.
     * Stok kembali ke batch yang sama.
     */
    public function batalkan(Transaksi $transaksi, Pengguna $kasir, Perangkat $perangkat, ?string $token, string $alasan): Transaksi
    {
        return DB::transaction(function () use ($transaksi, $kasir, $perangkat, $token, $alasan) {
            $t = Transaksi::lockForUpdate()->findOrFail($transaksi->id);
            if ($t->status === 'batal') {
                throw new AturanBisnisException('Transaksi ini sudah dibatalkan.');
            }
            if (! $t->dibuat_pada->isSameDay(now())) {
                throw new AturanBisnisException('Transaksi hanya bisa dibatalkan di hari yang sama.');
            }
            if (SesiKas::lockForUpdate()->findOrFail($t->sesi_kas_id)->status !== 'buka') {
                throw new AturanBisnisException('Kas transaksi ini sudah ditutup. Koreksi lewat retur (Tahap 4).');
            }
            if (Retur::where('transaksi_id', $t->id)->whereIn('status', ['menunggu', 'disetujui', 'selesai'])->exists()) {
                throw new AturanBisnisException('Transaksi ini punya retur. Batalkan returnya dulu.');
            }
            $bon = Bon::where('transaksi_id', $t->id)->lockForUpdate()->first();
            if ($bon && (int) $bon->terbayar > 0) {
                throw new AturanBisnisException('Bon transaksi ini sudah ada pelunasannya. Batalkan pelunasannya dulu.');
            }
            $izin = $this->otorisasi->pakai($perangkat, $token, 'batalkan_transaksi', (string) $t->id);

            foreach ($t->baris()->with('batch', 'produk')->get() as $baris) {
                foreach ($baris->batch as $ambil) {
                    $batch = BatchStok::findOrFail($ambil->batch_id);
                    $this->stok->tambah($baris->produk, $t->lokasi_id, $ambil->jumlah_dasar, $batch->tgl_kedaluwarsa?->toDateString(), 'void', $t, $batch->kondisi);
                }
            }
            $t->update([
                'status' => 'batal', 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $kasir->id,
                'diotorisasi_oleh' => $izin->pengguna_id, 'alasan_batal' => $alasan,
            ]);
            $bon?->update(['status' => 'batal']);
            $this->poin->hitungUlang($t, 'void', $t->id, $kasir->id);
            LogAktivitas::catat('transaksi.dibatalkan', $t, null, ['dibatalkan_oleh' => $kasir->id, 'diotorisasi_oleh' => $izin->pengguna_id, 'alasan' => $alasan]);

            return $t;
        });
    }

    private function pelanggan(?int $id): ?Pelanggan
    {
        if ($id === null) {
            return null; // Umum
        }
        $p = Pelanggan::find($id) ?? throw new AturanBisnisException('Pelanggan tidak ditemukan.');
        if (! $p->aktif) {
            throw new AturanBisnisException('Pelanggan ini sudah tidak aktif.');
        }

        return $p;
    }

    /** @return list<array{produk: Produk, satuan: SatuanProduk, jumlah: string, dasar: string, harga: int, sumber: string, subtotal: int}> */
    private function siapkanBaris(array $masuk, int $lokasiId, Tingkat $tingkat): array
    {
        $hasil = [];
        $beda = [];
        foreach ($masuk as $m) {
            $satuan = SatuanProduk::with('produk.satuanDasar')->find($m['satuan_produk_id']) ?? throw new AturanBisnisException('Satuan produk tidak ditemukan.');
            $produk = $satuan->produk;
            $rincian = $this->harga->rincian($satuan, $lokasiId, $tingkat);
            if ($rincian['harga'] === null) {
                throw new AturanBisnisException("{$produk->nama} ({$satuan->nama}) belum punya harga jual.");
            }
            $jumlah = Jumlah::bulat($m['jumlah']);
            if (! Jumlah::positif($jumlah)) {
                throw new AturanBisnisException('Jumlah harus lebih dari 0.');
            }
            if (! $produk->dijual_curah && ! BigDecimal::of($jumlah)->remainder('1')->isZero()) {
                throw new AturanBisnisException("{$produk->nama} tidak dijual curah, jumlah harus bilangan bulat.");
            }
            if ((int) $m['harga_satuan'] !== $rincian['harga']) {
                $beda[] = ['satuan_produk_id' => $satuan->id, 'harga_satuan' => $rincian['harga'], 'sumber_harga' => $rincian['sumber']];
            }
            $hasil[] = [
                'produk' => $produk, 'satuan' => $satuan, 'jumlah' => $jumlah, 'dasar' => Jumlah::keDasar($jumlah, $satuan->faktor),
                'harga' => $rincian['harga'], 'sumber' => $rincian['sumber'],
                'subtotal' => BigDecimal::of($jumlah)->multipliedBy($rincian['harga'])->toScale(0, RoundingMode::HalfUp)->toInt(),
            ];
        }
        if ($beda) {
            throw new AturanBisnisException('Harga berubah. Keranjang diperbarui, periksa lagi sebelum membayar.', 409, ['harga' => $beda]);
        }

        return $hasil;
    }

    /**
     * Semua produk dicek bersama (dua baris produk yang sama dijumlahkan) lalu semua yang kurang disebut sekaligus.
     *
     * @param  array<int, string>  $jatah  jatah cabang per produk di Toko Pusat, tidak boleh dijual
     */
    private function cekStok(array $baris, int $lokasiId, array $jatah): void
    {
        $per = [];
        foreach ($baris as $b) {
            $id = $b['produk']->id;
            $per[$id] ??= ['produk' => $b['produk'], 'diminta' => '0'];
            $per[$id]['diminta'] = Jumlah::tambah($per[$id]['diminta'], $b['dasar']);
        }
        $kurang = [];
        foreach ($per as $x) {
            $ada = $this->stok->tersedia($x['produk'], $lokasiId);
            $untukCabang = $jatah[$x['produk']->id] ?? '0';
            if (Jumlah::positif($untukCabang)) {
                $ada = Jumlah::banding($ada, $untukCabang) > 0 ? Jumlah::kurang($ada, $untukCabang) : Jumlah::bulat('0');
            }
            if (Jumlah::banding($ada, $x['diminta']) < 0) {
                $kurang[] = ['produk' => $x['produk']->nama, 'tersedia' => $ada, 'diminta' => $x['diminta'], 'satuan' => $x['produk']->satuanDasar?->nama ?? '', 'jatah_cabang' => $untukCabang];
            }
        }
        if ($kurang) {
            $pesan = collect($kurang)->map(fn ($k) => (Jumlah::positif($k['jatah_cabang'])
                ? "{$k['produk']} yang bisa dijual tinggal ".Jumlah::teks($k['tersedia']).' '.$k['satuan'].' karena '.Jumlah::teks($k['jatah_cabang']).' sudah disetujui untuk cabang'
                : "Stok {$k['produk']} tinggal ".Jumlah::teks($k['tersedia']).' '.$k['satuan']).', keranjang berisi '.Jumlah::teks($k['diminta']).'.')->implode(' ');
            throw new AturanBisnisException(str_replace('  ', ' ', $pesan), 422, ['kurang' => $kurang]);
        }
    }

    /**
     * Pembayaran di muka untuk bon: transfer + tunai seluruhnya menjadi DP (tanpa kembalian), harus kurang dari total.
     *
     * @return array{dibayar: int, kembalian: int, baris: list<array>}
     */
    private function hitungDp(array $masuk, int $total): array
    {
        $baris = [];
        $tunai = false;
        foreach ($masuk as $p) {
            if ($p['metode'] === 'transfer') {
                $baris[] = $this->transfer($p);
            } else {
                if ($tunai) {
                    throw new AturanBisnisException('Pembayaran tunai hanya boleh satu kali.');
                }
                $tunai = true;
                $uang = (int) ($p['uang_diterima'] ?? 0);
                $baris[] = ['metode' => 'tunai', 'jumlah' => $uang, 'uang_diterima' => $uang];
            }
        }
        $dibayar = array_sum(array_column($baris, 'jumlah'));
        if ($dibayar >= $total) {
            throw new AturanBisnisException('Pembayaran sudah menutup total, tidak perlu bon.');
        }

        return ['dibayar' => $dibayar, 'kembalian' => 0, 'baris' => $baris];
    }

    private function transfer(array $p): array
    {
        if (empty($p['dikonfirmasi'])) {
            throw new AturanBisnisException('Konfirmasi dulu bahwa dana transfer sudah masuk.');
        }
        $rek = Rekening::find($p['rekening_id'] ?? null) ?? throw new AturanBisnisException('Pilih rekening tujuan transfer.');
        if (! $rek->aktif) {
            throw new AturanBisnisException('Rekening tujuan transfer tidak aktif.');
        }

        return ['metode' => 'transfer', 'jumlah' => (int) $p['jumlah'], 'rekening_id' => $rek->id, 'referensi' => $p['referensi'] ?? null, 'dikonfirmasi' => true];
    }

    /**
     * Transfer harus terkonfirmasi dan tidak melebihi total; tunai menutup sisanya; kembalian hanya dari tunai.
     *
     * @return array{dibayar: int, kembalian: int, baris: list<array>}
     */
    private function hitungPembayaran(array $masuk, int $total): array
    {
        $transfer = [];
        $tunai = null;
        foreach ($masuk as $p) {
            if ($p['metode'] === 'transfer') {
                $transfer[] = $this->transfer($p);
            } else {
                if ($tunai !== null) {
                    throw new AturanBisnisException('Pembayaran tunai hanya boleh satu kali.');
                }
                $tunai = (int) ($p['uang_diterima'] ?? 0);
            }
        }
        $sumTransfer = array_sum(array_column($transfer, 'jumlah'));
        if ($sumTransfer > $total) {
            throw new AturanBisnisException('Jumlah transfer melebihi total belanja.');
        }
        $sisa = $total - $sumTransfer;
        if ($tunai === null) {
            if ($sisa > 0) {
                throw new AturanBisnisException('Pembayaran belum menutup total belanja.');
            }

            return ['dibayar' => $sumTransfer, 'kembalian' => 0, 'baris' => $transfer];
        }
        if ($sisa === 0) {
            throw new AturanBisnisException('Pembayaran tunai tidak diperlukan, transfer sudah menutup total.');
        }
        if ($tunai < $sisa) {
            throw new AturanBisnisException('Uang tunai kurang '.Rupiah::teks($sisa - $tunai).'.');
        }

        return [
            'dibayar' => $sumTransfer + $tunai, 'kembalian' => $tunai - $sisa,
            'baris' => array_merge($transfer, [['metode' => 'tunai', 'jumlah' => $sisa, 'uang_diterima' => $tunai]]),
        ];
    }
}
