<?php

namespace App\Services\Gudang;

use App\Exceptions\AturanBisnisException;
use App\Models\LogAktivitas;
use App\Models\Penerimaan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\SatuanProduk;
use App\Models\Supplier;
use App\Services\OtorisasiService;
use App\Services\PengaturanService;
use App\Services\Penomoran;
use App\Services\StokService;
use App\Support\Jumlah;
use App\Support\Pda;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Barang masuk dari supplier di gudang pusat (prd.md §7.10a, rencana B1/B3/C6). */
class PenerimaanService
{
    public function __construct(
        private StokService $stok, private HppService $hpp, private Penomoran $nomor,
        private OtorisasiService $otorisasi, private PengaturanService $pengaturan,
    ) {}

    /**
     * @param  array{supplier_id: int, no_faktur: string, tgl_faktur?: ?string, baris: list<array{satuan_produk_id: int, jumlah: string, tgl_kedaluwarsa?: ?string, harga_beli_satuan?: ?int}>}  $in
     */
    public function simpan(Pengguna $staf, ?Perangkat $perangkat, array $in): Penerimaan
    {
        $lokasiId = $staf->lokasi_id;
        Pda::pastikan($staf, $perangkat, (int) $lokasiId);
        $supplier = Supplier::find($in['supplier_id']) ?? throw new AturanBisnisException('Supplier tidak ditemukan.');
        if (! $supplier->aktif) {
            throw new AturanBisnisException("Supplier {$supplier->nama} sudah tidak aktif.");
        }
        $noFaktur = trim($in['no_faktur']);
        $tanggal = today();
        $this->nomor->siapkan($lokasiId, 'penerimaan', $tanggal); // di luar transaksi (K-318)

        try {
            return DB::transaction(function () use ($staf, $perangkat, $in, $supplier, $noFaktur, $lokasiId, $tanggal) {
                $baris = array_map(fn ($b) => $this->siapkanBaris($b), $in['baris']);
                $p = Penerimaan::create([
                    'nomor' => sprintf('PB-%s-%03d', $tanggal->format('ymd'), $this->nomor->berikut($lokasiId, 'penerimaan', $tanggal)),
                    'lokasi_id' => $lokasiId, 'supplier_id' => $supplier->id, 'no_faktur' => $noFaktur,
                    'tgl_faktur' => $in['tgl_faktur'] ?? null, 'perangkat_id' => $perangkat->id, 'dibuat_oleh' => $staf->id,
                    'status' => 'selesai', 'dibuat_pada' => now(),
                ]);
                foreach ($baris as $b) {
                    if ($b['harga_dasar'] !== null) {
                        $this->hpp->masuk($b['produk'], $b['dasar'], $b['harga_dasar']);
                    }
                    $m = $this->stok->tambah($b['produk'], $lokasiId, $b['dasar'], $b['ed'], 'penerimaan', $p);
                    $p->baris()->create([
                        'produk_id' => $b['produk']->id, 'satuan_produk_id' => $b['satuan']->id, 'jumlah' => $b['jumlah'],
                        'faktor' => $b['satuan']->faktor, 'jumlah_dasar' => $b['dasar'], 'tgl_kedaluwarsa' => $b['ed'],
                        'harga_beli_satuan' => $b['harga'], 'harga_beli_dasar' => $b['harga_dasar'], 'batch_id' => $m->batch_id,
                    ]);
                }
                LogAktivitas::catat('penerimaan.dibuat', $p, null, ['nomor' => $p->nomor, 'supplier_id' => $supplier->id, 'no_faktur' => $noFaktur, 'baris' => count($baris)]);

                return $p;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'faktur_unik')) {
                throw new AturanBisnisException("Faktur {$noFaktur} dari {$supplier->nama} sudah pernah dimasukkan.", 409);
            }
            throw $e;
        }
    }

    /** B3: hari yang sama (pengaturan), batch dari penerimaan ini masih utuh. Staf pusat wajib token PIN Owner/Admin. */
    public function batalkan(Penerimaan $penerimaan, Pengguna $oleh, ?Perangkat $perangkat, ?string $token, string $alasan): Penerimaan
    {
        return DB::transaction(function () use ($penerimaan, $oleh, $perangkat, $token, $alasan) {
            $p = Penerimaan::lockForUpdate()->findOrFail($penerimaan->id);
            if ($p->status === 'batal') {
                throw new AturanBisnisException('Barang masuk ini sudah dibatalkan.');
            }
            $hari = (int) $this->pengaturan->get('penerimaan_batal_hari');
            if ($p->dibuat_pada->copy()->startOfDay()->addDays($hari)->endOfDay()->isPast()) {
                throw new AturanBisnisException($hari === 0
                    ? 'Barang masuk hanya bisa dibatalkan di hari yang sama. Koreksi lewat stok opname.'
                    : "Barang masuk hanya bisa dibatalkan sampai {$hari} hari setelah dibuat. Koreksi lewat stok opname.");
            }
            $pengotorisasi = $oleh->id;
            if ($oleh->adalahStaf()) {
                Pda::pastikan($oleh, $perangkat, $p->lokasi_id);
                $pengotorisasi = $this->otorisasi->pakai($perangkat, $token, 'batalkan_penerimaan', (string) $p->id)->pengguna_id;
            }

            foreach ($p->baris()->with('produk.satuanDasar', 'batch')->get() as $b) {
                if (Jumlah::banding($b->batch->jumlah, $b->jumlah_dasar) < 0) {
                    throw new AturanBisnisException("{$b->produk->nama} dari barang masuk ini sudah terjual atau terkirim, jadi tidak bisa dibatalkan. Koreksi lewat stok opname.");
                }
                $this->stok->kurangiBatch($b->batch_id, (string) $b->jumlah_dasar, 'penerimaan', $p, 'Batal barang masuk');
                if ($b->harga_beli_dasar !== null) {
                    $this->hpp->batal($b->produk, (string) $b->jumlah_dasar, (string) $b->harga_beli_dasar);
                }
            }
            $p->update(['status' => 'batal', 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $oleh->id, 'diotorisasi_oleh' => $pengotorisasi, 'alasan_batal' => $alasan]);
            LogAktivitas::catat('penerimaan.dibatalkan', $p, null, ['dibatalkan_oleh' => $oleh->id, 'diotorisasi_oleh' => $pengotorisasi, 'alasan' => $alasan]);

            return $p;
        });
    }

    private function siapkanBaris(array $m): array
    {
        $satuan = SatuanProduk::with('produk.satuanDasar')->find($m['satuan_produk_id']) ?? throw new AturanBisnisException('Satuan produk tidak ditemukan.');
        $produk = $satuan->produk;
        if ($produk->status === 'nonaktif') {
            throw new AturanBisnisException("{$produk->nama} sudah nonaktif.");
        }
        $jumlah = Jumlah::bulat($m['jumlah']);
        if (! Jumlah::positif($jumlah)) {
            throw new AturanBisnisException("Jumlah {$produk->nama} harus lebih dari 0.");
        }
        $ed = $m['tgl_kedaluwarsa'] ?? null;
        if ($produk->punya_kedaluwarsa) {
            if ($ed === null) {
                throw new AturanBisnisException("{$produk->nama} wajib diisi tanggal kedaluwarsanya.");
            }
            if (Carbon::parse($ed)->lt(today())) {
                throw new AturanBisnisException("Tanggal kedaluwarsa {$produk->nama} sudah lewat. Periksa lagi barangnya.");
            }
        } else {
            $ed = null;
        }
        $harga = isset($m['harga_beli_satuan']) ? (int) $m['harga_beli_satuan'] : null;
        $hargaDasar = $harga === null ? null
            : (string) BigDecimal::of($harga)->dividedBy($satuan->faktor, 4, RoundingMode::HalfUp);

        return [
            'produk' => $produk, 'satuan' => $satuan, 'jumlah' => $jumlah, 'dasar' => Jumlah::keDasar($jumlah, $satuan->faktor),
            'ed' => $ed ? Carbon::parse($ed)->toDateString() : null, 'harga' => $harga, 'harga_dasar' => $hargaDasar,
        ];
    }
}
