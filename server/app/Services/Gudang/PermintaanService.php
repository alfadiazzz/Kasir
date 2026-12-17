<?php

namespace App\Services\Gudang;

use App\Exceptions\AturanBisnisException;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\PermintaanBarang;
use App\Models\SatuanProduk;
use App\Models\SuratJalan;
use App\Support\Jumlah;
use Illuminate\Support\Facades\DB;

/** Minta barang dari cabang (B5a). Diproses pusat/Admin menjadi draf surat jalan, atau ditolak. */
class PermintaanService
{
    public function __construct(private SuratJalanService $suratJalan) {}

    public function buat(Pengguna $staf, array $in): PermintaanBarang
    {
        return DB::transaction(function () use ($staf, $in) {
            $p = PermintaanBarang::create(['status' => 'menunggu', 'lokasi_id' => $staf->lokasi_id, 'dibuat_oleh' => $staf->id, 'catatan' => $in['catatan'] ?? null]);
            foreach ($in['baris'] as $b) {
                $s = SatuanProduk::find($b['satuan_produk_id']) ?? throw new AturanBisnisException('Satuan produk tidak ditemukan.');
                $jumlah = Jumlah::bulat($b['jumlah']);
                if (! Jumlah::positif($jumlah)) {
                    throw new AturanBisnisException('Jumlah harus lebih dari 0.');
                }
                $p->baris()->create(['produk_id' => $s->produk_id, 'satuan_produk_id' => $s->id, 'jumlah' => $jumlah]);
            }
            LogAktivitas::catat('permintaan_barang.dibuat', $p, null, ['baris' => count($in['baris'])]);

            return $p;
        });
    }

    public function proses(PermintaanBarang $p, Pengguna $oleh): SuratJalan
    {
        $this->suratJalan->siapkanNomor(); // di luar transaksi (K-318); buatDraf di bawah berjalan di dalam transaksi ini

        return DB::transaction(function () use ($p, $oleh) {
            $p = PermintaanBarang::lockForUpdate()->findOrFail($p->id);
            $this->pastikanMenunggu($p);
            $sj = $this->suratJalan->buatDraf($oleh, [
                'tujuan_lokasi_id' => $p->lokasi_id, 'catatan' => $p->catatan,
                'baris' => $p->baris->map(fn ($b) => ['satuan_produk_id' => $b->satuan_produk_id, 'jumlah' => (string) $b->jumlah])->all(),
            ], $p);
            $p->update(['status' => 'diproses', 'diproses_oleh' => $oleh->id]);

            return $sj;
        });
    }

    public function tolak(PermintaanBarang $p, Pengguna $oleh, ?string $alasan): PermintaanBarang
    {
        return DB::transaction(function () use ($p, $oleh, $alasan) {
            $p = PermintaanBarang::lockForUpdate()->findOrFail($p->id);
            $this->pastikanMenunggu($p);
            $p->update(['status' => 'ditolak', 'diproses_oleh' => $oleh->id, 'alasan_tolak' => $alasan]);
            LogAktivitas::catat('permintaan_barang.ditolak', $p, null, ['alasan' => $alasan]);

            return $p;
        });
    }

    private function pastikanMenunggu(PermintaanBarang $p): void
    {
        if ($p->status !== 'menunggu') {
            throw new AturanBisnisException("Permintaan ini sudah {$p->status}.");
        }
    }
}
