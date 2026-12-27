<?php

namespace App\Services\Gudang;

use App\Exceptions\AturanBisnisException;
use App\Exceptions\StokTidakCukupException;
use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\Opname;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\PermintaanBarang;
use App\Models\Produk;
use App\Models\SatuanProduk;
use App\Models\SuratJalan;
use App\Models\SuratJalanBaris;
use App\Services\PengaturanService;
use App\Services\Penomoran;
use App\Services\StokService;
use App\Support\Jumlah;
use App\Support\Pda;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Surat jalan dua arah (prd.md §7.10b–c, rencana B2/B4):
 * draf → dikirim (stok asal berkurang FEFO, "dalam perjalanan") → diterima (stok tujuan bertambah sebesar yang datang).
 */
class SuratJalanService
{
    public function __construct(private StokService $stok, private Penomoran $nomor, private PengaturanService $pengaturan, private JatahCabangService $jatah) {}

    /** Baris nomor surat jalan hari itu (selalu atas nama gudang pusat). Panggil di luar DB::transaction (K-318). */
    public function siapkanNomor(?Carbon $tanggal = null): void
    {
        if ($pusat = Lokasi::pusat()) {
            $this->nomor->siapkan($pusat->id, 'surat_jalan', $tanggal ?? today());
        }
    }

    /**
     * Admin/staf pusat: pusat → cabang. Staf cabang: hanya kembali ke pusat dari cabangnya sendiri.
     *
     * @param  array{tujuan_lokasi_id?: ?int, catatan?: ?string, baris?: list<array{satuan_produk_id: int, jumlah: string}>}  $in
     */
    public function buatDraf(Pengguna $oleh, array $in, ?PermintaanBarang $permintaan = null): SuratJalan
    {
        $pusat = Lokasi::pusat() ?? throw new AturanBisnisException('Gudang pusat belum ada.');
        if ($oleh->stafCabang()) {
            [$asal, $tujuan, $arah] = [$oleh->lokasi_id, $pusat->id, 'kembali'];
        } else {
            $tujuan = Lokasi::find($in['tujuan_lokasi_id'] ?? 0);
            if (! $tujuan || $tujuan->jenis !== 'cabang' || ! $tujuan->aktif) {
                throw new AturanBisnisException('Pilih cabang tujuan yang aktif.');
            }
            [$asal, $tujuan, $arah] = [$pusat->id, $tujuan->id, 'kirim'];
        }
        $tanggal = today();
        $this->siapkanNomor($tanggal); // tidak melindungi bila dipanggil dari dalam transaksi lain, lihat PermintaanService::proses

        return DB::transaction(function () use ($oleh, $in, $permintaan, $asal, $tujuan, $arah, $pusat, $tanggal) {
            if ($arah === 'kirim') {
                $this->jatah->kunci(); // draf dari pusat menambah jatah cabang
            }
            $sj = SuratJalan::create([
                'nomor' => sprintf('SJ-%s-%03d', $tanggal->format('ymd'), $this->nomor->berikut($pusat->id, 'surat_jalan', $tanggal)),
                'asal_lokasi_id' => $asal, 'tujuan_lokasi_id' => $tujuan, 'arah' => $arah, 'status' => 'draf', 'ada_selisih' => false,
                'permintaan_id' => $permintaan?->id, 'dibuat_oleh' => $oleh->id, 'catatan' => $in['catatan'] ?? null,
            ]);
            $this->isiRencana($sj, $in['baris'] ?? []);
            LogAktivitas::catat('surat_jalan.dibuat', $sj, null, ['nomor' => $sj->nomor, 'arah' => $arah, 'tujuan_lokasi_id' => $tujuan]);

            return $sj;
        });
    }

    public function ubahDraf(SuratJalan $sj, Pengguna $oleh, array $in): SuratJalan
    {
        return DB::transaction(function () use ($sj, $oleh, $in) {
            if ($sj->arah === 'kirim') {
                $this->jatah->kunci();
            }
            $sj = $this->kunciDraf($sj, $oleh);
            if (array_key_exists('catatan', $in)) {
                $sj->update(['catatan' => $in['catatan']]);
            }
            if (isset($in['baris'])) {
                $sj->baris()->delete();
                $this->isiRencana($sj, $in['baris']);
            }

            return $sj;
        });
    }

    public function batal(SuratJalan $sj, Pengguna $oleh): SuratJalan
    {
        return DB::transaction(function () use ($sj, $oleh) {
            if ($sj->arah === 'kirim') {
                $this->jatah->kunci(); // jumlah yang disetujui bisa lebih besar daripada draf yang sudah dikurangi
            }
            $sj = $this->kunciDraf($sj, $oleh);
            $sj->update(['status' => 'batal']);
            if ($sj->permintaan_id) {
                PermintaanBarang::whereKey($sj->permintaan_id)->update(['status' => 'disetujui']); // tidak perlu disetujui dua kali
            }
            LogAktivitas::catat('surat_jalan.dibatalkan', $sj);

            return $sj;
        });
    }

    /**
     * Staf lokasi asal men-scan barang di PDA. Baris yang dikirim menggantikan rencana draf.
     *
     * @param  list<array{satuan_produk_id: int, jumlah: string}>  $baris
     */
    public function kirim(SuratJalan $sj, Pengguna $staf, ?Perangkat $perangkat, array $baris): SuratJalan
    {
        Pda::pastikan($staf, $perangkat, $sj->asal_lokasi_id);

        return DB::transaction(function () use ($sj, $staf, $baris) {
            $sj = SuratJalan::lockForUpdate()->findOrFail($sj->id);
            if ($sj->status !== 'draf') {
                throw new AturanBisnisException("Surat jalan {$sj->nomor} sudah {$sj->status}.");
            }
            $rencana = $sj->baris()->with('satuan')->get()->keyBy('produk_id');
            $sj->baris()->delete();
            $kurang = [];
            foreach ($this->gabung($baris) as $b) {
                $r = $rencana[$b['produk']->id] ?? null;
                $sjb = $sj->baris()->create([
                    'produk_id' => $b['produk']->id, 'satuan_produk_id' => $b['satuan']->id, 'jumlah_dikirim_dasar' => $b['dasar'],
                    // Rencana ikut satuan yang dikirim.
                    'jumlah_rencana' => $r ? (string) BigDecimal::of(Jumlah::keDasar((string) $r->jumlah_rencana, (string) $r->satuan->faktor))
                        ->dividedBy((string) $b['satuan']->faktor, 3, RoundingMode::HalfUp) : null,
                ]);
                try {
                    foreach ($this->stok->kurangiFefo($b['produk'], $sj->asal_lokasi_id, $b['dasar'], 'kirim', $sj) as $ambil) {
                        $sjb->batch()->create([
                            'batch_asal_id' => $ambil['batch']->id, 'tgl_kedaluwarsa' => $ambil['batch']->tgl_kedaluwarsa, 'jumlah_dasar' => $ambil['jumlah'],
                        ]);
                    }
                } catch (StokTidakCukupException $e) {
                    $kurang[] = in_array($sj->asal_lokasi_id, Opname::lokasiTersembunyi(), true)
                        ? "Stok {$e->namaProduk} tidak cukup untuk dikirim. Angka stok disembunyikan selama opname berjalan." : $e->getMessage();
                }
            }
            if ($kurang) {
                throw new AturanBisnisException(implode(' ', $kurang), 422, ['kurang' => $kurang]);
            }
            $sj->update(['status' => 'dikirim', 'dikirim_oleh' => $staf->id, 'dikirim_pada' => now()]);
            LogAktivitas::catat('surat_jalan.dikirim', $sj, null, ['baris' => count($baris)]);

            return $sj;
        });
    }

    /**
     * Staf lokasi tujuan. Per produk: jumlah baik + rusak yang datang (satuan dasar) dan alasan bila selisih (B2).
     * Yang datang dibagikan ke batch yang dikirim urut FEFO (B4).
     *
     * @param  list<array{produk_id: int, baik: string, rusak?: string, alasan?: ?string}>  $baris
     */
    public function terima(SuratJalan $sj, Pengguna $staf, ?Perangkat $perangkat, array $baris): SuratJalan
    {
        Pda::pastikan($staf, $perangkat, $sj->tujuan_lokasi_id);

        return DB::transaction(function () use ($sj, $staf, $baris) {
            $sj = SuratJalan::lockForUpdate()->findOrFail($sj->id);
            if ($sj->status !== 'dikirim') {
                throw new AturanBisnisException($sj->status === 'diterima' ? "Surat jalan {$sj->nomor} sudah diterima." : "Surat jalan {$sj->nomor} belum dikirim.");
            }
            $datang = collect($baris)->keyBy('produk_id');
            $ambang = Jumlah::bulat((string) $this->pengaturan->get('suratjalan_selisih_ambang'));
            $adaSelisih = false;

            $semua = $sj->baris()->with('batch', 'produk.satuanDasar')->get();
            foreach ($datang->keys()->diff($semua->pluck('produk_id')) as $produkId) {
                // Barang yang tidak ada di surat jalan tapi ikut datang = kelebihan.
                $produk = Produk::with('satuanDasar')->find($produkId) ?? throw new AturanBisnisException('Produk tidak ditemukan.');
                $semua->push($sj->baris()->create(['produk_id' => $produk->id, 'satuan_produk_id' => $produk->satuanDasar->id])->setRelation('produk', $produk)->setRelation('batch', collect()));
            }

            foreach ($semua as $sjb) {
                $d = $datang[$sjb->produk_id] ?? ['baik' => '0'];
                $baik = Jumlah::bulat($d['baik'] ?? '0');
                $rusak = Jumlah::bulat($d['rusak'] ?? '0');
                if (Jumlah::banding($baik, '0') < 0 || Jumlah::banding($rusak, '0') < 0) {
                    throw new AturanBisnisException('Jumlah diterima tidak boleh negatif.');
                }
                $total = Jumlah::tambah($baik, $rusak);
                $dikirim = (string) $sjb->jumlah_dikirim_dasar;
                $selisih = Jumlah::kurang($total, $dikirim);
                $beda = Jumlah::banding(ltrim($selisih, '-'), $ambang) > 0 || Jumlah::positif($rusak);
                $alasan = trim((string) ($d['alasan'] ?? ''));
                if ($beda && $alasan === '') {
                    throw new AturanBisnisException("Catat alasan selisih untuk {$sjb->produk->nama}.");
                }
                $adaSelisih = $adaSelisih || $beda;

                $this->masukkan($sj, $sjb, $baik, $rusak);
                if (Jumlah::positif($selisih)) {
                    $this->kelebihan($sj, $sjb, $selisih);
                }
                $sjb->update(['jumlah_diterima_dasar' => $total, 'jumlah_rusak_dasar' => $rusak, 'alasan_selisih' => $alasan ?: null]);
            }

            $sj->update(['status' => 'diterima', 'diterima_oleh' => $staf->id, 'diterima_pada' => now(), 'ada_selisih' => $adaSelisih]);
            if ($sj->permintaan_id) {
                PermintaanBarang::whereKey($sj->permintaan_id)->update(['status' => 'selesai']);
            }
            LogAktivitas::catat('surat_jalan.diterima', $sj, null, ['ada_selisih' => $adaSelisih]);

            return $sj;
        });
    }

    public function tandaiDicek(SuratJalan $sj, Pengguna $oleh): SuratJalan
    {
        if (! $sj->ada_selisih) {
            throw new AturanBisnisException('Surat jalan ini tidak punya selisih.');
        }
        $sj->update(['selisih_dicek_oleh' => $oleh->id, 'selisih_dicek_pada' => now()]);
        LogAktivitas::catat('surat_jalan.selisih_dicek', $sj);

        return $sj;
    }

    /** Baik dulu lalu rusak, dibagi ke batch yang dikirim urut ED terdekat (B4). Batch tanpa sisa = hilang di jalan. */
    private function masukkan(SuratJalan $sj, SuratJalanBaris $sjb, string $baik, string $rusak): void
    {
        $sisa = ['baik' => $baik, 'rusak' => $rusak];
        foreach ($sjb->batch as $batch) {
            $kapasitas = (string) $batch->jumlah_dasar;
            foreach (['baik', 'rusak'] as $kondisi) {
                $ambil = Jumlah::min($kapasitas, $sisa[$kondisi]);
                if (! Jumlah::positif($ambil)) {
                    continue;
                }
                $ed = $batch->tgl_kedaluwarsa?->toDateString();
                $this->stok->tambah($sjb->produk, $sj->tujuan_lokasi_id, $ambil, $ed, $kondisi === 'baik' ? 'terima' : 'rusak', $sj, $kondisi);
                $kapasitas = Jumlah::kurang($kapasitas, $ambil);
                $sisa[$kondisi] = Jumlah::kurang($sisa[$kondisi], $ambil);
            }
        }
    }

    /**
     * Kelebihan (B2): barangnya memang keluar dari lokasi asal, jadi stok asal dikurangi FEFO (mutasi kirim)
     * dan masuk ke tujuan dengan ED batch yang diambil. Kalau stok asal kurang, sisanya tetap diterima
     * dengan ED batch terakhir surat jalan dan ditandai untuk dicek di opname.
     */
    private function kelebihan(SuratJalan $sj, SuratJalanBaris $sjb, string $lebih): void
    {
        $produk = $sjb->produk;
        $sisa = Jumlah::min($lebih, $this->stok->tersedia($produk, $sj->asal_lokasi_id));
        if (Jumlah::positif($sisa)) {
            foreach ($this->stok->kurangiFefo($produk, $sj->asal_lokasi_id, $sisa, 'kirim', $sj, 'Kelebihan kiriman') as $ambil) {
                $ed = $ambil['batch']->tgl_kedaluwarsa?->toDateString();
                $sjb->batch()->create(['batch_asal_id' => $ambil['batch']->id, 'tgl_kedaluwarsa' => $ed, 'jumlah_dasar' => $ambil['jumlah']]);
                $this->stok->tambah($produk, $sj->tujuan_lokasi_id, $ambil['jumlah'], $ed, 'terima', $sj, 'baik', 'Kelebihan kiriman');
            }
        }
        $tanpaAsal = Jumlah::kurang($lebih, $sisa);
        if (Jumlah::positif($tanpaAsal)) {
            $ed = $sjb->batch()->get()->last()?->tgl_kedaluwarsa?->toDateString();
            if ($produk->punya_kedaluwarsa && $ed === null) {
                throw new AturanBisnisException("Kelebihan {$produk->nama} tidak tercatat di stok asal dan tidak punya tanggal kedaluwarsa. Catat sebagai barang masuk terpisah.");
            }
            $sjb->batch()->create(['batch_asal_id' => null, 'tgl_kedaluwarsa' => $ed, 'jumlah_dasar' => $tanpaAsal]);
            $this->stok->tambah($produk, $sj->tujuan_lokasi_id, $tanpaAsal, $ed, 'terima', $sj, 'baik', 'Kelebihan tanpa stok asal, cek saat opname');
        }
    }

    private function kunciDraf(SuratJalan $sj, Pengguna $oleh): SuratJalan
    {
        $sj = SuratJalan::lockForUpdate()->findOrFail($sj->id);
        if ($sj->status !== 'draf') {
            throw new AturanBisnisException("Surat jalan {$sj->nomor} sudah {$sj->status}, tidak bisa diubah.");
        }
        if ($oleh->adalahStaf() && $oleh->lokasi_id !== $sj->asal_lokasi_id) {
            throw new AturanBisnisException('Hanya lokasi asal yang bisa mengubah surat jalan ini.', 403);
        }

        return $sj;
    }

    private function isiRencana(SuratJalan $sj, array $baris): void
    {
        foreach ($this->gabung($baris) as $b) {
            $sj->baris()->create(['produk_id' => $b['produk']->id, 'satuan_produk_id' => $b['satuan']->id, 'jumlah_rencana' => $b['jumlah']]);
        }
    }

    /**
     * Satu baris per produk. Produk yang muncul dengan dua satuan berbeda digabung dalam satuan dasar.
     *
     * @return list<array{produk: Produk, satuan: SatuanProduk, jumlah: string, dasar: string}>
     */
    private function gabung(array $baris): array
    {
        $hasil = [];
        foreach ($baris as $m) {
            $satuan = SatuanProduk::with('produk.satuanDasar')->find($m['satuan_produk_id']) ?? throw new AturanBisnisException('Satuan produk tidak ditemukan.');
            $jumlah = Jumlah::bulat($m['jumlah']);
            if (! Jumlah::positif($jumlah)) {
                throw new AturanBisnisException("Jumlah {$satuan->produk->nama} harus lebih dari 0.");
            }
            $dasar = Jumlah::keDasar($jumlah, $satuan->faktor);
            $k = $satuan->produk_id;
            if (! isset($hasil[$k])) {
                $hasil[$k] = ['produk' => $satuan->produk, 'satuan' => $satuan, 'jumlah' => $jumlah, 'dasar' => $dasar];

                continue;
            }
            $h = &$hasil[$k];
            $h['dasar'] = Jumlah::tambah($h['dasar'], $dasar);
            if ($h['satuan']->id === $satuan->id) {
                $h['jumlah'] = Jumlah::tambah($h['jumlah'], $jumlah);
            } else {
                $h['satuan'] = $satuan->produk->satuanDasar;
                $h['jumlah'] = $h['dasar'];
            }
            unset($h);
        }

        return array_values($hasil);
    }
}
