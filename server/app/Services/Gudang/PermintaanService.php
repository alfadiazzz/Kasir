<?php

namespace App\Services\Gudang;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\PermintaanBarang;
use App\Models\SatuanProduk;
use App\Models\SuratJalan;
use App\Services\StokService;
use App\Support\Jumlah;
use Illuminate\Support\Facades\DB;

/**
 * Minta barang dari cabang: menunggu → disetujui (Toko Pusat atau Admin) → diproses (gudang, jadi draf surat jalan) → selesai.
 * Selama Toko Pusat belum aktif, permintaan langsung disetujui dan gudang yang menolaknya bila perlu.
 */
class PermintaanService
{
    public function __construct(private SuratJalanService $suratJalan, private JatahCabangService $jatah, private StokService $stok) {}

    public function buat(Pengguna $staf, array $in): PermintaanBarang
    {
        return DB::transaction(function () use ($staf, $in) {
            $this->jatah->kunci();
            $langsung = ! $this->tokoPusatAktif();
            $p = PermintaanBarang::create([
                'status' => $langsung ? 'disetujui' : 'menunggu', 'lokasi_id' => $staf->lokasi_id, 'dibuat_oleh' => $staf->id, 'catatan' => $in['catatan'] ?? null,
            ]);
            foreach ($in['baris'] as $b) {
                $s = SatuanProduk::find($b['satuan_produk_id']) ?? throw new AturanBisnisException('Satuan produk tidak ditemukan.');
                $jumlah = Jumlah::bulat($b['jumlah']);
                if (! Jumlah::positif($jumlah)) {
                    throw new AturanBisnisException('Jumlah harus lebih dari 0.');
                }
                $p->baris()->create(['produk_id' => $s->produk_id, 'satuan_produk_id' => $s->id, 'jumlah' => $jumlah, 'jumlah_disetujui' => $langsung ? $jumlah : null]);
            }
            LogAktivitas::catat('permintaan_barang.dibuat', $p, null, ['baris' => count($in['baris'])]);

            return $p;
        });
    }

    /**
     * Stok tidak berubah; yang bertambah hanya jatah cabang.
     *
     * @param  list<array{id: int, jumlah: string}>  $baris  semua baris permintaan, 0 = tidak diberikan
     */
    public function setujui(PermintaanBarang $p, Pengguna $oleh, ?Perangkat $perangkat, array $baris): PermintaanBarang
    {
        $this->pastikanBolehMemutuskan($oleh, $perangkat);

        return DB::transaction(function () use ($p, $oleh, $baris) {
            $this->jatah->kunci();
            $p = $this->kunciStatus($p, 'menunggu');
            $jumlah = collect($baris)->mapWithKeys(fn ($b) => [(int) $b['id'] => Jumlah::bulat($b['jumlah'])]);
            if ($jumlah->keys()->sort()->values()->all() !== $p->baris->pluck('id')->sort()->values()->all()) {
                throw new AturanBisnisException('Isi jumlah untuk semua barang di permintaan ini. Isi 0 kalau tidak diberikan.');
            }
            if (! $jumlah->contains(fn ($j) => Jumlah::positif($j))) {
                throw new AturanBisnisException('Semua jumlah masih 0. Kalau tidak ada yang diberikan, tolak permintaannya.');
            }
            foreach ($p->baris as $b) {
                $b->update(['jumlah_disetujui' => $jumlah[$b->id]]);
            }
            $p->update(['status' => 'disetujui', 'diputuskan_oleh' => $oleh->id, 'diputuskan_pada' => now()]);
            LogAktivitas::catat('permintaan_barang.disetujui', $p, null, [
                'baris' => $p->baris->map(fn ($b) => ['produk_id' => $b->produk_id, 'diminta' => (string) $b->jumlah, 'disetujui' => (string) $b->jumlah_disetujui])->all(),
            ]);

            return $p;
        });
    }

    public function tolak(PermintaanBarang $p, Pengguna $oleh, ?Perangkat $perangkat, string $alasan): PermintaanBarang
    {
        $this->pastikanBolehMemutuskan($oleh, $perangkat);

        return DB::transaction(function () use ($p, $oleh, $alasan) {
            $p = $this->kunciStatus($p, ...($this->tokoPusatAktif() ? ['menunggu'] : ['menunggu', 'disetujui']));
            $p->baris()->update(['jumlah_disetujui' => null]);
            $p->update(['status' => 'ditolak', 'diputuskan_oleh' => $oleh->id, 'diputuskan_pada' => now(), 'alasan_tolak' => $alasan]);
            LogAktivitas::catat('permintaan_barang.ditolak', $p, null, ['alasan' => $alasan]);

            return $p;
        });
    }

    public function proses(PermintaanBarang $p, Pengguna $oleh, ?Perangkat $perangkat): SuratJalan
    {
        if ($oleh->adalahStaf() && $perangkat?->jenis !== JenisPerangkat::Gudang) {
            throw new AturanBisnisException('Surat jalan dibuat dari PDA gudang pusat.', 403);
        }
        $this->suratJalan->siapkanNomor(); // di luar transaksi (K-318); buatDraf di bawah berjalan di dalam transaksi ini

        return DB::transaction(function () use ($p, $oleh) {
            $this->jatah->kunci();
            $p = $this->kunciStatus($p, 'disetujui');
            $sj = $this->suratJalan->buatDraf($oleh, [
                'tujuan_lokasi_id' => $p->lokasi_id, 'catatan' => $p->catatan,
                'baris' => $p->baris->filter(fn ($b) => Jumlah::positif((string) $b->jumlah_disetujui))
                    ->map(fn ($b) => ['satuan_produk_id' => $b->satuan_produk_id, 'jumlah' => (string) $b->jumlah_disetujui])->values()->all(),
            ], $p);
            $p->update(['status' => 'diproses', 'diproses_oleh' => $oleh->id]);

            return $sj;
        });
    }

    /** Gudang tidak bisa memenuhi, atau Toko Pusat menarik persetujuannya: diputuskan ulang, dan jatahnya lepas. */
    public function kembalikan(PermintaanBarang $p, Pengguna $oleh, string $catatan): PermintaanBarang
    {
        return DB::transaction(function () use ($p, $oleh, $catatan) {
            if (! $this->tokoPusatAktif()) {
                throw new AturanBisnisException('Toko Pusat belum aktif. Tolak permintaan ini kalau tidak bisa dipenuhi.');
            }
            $p = $this->kunciStatus($p, 'disetujui');
            $p->baris()->update(['jumlah_disetujui' => null]);
            $p->update(['status' => 'menunggu', 'diputuskan_oleh' => null, 'diputuskan_pada' => null, 'catatan_gudang' => $catatan]);
            LogAktivitas::catat('permintaan_barang.dikembalikan', $p, null, ['oleh' => $oleh->id, 'catatan' => $catatan]);

            return $p;
        });
    }

    /**
     * Bahan memutuskan, per baris dalam satuan dasar: stok di cabang peminta dan sisa pusat di luar jatah cabang lain.
     *
     * @return array<int, array{stok_cabang: string, sisa_pusat: string}> id baris → angka
     */
    public function pertimbangan(PermintaanBarang $p, Pengguna $oleh, ?Perangkat $perangkat): array
    {
        $this->pastikanBolehMemutuskan($oleh, $perangkat);
        $pusat = Lokasi::pusat();
        $jatah = $this->jatah->perProduk();

        return $p->baris->mapWithKeys(fn ($b) => [$b->id => [
            'stok_cabang' => $this->stok->tersedia($b->produk, $p->lokasi_id),
            'sisa_pusat' => Jumlah::kurang($this->stok->tersedia($b->produk, $pusat->id), $jatah[$b->produk_id] ?? '0'),
        ]])->all();
    }

    private function tokoPusatAktif(): bool
    {
        return (bool) Lokasi::pusat()?->melayani_penjualan;
    }

    /** Staf pusat memutuskan dari komputer Kasir Toko Pusat, bukan dari PDA gudang (B3). */
    private function pastikanBolehMemutuskan(Pengguna $oleh, ?Perangkat $perangkat): void
    {
        if ($oleh->adalahStaf() && $this->tokoPusatAktif() && $perangkat?->jenis !== JenisPerangkat::Kasir) {
            throw new AturanBisnisException('Permintaan cabang disetujui dari komputer Kasir Toko Pusat atau oleh Admin.', 403);
        }
    }

    private function kunciStatus(PermintaanBarang $p, string ...$boleh): PermintaanBarang
    {
        $p = PermintaanBarang::with('baris')->lockForUpdate()->findOrFail($p->id);
        if (! in_array($p->status, $boleh, true)) {
            throw new AturanBisnisException($p->status === 'menunggu' ? 'Permintaan ini belum disetujui Toko Pusat.' : "Permintaan ini sudah {$p->status}.");
        }

        return $p;
    }
}
