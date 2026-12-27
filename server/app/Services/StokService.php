<?php

namespace App\Services;

use App\Exceptions\AturanBisnisException;
use App\Exceptions\StokTidakCukupException;
use App\Models\BatchStok;
use App\Models\MutasiStok;
use App\Models\Produk;
use App\Support\Jumlah;
use App\Support\Konteks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Satu-satunya pintu untuk mengubah stok (prd.md §7.10, aturan proyek):
 * - stok dalam satuan dasar per batch (produk + lokasi + ED + kondisi),
 * - setiap perubahan = satu baris mutasi_stok dengan dokumen rujukan,
 * - stok tidak pernah negatif, baris batch dikunci (SELECT ... FOR UPDATE),
 * - wajib dipanggil di dalam DB::transaction milik pemanggil.
 */
class StokService
{
    /** Level transaksi minimum. Bisa dinaikkan di test. */
    public int $wajibTransaksi = 1;

    /**
     * Tambah stok ke batch (dibuat kalau belum ada).
     *
     * @param  string  $jumlah  dalam satuan dasar, positif
     */
    public function tambah(Produk $produk, int $lokasiId, string $jumlah, ?string $tglKedaluwarsa, string $jenis, Model $referensi, string $kondisi = 'baik', ?string $catatan = null): MutasiStok
    {
        $this->pastikanTransaksi();
        $jumlah = $this->pastikanPositif($jumlah);
        if ($produk->punya_kedaluwarsa && $tglKedaluwarsa === null && $kondisi === 'baik') {
            throw new AturanBisnisException("{$produk->nama} wajib punya tanggal kedaluwarsa.");
        }

        $batch = $this->kunciAtauBuatBatch($produk->id, $lokasiId, $tglKedaluwarsa, $kondisi);
        $saldo = Jumlah::tambah($batch->jumlah, $jumlah);
        $batch->update(['jumlah' => $saldo]);

        return $this->catat($batch, $jenis, $jumlah, $saldo, $referensi, $catatan);
    }

    /**
     * Kurangi stok kondisi baik secara FEFO: ED terdekat dulu, tanpa ED paling akhir,
     * batch yang sudah lewat ED dilewati (ED hari ini masih boleh).
     *
     * @param  int  $sisaHari  masa berlaku yang harus tersisa; batch yang lebih dekat ED-nya dilewati
     * @return list<array{batch: BatchStok, jumlah: string, mutasi: MutasiStok}>
     *
     * @throws StokTidakCukupException
     */
    public function kurangiFefo(Produk $produk, int $lokasiId, string $jumlah, string $jenis, Model $referensi, ?string $catatan = null, int $sisaHari = 0): array
    {
        $this->pastikanTransaksi();
        $sisa = $this->pastikanPositif($jumlah);

        $batch = $this->batchLayakJual($produk->id, $lokasiId, $sisaHari)->lockForUpdate()->get();
        $tersedia = $batch->reduce(fn ($c, $b) => Jumlah::tambah($c, $b->jumlah), '0');
        if (Jumlah::banding($tersedia, $sisa) < 0) {
            $satuan = $produk->satuanDasar?->nama ?? '';
            throw new StokTidakCukupException($produk->nama, $tersedia, $sisa, $satuan);
        }

        $hasil = [];
        foreach ($batch as $b) {
            if (! Jumlah::positif($sisa)) {
                break;
            }
            $ambil = Jumlah::min($b->jumlah, $sisa);
            $saldo = Jumlah::kurang($b->jumlah, $ambil);
            $b->update(['jumlah' => $saldo]);
            $hasil[] = [
                'batch' => $b,
                'jumlah' => $ambil,
                'mutasi' => $this->catat($b, $jenis, Jumlah::negasi($ambil), $saldo, $referensi, $catatan),
            ];
            $sisa = Jumlah::kurang($sisa, $ambil);
        }

        return $hasil;
    }

    /**
     * Kurangi dari satu batch tertentu (mis. membatalkan barang masuk). Ditolak kalau isi batch kurang.
     *
     * @throws StokTidakCukupException
     */
    public function kurangiBatch(int $batchId, string $jumlah, string $jenis, Model $referensi, ?string $catatan = null): MutasiStok
    {
        $this->pastikanTransaksi();
        $jumlah = $this->pastikanPositif($jumlah);
        $b = BatchStok::with('produk.satuanDasar')->lockForUpdate()->findOrFail($batchId);
        if (Jumlah::banding($b->jumlah, $jumlah) < 0) {
            throw new StokTidakCukupException($b->produk->nama, (string) $b->jumlah, $jumlah, $b->produk->satuanDasar?->nama ?? '');
        }
        $saldo = Jumlah::kurang($b->jumlah, $jumlah);
        $b->update(['jumlah' => $saldo]);

        return $this->catat($b, $jenis, Jumlah::negasi($jumlah), $saldo, $referensi, $catatan);
    }

    /** Semua stok produk di semua lokasi (baik + rusak) ditambah yang sedang dalam perjalanan, untuk HPP rata-rata. */
    public function totalSemuaLokasi(int $produkId): string
    {
        $diGudang = (string) (BatchStok::where('produk_id', $produkId)->sum('jumlah') ?: '0');
        $diJalan = (string) (DB::table('surat_jalan_batch')
            ->join('surat_jalan_baris', 'surat_jalan_baris.id', '=', 'surat_jalan_batch.surat_jalan_baris_id')
            ->join('surat_jalan', 'surat_jalan.id', '=', 'surat_jalan_baris.surat_jalan_id')
            ->where('surat_jalan.status', 'dikirim')->where('surat_jalan_baris.produk_id', $produkId)
            ->sum('surat_jalan_batch.jumlah_dasar') ?: '0');

        return Jumlah::tambah(Jumlah::bulat($diGudang), Jumlah::bulat($diJalan));
    }

    /** Stok layak jual (kondisi baik, belum kedaluwarsa) dalam satuan dasar. */
    public function tersedia(Produk $produk, int $lokasiId): string
    {
        return Jumlah::bulat((string) ($this->batchLayakJual($produk->id, $lokasiId)->sum('jumlah') ?: '0'));
    }

    /**
     * Stok layak jual semua produk di satu lokasi, untuk sinkron katalog kasir.
     *
     * @param  int  $sisaHari  masa berlaku yang harus tersisa
     * @return array<int, array{jumlah: string, ed_terdekat: ?string}>
     */
    public function ringkasPerProduk(int $lokasiId, int $sisaHari = 0): array
    {
        $hasil = [];
        $baris = $this->layakJual($lokasiId, $sisaHari)->reorder()->groupBy('produk_id')
            ->selectRaw('produk_id, SUM(jumlah) AS jumlah, MIN(tgl_kedaluwarsa) AS ed')->get();
        foreach ($baris as $b) {
            $hasil[$b->produk_id] = ['jumlah' => Jumlah::bulat((string) $b->jumlah), 'ed_terdekat' => $b->ed];
        }

        return $hasil;
    }

    private function batchLayakJual(int $produkId, int $lokasiId, int $sisaHari = 0)
    {
        return $this->layakJual($lokasiId, $sisaHari)->where('produk_id', $produkId);
    }

    private function layakJual(int $lokasiId, int $sisaHari = 0)
    {
        return BatchStok::where('lokasi_id', $lokasiId)
            ->where('kondisi', 'baik')
            ->where('jumlah', '>', 0)
            ->where(fn ($q) => $q->whereNull('tgl_kedaluwarsa')->orWhere('tgl_kedaluwarsa', '>=', today()->addDays($sisaHari)->toDateString()))
            ->orderBy('ed_kunci')
            ->orderBy('id');
    }

    private function kunciAtauBuatBatch(int $produkId, int $lokasiId, ?string $ed, string $kondisi): BatchStok
    {
        $cari = fn () => BatchStok::where('produk_id', $produkId)->where('lokasi_id', $lokasiId)
            ->where('ed_kunci', $ed ?? '9999-12-31')->where('kondisi', $kondisi)->lockForUpdate()->first();

        if ($b = $cari()) {
            return $b;
        }
        try {
            return DB::transaction(fn () => BatchStok::create([
                'produk_id' => $produkId, 'lokasi_id' => $lokasiId, 'tgl_kedaluwarsa' => $ed, 'kondisi' => $kondisi, 'jumlah' => '0',
            ])->refresh());
        } catch (UniqueConstraintViolationException) {
            // Dibuat bersamaan oleh request lain: ambil dan kunci yang sudah ada.
            return $cari();
        }
    }

    private function catat(BatchStok $b, string $jenis, string $jumlah, string $saldo, Model $referensi, ?string $catatan): MutasiStok
    {
        $k = Konteks::saat();

        return MutasiStok::create([
            'batch_id' => $b->id,
            'produk_id' => $b->produk_id,
            'lokasi_id' => $b->lokasi_id,
            'jenis' => $jenis,
            'jumlah' => $jumlah,
            'saldo_setelah' => $saldo,
            'referensi_type' => $referensi->getMorphClass(),
            'referensi_id' => $referensi->getKey(),
            'pengguna_id' => $k->pengguna?->id,
            'perangkat_id' => $k->perangkat?->id,
            'catatan' => $catatan,
            'dibuat_pada' => now(),
        ]);
    }

    private function pastikanTransaksi(): void
    {
        if (DB::transactionLevel() < $this->wajibTransaksi) {
            throw new LogicException('Perubahan stok wajib di dalam DB::transaction.');
        }
    }

    private function pastikanPositif(string $jumlah): string
    {
        $j = Jumlah::bulat($jumlah);
        if (! Jumlah::positif($j)) {
            throw new AturanBisnisException('Jumlah harus lebih dari 0.');
        }

        return $j;
    }
}
