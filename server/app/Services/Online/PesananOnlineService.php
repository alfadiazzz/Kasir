<?php

namespace App\Services\Online;

use App\Exceptions\AturanBisnisException;
use App\Models\BatchStok;
use App\Models\Lokasi;
use App\Models\PesananOnline;
use App\Models\Produk;
use App\Services\Gudang\JatahCabangService;
use App\Services\PengaturanService;
use App\Services\Penomoran;
use App\Services\StokService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pesanan Toko Online dari dibuat sampai selesai atau batal. Stoknya selalu stok pusat (K-801). */
class PesananOnlineService
{
    /** Status yang masih boleh dibatalkan staf; stoknya kembali. */
    public const BISA_BATAL = ['menunggu_bayar', 'diperiksa', 'diproses', 'dikirim'];

    public function __construct(
        private KatalogOnlineService $katalog, private JatahCabangService $jatah, private StokService $stok,
        private Penomoran $nomor, private PengaturanService $pengaturan,
    ) {}

    public function ongkir(string $pengiriman): int
    {
        return (int) $this->pengaturan->get("online_ongkir_$pengiriman");
    }

    /**
     * @param  array{nama: string, hp: string, alamat: string, kecamatan: string, kabupaten: string, kode_pos: string, catatan?: ?string, pengiriman: string, metode: string}  $data
     * @param  array<int, int>  $isi  satuan_produk_id → jumlah
     * @param  int  $totalDilihat  total di layar pembeli; kalau harga sudah berubah, pesanan ditolak
     */
    public function buat(array $data, array $isi, int $totalDilihat, string $kunci): PesananOnline
    {
        $this->batalkanYangHabis(); // stok pesanan yang lewat batas kembali dulu
        $pusat = Lokasi::pusat() ?? throw new AturanBisnisException('Toko belum siap menerima pesanan.');
        $tanggal = today();
        $this->nomor->siapkan($pusat->id, 'pesanan_online', $tanggal); // di luar transaksi (K-318)

        return DB::transaction(function () use ($data, $isi, $totalDilihat, $kunci, $pusat, $tanggal) {
            $this->jatah->kunci(); // harus perintah pertama (K-705)
            if ($lama = PesananOnline::where('kunci_kirim', $kunci)->first()) {
                return $lama;
            }
            // Urut produk supaya dua pesanan mengunci batch dengan urutan yang sama.
            $baris = Keranjang::susun($isi, $this->katalog->daftar(segar: true))->sortBy('barang.id');
            if ($baris->count() !== count($isi) || $baris->isEmpty()) {
                throw new AturanBisnisException('Ada barang yang sudah tidak dijual. Periksa lagi keranjangmu.');
            }
            if ($kurang = $baris->firstWhere('kurang')) {
                throw new AturanBisnisException("Stok {$kurang->barang->nama} tidak cukup. Kurangi jumlahnya di keranjang.");
            }
            $subtotal = $baris->sum('subtotal');
            $ongkir = $this->ongkir($data['pengiriman']);
            if ($subtotal + $ongkir !== $totalDilihat) {
                throw new AturanBisnisException('Harga atau ongkos kirim baru saja berubah. Periksa totalnya, lalu buat pesanan lagi.', 409);
            }

            $transfer = $data['metode'] === 'transfer';
            $p = PesananOnline::create($data + [
                'nomor' => sprintf('T99-%s-%04d', $tanggal->format('ymd'), $this->nomor->berikut($pusat->id, 'pesanan_online', $tanggal)),
                'token' => Str::random(40), 'kunci_kirim' => $kunci, 'lokasi_id' => $pusat->id,
                'subtotal' => $subtotal, 'ongkir' => $ongkir, 'total' => $subtotal + $ongkir,
                'status' => $transfer ? 'menunggu_bayar' : 'diproses', 'batas_bayar' => $transfer ? $this->batasBaru() : null,
            ]);
            $produk = Produk::with('satuanDasar')->findMany($baris->pluck('barang.id'))->keyBy('id');
            foreach ($baris as $b) {
                $pb = $p->baris()->create([
                    'produk_id' => $b->barang->id, 'satuan_produk_id' => $b->satuan->id, 'nama_produk' => $b->barang->nama, 'nama_satuan' => $b->satuan->nama,
                    'jumlah' => $b->jumlah, 'jumlah_dasar' => $b->dasar, 'harga_satuan' => $b->satuan->harga, 'subtotal' => $b->subtotal,
                    'hpp_dasar' => $produk[$b->barang->id]->hpp_rata,
                ]);
                foreach ($this->stok->kurangiFefo($produk[$b->barang->id], $pusat->id, $b->dasar, 'penjualan', $p, sisaHari: $this->katalog->sisaEdHari()) as $ambil) {
                    $pb->batch()->create(['batch_id' => $ambil['batch']->id, 'jumlah_dasar' => $ambil['jumlah']]);
                }
            }

            return $p;
        }, 3);
    }

    public function kirimBukti(PesananOnline $p, UploadedFile $foto): PesananOnline
    {
        $alamat = $foto->store('bukti-pesanan', 'local') ?: throw new AturanBisnisException('Foto gagal disimpan. Coba lagi.');
        try {
            return $this->ubah($p, ['menunggu_bayar'], ['status' => 'diperiksa', 'bukti' => $alamat, 'bukti_dikirim_pada' => now(), 'bukti_ditolak' => null]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($alamat);
            throw $e;
        }
    }

    /** Dari menunggu_bayar juga boleh: pembeli kadang mengirim buktinya lewat WhatsApp. */
    public function terimaPembayaran(PesananOnline $p): PesananOnline
    {
        return $this->ubah($p, ['menunggu_bayar', 'diperiksa'], ['status' => 'diproses', 'dibayar_pada' => now(), 'bukti_ditolak' => null]);
    }

    public function tolakBukti(PesananOnline $p, string $alasan): PesananOnline
    {
        return $this->ubah($p, ['diperiksa'], ['status' => 'menunggu_bayar', 'bukti_ditolak' => $alasan, 'batas_bayar' => $this->batasBaru()]);
    }

    public function kirim(PesananOnline $p, ?string $resi): PesananOnline
    {
        return $this->ubah($p, ['diproses'], ['status' => 'dikirim', 'resi' => $resi, 'dikirim_pada' => now()]);
    }

    public function selesai(PesananOnline $p): PesananOnline
    {
        return $this->ubah($p, ['dikirim'], ['status' => 'selesai', 'selesai_pada' => now()] + ($p->cod() ? ['dibayar_pada' => now()] : []));
    }

    public function batalkan(PesananOnline $p, string $alasan): PesananOnline
    {
        return DB::transaction(function () use ($p, $alasan) {
            $p = $this->ubah($p, self::BISA_BATAL, ['status' => 'batal', 'dibatalkan_pada' => now(), 'alasan_batal' => $alasan]);
            $this->kembalikanStok($p);

            return $p;
        }, 3);
    }

    /** Pesanan yang lewat batas bayar. Dijalankan tiap menit, dan setiap kali pesanan dibuat atau dilihat. */
    public function batalkanYangHabis(): int
    {
        $n = 0;
        foreach (PesananOnline::where('status', 'menunggu_bayar')->where('batas_bayar', '<', now())->pluck('id') as $id) {
            $n += DB::transaction(function () use ($id) {
                $p = PesananOnline::lockForUpdate()->find($id);
                if ($p->status !== 'menunggu_bayar' || ! $p->batas_bayar->isPast()) {
                    return 0; // buktinya baru saja masuk
                }
                $p->update(['status' => 'batal', 'dibatalkan_pada' => now()]);
                $this->kembalikanStok($p);

                return 1;
            }, 3);
        }

        return $n;
    }

    private function batasBaru(): Carbon
    {
        return now()->addHours(max(1, (int) $this->pengaturan->get('online_batas_bayar_jam')));
    }

    /** @param  list<string>  $dari  status yang boleh diubah */
    private function ubah(PesananOnline $p, array $dari, array $isi): PesananOnline
    {
        return DB::transaction(function () use ($p, $dari, $isi) {
            $p = PesananOnline::lockForUpdate()->findOrFail($p->id);
            if (! in_array($p->status, $dari, true)) {
                throw new AturanBisnisException('Pesanan ini sudah berubah menjadi "'.PesananOnline::STATUS[$p->status][0].'". Periksa lagi sebelum melanjutkan.', 409);
            }
            $p->update($isi);

            return $p;
        });
    }

    private function kembalikanStok(PesananOnline $p): void
    {
        foreach ($p->baris()->with('batch', 'produk')->orderBy('produk_id')->get() as $b) {
            foreach ($b->batch as $ambil) {
                $batch = BatchStok::findOrFail($ambil->batch_id);
                $this->stok->tambah($b->produk, $p->lokasi_id, (string) $ambil->jumlah_dasar, $batch->tgl_kedaluwarsa?->toDateString(), 'void', $p, $batch->kondisi);
            }
        }
    }
}
