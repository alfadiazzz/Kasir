<?php

namespace App\Services\Gudang;

use App\Exceptions\AturanBisnisException;
use App\Models\BatchStok;
use App\Models\LogAktivitas;
use App\Models\MutasiStok;
use App\Models\Opname;
use App\Models\OpnameBaris;
use App\Models\OpnameHitungan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\Produk;
use App\Services\Penomoran;
use App\Services\StokService;
use App\Support\Jumlah;
use App\Support\Pda;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stok opname (prd.md §7.10d, K-601..). Penjualan tetap jalan selama menghitung, jadi yang diterapkan adalah selisih
 * (fisik − stok tercatat saat barang dihitung), bukan angka fisiknya. Stok baru berubah di terapkan().
 *
 * Urutan kunci: persetujuan → opname → baris → batch. Di dalam transaksi, baca mutasi_stok hanya SESUDAH batch dikunci:
 * snapshot MySQL dibuat pada pembacaan biasa yang pertama, dan harus memuat penjualan yang baru saja selesai.
 */
class OpnameService
{
    public function __construct(private StokService $stok, private Penomoran $nomor) {}

    public function aktif(int $lokasiId): ?Opname
    {
        return Opname::where('lokasi_id', $lokasiId)->whereIn('status', Opname::AKTIF)->first();
    }

    public function mulai(Pengguna $staf, ?Perangkat $perangkat, string $cakupan, ?int $kategoriId): Opname
    {
        $lokasi = $staf->lokasi;
        Pda::pastikan($staf, $perangkat, (int) $staf->lokasi_id);
        $tanggal = today();
        $this->nomor->siapkan($lokasi->id, 'opname', $tanggal); // di luar transaksi (K-318)

        try {
            return DB::transaction(function () use ($staf, $perangkat, $cakupan, $kategoriId, $lokasi, $tanggal) {
                $urut = $this->nomor->berikut($lokasi->id, 'opname', $tanggal);
                $o = Opname::create([
                    'nomor' => sprintf('SO-%s-%s-%03d', $lokasi->kode, $tanggal->format('ymd'), $urut), 'lokasi_id' => $lokasi->id,
                    'cakupan' => $cakupan, 'kategori_id' => $cakupan === 'kategori' ? $kategoriId : null, 'status' => 'berjalan', 'putaran' => 1,
                    'dimulai_oleh' => $staf->id, 'perangkat_id' => $perangkat->id,
                ]);
                LogAktivitas::catat('opname.dimulai', $o, null, ['nomor' => $o->nomor, 'cakupan' => $cakupan]);

                return $o;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new AturanBisnisException("Masih ada sesi opname {$this->aktif($lokasi->id)?->nomor} yang belum selesai di lokasi ini.", 409);
        }
    }

    /** Yang dibutuhkan PDA untuk menghitung satu barang. Stok tercatat sengaja tidak dikirim (B1). */
    public function barang(Opname $o, Produk $p): array
    {
        $this->pastikanBerjalan($o);
        $baris = $o->baris()->where('produk_id', $p->id)->with('hitungan', 'penghitung')->first();
        $this->pastikanTermasuk($o, $p, $baris);
        $penanda = $this->penanda($o->lokasi_id, $p->id); // dibaca sebelum batch: mutasi di antaranya membuat simpan ditolak, bukan lolos

        return [
            'produk_id' => $p->id, 'nama' => $p->nama, 'punya_kedaluwarsa' => $p->punya_kedaluwarsa, 'penanda' => $penanda,
            'satuan' => $p->satuan->map(fn ($s) => ['id' => $s->id, 'nama' => $s->nama, 'faktor' => (string) $s->faktor, 'adalah_dasar' => $s->adalah_dasar])->values(),
            'tanggal' => $this->batch($o->lokasi_id, $p->id)->get()->groupBy('ed_kunci')->map(fn (Collection $b) => [
                'tgl_kedaluwarsa' => $b[0]->tgl_kedaluwarsa?->toDateString(), 'ada_baik' => $b->contains('kondisi', 'baik'), 'ada_rusak' => $b->contains('kondisi', 'rusak'),
            ])->values(),
            'hitungan' => $baris?->status === 'dihitung' ? $this->hitunganFisik($baris) : null,
        ];
    }

    /**
     * Simpan hitungan satu barang. `$tanggal` null = barangnya memang tidak ada (semua 0).
     *
     * @param  list<array{tgl_kedaluwarsa?: ?string, baik?: ?string, rusak?: ?string}>|null  $tanggal  satuan dasar
     * @param  string  $mode  baru | tambah (rak lain, ditambahkan ke hitungan yang ada) | ganti
     */
    public function hitung(Opname $opname, Pengguna $staf, ?Perangkat $perangkat, Produk $p, int $penanda, string $mode, ?array $tanggal): Opname
    {
        Pda::pastikan($staf, $perangkat, $opname->lokasi_id);

        return DB::transaction(function () use ($opname, $staf, $p, $penanda, $mode, $tanggal) {
            $o = $this->kunci($opname);
            $this->pastikanBerjalan($o);
            $baris = $o->baris()->where('produk_id', $p->id)->lockForUpdate()->first();
            $this->pastikanTermasuk($o, $p, $baris);
            $sudah = $baris?->status === 'dihitung';
            if ($sudah && $mode === 'baru') {
                throw new AturanBisnisException("{$p->nama} sudah dihitung oleh {$baris->penghitung->nama}. Pilih Tambah atau Ganti.", 409, ['kode' => 'sudah_dihitung']);
            }
            $tambah = $sudah && $mode === 'tambah';

            $sistem = $this->batch($o->lokasi_id, $p->id)->lockForUpdate()->get()->mapWithKeys(fn ($b) => ["{$b->ed_kunci}|{$b->kondisi}" => (string) $b->jumlah])->all();
            $kini = $this->penanda($o->lokasi_id, $p->id);
            if ($penanda !== $kini || ($tambah && $baris->penanda !== $kini)) {
                throw new AturanBisnisException("Stok {$p->nama} baru saja berubah (terjual, diterima, atau dikirim). Hitung ulang barang ini.", 409, ['kode' => 'stok_berubah']);
            }

            $fisik = $tanggal === null ? array_map(fn () => '0', $sistem) : $this->bacaHitungan($tanggal);
            if ($tambah) {
                foreach ($baris->hitungan as $h) {
                    $k = "{$h->ed_kunci}|{$h->kondisi}";
                    $fisik[$k] = Jumlah::tambah($fisik[$k] ?? '0', (string) $h->fisik);
                }
            }
            $this->periksa($p, $fisik, $sistem);

            $data = ['status' => 'dihitung', 'putaran' => $o->putaran, 'penanda' => $kini, 'dihitung_oleh' => $staf->id, 'dihitung_pada' => now()];
            $baris ? $baris->update($data) : $baris = $o->baris()->create($data + ['produk_id' => $p->id]);
            $baris->hitungan()->delete();
            foreach ($fisik as $k => $jumlah) {
                [$ed, $kondisi] = explode('|', $k);
                $tercatat = $sistem[$k] ?? '0';
                if (Jumlah::positif($jumlah) || Jumlah::positif($tercatat)) {
                    $baris->hitungan()->create(['tgl_kedaluwarsa' => $ed === '9999-12-31' ? null : $ed, 'kondisi' => $kondisi, 'fisik' => $jumlah, 'sistem' => $tercatat]);
                }
            }

            return $o;
        }, 3);
    }

    /** Barang yang masih harus dihitung sebelum sesi bisa ditutup (B2). */
    public function belum(Opname $o): Collection
    {
        $q = $this->queryBelum($o)?->with('satuanDasar')->orderBy('nama')->get() ?? collect();
        $penanda = MutasiStok::where('lokasi_id', $o->lokasi_id)->whereIn('produk_id', $q->pluck('id'))->groupBy('produk_id')->selectRaw('produk_id, MAX(id) AS id')->pluck('id', 'produk_id');

        return $q->map(fn (Produk $p) => ['produk_id' => $p->id, 'nama' => $p->nama, 'satuan_dasar' => $p->satuanDasar?->nama, 'penanda' => (int) ($penanda[$p->id] ?? 0)])->values();
    }

    /** Keadaan sesi untuk PDA. Tidak pernah memuat stok tercatat atau selisih. */
    public function keadaan(Opname $o): array
    {
        $o->loadMissing('kategori', 'pemulai');
        $dihitung = $o->baris()->where('status', 'dihitung')->count();

        return [
            'id' => $o->id, 'nomor' => $o->nomor, 'cakupan' => $o->cakupan, 'kategori' => $o->kategori?->nama, 'status' => $o->status, 'putaran' => $o->putaran,
            'dihitung' => $dihitung, 'total' => $o->cakupan === 'pilihan' ? null : $dihitung + $this->queryBelum($o)->count(),
            'hitung_ulang' => $o->baris()->where('status', 'hitung_ulang')->count(), 'catatan_pusat' => $o->catatan_pusat,
            'dimulai_oleh' => $o->pemulai->nama, 'dimulai_pada' => $o->created_at->toIso8601String(),
            'terakhir' => $o->baris()->where('status', 'dihitung')->with('produk.satuanDasar', 'hitungan', 'penghitung')->latest('dihitung_pada')->latest('id')->limit(30)->get()
                ->map(fn (OpnameBaris $b) => ['produk_id' => $b->produk_id, 'nama' => $b->produk->nama, 'satuan_dasar' => $b->produk->satuanDasar?->nama] + $this->hitunganFisik($b)),
        ];
    }

    /** Selesai menghitung. Tanpa selisih langsung selesai; dengan selisih, PDA menampilkan ringkasannya. */
    public function tutup(Opname $opname, Pengguna $staf, ?Perangkat $perangkat): Opname
    {
        Pda::pastikan($staf, $perangkat, $opname->lokasi_id);

        return DB::transaction(function () use ($opname) {
            $o = $this->kunci($opname);
            $this->pastikanBerjalan($o);
            if ($n = $this->queryBelum($o)?->count()) {
                throw new AturanBisnisException("Masih ada $n barang yang belum dihitung.", 422, ['kode' => 'belum_dihitung', 'jumlah' => $n]);
            }
            if (! $o->baris()->exists()) {
                throw new AturanBisnisException('Belum ada barang yang dihitung.');
            }
            $selisih = $o->hitungan()->where('selisih', '!=', 0)->count();
            $o->update(['ditutup_pada' => now()] + ($selisih ? ['status' => 'ditutup'] : ['status' => 'selesai', 'selesai_pada' => now()]));
            LogAktivitas::catat('opname.ditutup', $o, null, ['selisih' => $selisih]);

            return $o;
        }, 3);
    }

    /**
     * Barang yang berselisih. `$harga`: null = tanpa nilai rupiah (staf), 'modal' = Owner, 'eceran' = Admin (B1, K-503).
     */
    public function selisih(Opname $o, ?string $harga): array
    {
        if (! in_array($o->status, ['ditutup', 'menunggu', 'selesai'], true)) {
            throw new AturanBisnisException('Selisih baru bisa dilihat setelah sesi ditutup.');
        }
        $barang = $o->baris()->whereHas('hitungan', fn ($q) => $q->where('selisih', '!=', 0))->with('hitungan', 'produk.satuanDasar', 'penghitung')->get()
            ->sortBy(fn ($b) => $b->produk->nama)->map(function (OpnameBaris $b) use ($o, $harga) {
                $beda = $b->hitungan->filter(fn ($h) => Jumlah::banding((string) $h->selisih, '0') !== 0);
                $per = match (true) {
                    $harga === null => null,
                    $o->status === 'selesai' => $b->{"harga_$harga"},
                    $harga === 'modal' => $b->produk->hpp_rata,
                    default => $b->produk->satuanDasar?->harga_eceran,
                };

                return [
                    'produk_id' => $b->produk_id, 'nama' => $b->produk->nama, 'satuan_dasar' => $b->produk->satuanDasar?->nama, 'oleh' => $b->penghitung->nama, 'pada' => $b->dihitung_pada->toIso8601String(),
                    'selisih' => $beda->map(fn ($h) => [
                        'id' => $h->id, 'tgl_kedaluwarsa' => $h->tgl_kedaluwarsa?->toDateString(), 'kondisi' => $h->kondisi,
                        'sistem' => (string) $h->sistem, 'fisik' => (string) $h->fisik, 'selisih' => (string) $h->selisih, 'alasan' => $h->alasan, 'catatan' => $h->catatan,
                    ])->values(),
                ] + ($harga === null ? [] : ['nilai' => $per === null ? null : $beda->sum(fn ($h) => $this->rupiah((string) $h->selisih, (string) $per))]);
            })->values();

        return ['id' => $o->id, 'nomor' => $o->nomor, 'lokasi' => $o->lokasi->nama, 'status' => $o->status, 'dihitung' => $o->baris()->count(), 'barang' => $barang]
            + ($harga === null ? [] : ['nilai' => (int) $barang->sum('nilai'), 'dasar_nilai' => "harga $harga"]);
    }

    /** @param list<array{id: int, alasan: string, catatan?: ?string}> $baris */
    public function alasan(Opname $opname, Pengguna $staf, ?Perangkat $perangkat, array $baris): Opname
    {
        Pda::pastikan($staf, $perangkat, $opname->lokasi_id);

        return DB::transaction(function () use ($opname, $baris) {
            $o = $this->kunciDitutup($opname);
            foreach ($baris as $b) {
                $h = $o->hitungan()->where('selisih', '!=', 0)->with('baris.produk')->find($b['id']) ?? throw new AturanBisnisException('Selisih tidak ditemukan di sesi ini.');
                $nama = $h->baris->produk->nama;
                $kurang = Jumlah::banding((string) $h->selisih, '0') < 0;
                $catatan = trim((string) ($b['catatan'] ?? '')) ?: null;
                if ($b['alasan'] === 'hilang' && ! $kurang) {
                    throw new AturanBisnisException("$nama: \"Hilang\" hanya untuk barang yang kurang.");
                }
                if ($b['alasan'] === 'dimusnahkan' && ! ($kurang && ($h->kondisi === 'rusak' || $h->tgl_kedaluwarsa?->lt(today())))) {
                    throw new AturanBisnisException("$nama: \"Dimusnahkan\" hanya untuk barang rusak atau lewat kedaluwarsa.");
                }
                if ($b['alasan'] === 'lainnya' && $catatan === null) {
                    throw new AturanBisnisException("$nama: tulis keterangannya kalau memilih \"Lainnya\".");
                }
                $h->update(['alasan' => $b['alasan'], 'catatan' => $catatan]);
            }

            return $o;
        }, 3);
    }

    public function kirim(Opname $opname, Pengguna $staf, ?Perangkat $perangkat): Opname
    {
        Pda::pastikan($staf, $perangkat, $opname->lokasi_id);

        return DB::transaction(function () use ($opname, $staf, $perangkat) {
            $o = $this->kunciDitutup($opname);
            $beda = $o->hitungan()->where('selisih', '!=', 0)->with('baris.produk')->get();
            if ($h = $beda->firstWhere('alasan', null)) {
                throw new AturanBisnisException("Pilih alasan selisih untuk {$h->baris->produk->nama}.");
            }
            $z = Persetujuan::create([
                'jenis' => 'opname', 'lokasi_id' => $o->lokasi_id, 'diminta_oleh' => $staf->id, 'perangkat_id' => $perangkat->id, 'status' => 'menunggu',
                'data' => ['opname_id' => $o->id, 'nomor' => $o->nomor, 'cakupan' => $o->cakupan, 'kategori' => $o->kategori?->nama, 'dihitung' => $o->baris()->count(), 'berselisih' => $beda->unique('opname_baris_id')->count()],
            ]);
            $o->update(['status' => 'menunggu', 'persetujuan_id' => $z->id, 'catatan_pusat' => null]);

            return $o;
        }, 3);
    }

    /** Hanya sebelum angka tercatat pernah tampil, supaya selisih tidak bisa dihilangkan dengan membatalkan sesi. */
    public function batalkan(Opname $opname, Pengguna $staf, ?Perangkat $perangkat): Opname
    {
        Pda::pastikan($staf, $perangkat, $opname->lokasi_id);

        return DB::transaction(function () use ($opname) {
            $o = $this->kunci($opname);
            if ($o->status !== 'berjalan' || $o->putaran > 1) {
                throw new AturanBisnisException('Sesi yang sudah pernah ditutup tidak bisa dibatalkan. Selesaikan sampai disetujui pusat.');
            }
            $o->update(['status' => 'batal']);
            LogAktivitas::catat('opname.dibatalkan', $o, null, ['dihitung' => $o->baris()->count()]);

            return $o;
        }, 3);
    }

    /**
     * Terapkan semua selisih. Panggil di dalam transaksi yang sudah mengunci persetujuannya.
     *
     * @return list<string> nama barang yang stoknya tidak cukup; kalau tidak kosong, TIDAK ADA stok yang berubah dan
     *                      barang itu sudah dikembalikan untuk dihitung ulang
     */
    public function terapkan(int $opnameId, Pengguna $oleh): array
    {
        $o = $this->kunciMenunggu($opnameId);
        $baris = $o->baris()->whereHas('hitungan', fn ($q) => $q->where('selisih', '!=', 0))->with('hitungan', 'produk.satuanDasar')->orderBy('produk_id')->get();
        $koreksi = [];
        $kurang = [];
        foreach ($baris as $b) {
            $batch = $this->batch($o->lokasi_id, $b->produk_id)->lockForUpdate()->get()->keyBy(fn ($x) => "{$x->ed_kunci}|{$x->kondisi}");
            foreach ($b->hitungan as $h) {
                $banding = Jumlah::banding((string) $h->selisih, '0');
                $x = $batch["{$h->ed_kunci}|{$h->kondisi}"] ?? null;
                if ($banding < 0 && Jumlah::banding((string) ($x?->jumlah ?? '0'), Jumlah::negasi((string) $h->selisih)) < 0) {
                    $kurang[$b->produk_id] = $b->produk->nama;
                } elseif ($banding !== 0) {
                    $koreksi[] = [$b, $h, $x];
                }
            }
        }
        if ($kurang) {
            $this->kembalikan($o->id, array_keys($kurang), 'Stok berubah sebelum disetujui, hitung ulang.');

            return array_values($kurang);
        }
        foreach ($koreksi as [$b, $h, $x]) {
            $catatan = OpnameHitungan::ALASAN[$h->alasan].($h->catatan ? ": {$h->catatan}" : '');
            Jumlah::positif((string) $h->selisih)
                ? $this->stok->tambah($b->produk, $o->lokasi_id, (string) $h->selisih, $h->tgl_kedaluwarsa?->toDateString(), 'opname', $o, $h->kondisi, $catatan)
                : $this->stok->kurangiBatch($x->id, Jumlah::negasi((string) $h->selisih), 'opname', $o, $catatan);
        }
        foreach ($baris as $b) {
            $b->update(['harga_modal' => $b->produk->hpp_rata, 'harga_eceran' => $b->produk->satuanDasar?->harga_eceran]);
        }
        $o->update(['status' => 'selesai', 'selesai_pada' => now(), 'disetujui_oleh' => $oleh->id]);
        LogAktivitas::catat('opname.disetujui', $o, null, ['koreksi' => count($koreksi)]);

        return [];
    }

    /** @param list<int> $produkId barang berselisih yang harus dihitung ulang */
    public function kembalikan(int $opnameId, array $produkId, ?string $catatan): void
    {
        $o = $this->kunciMenunggu($opnameId);
        if ($produkId === []) {
            throw new AturanBisnisException('Pilih barang yang harus dihitung ulang.');
        }
        $baris = $o->baris()->whereIn('produk_id', $produkId)->whereHas('hitungan', fn ($q) => $q->where('selisih', '!=', 0))->get();
        if ($baris->count() !== count(array_unique($produkId))) {
            throw new AturanBisnisException('Hanya barang yang berselisih di sesi ini yang bisa dikembalikan.');
        }
        OpnameBaris::whereKey($baris->modelKeys())->update(['status' => 'hitung_ulang']);
        $o->update(['status' => 'berjalan', 'putaran' => $o->putaran + 1, 'catatan_pusat' => $catatan]);
        LogAktivitas::catat('opname.dikembalikan', $o, null, ['produk_id' => $baris->pluck('produk_id')->all(), 'catatan' => $catatan]);
    }

    /** Batch yang masih ada isinya, semua kondisi dan termasuk yang lewat kedaluwarsa. */
    private function batch(int $lokasiId, int $produkId)
    {
        return BatchStok::where('lokasi_id', $lokasiId)->where('produk_id', $produkId)->where('jumlah', '>', 0)->orderBy('ed_kunci')->orderBy('kondisi');
    }

    private function penanda(int $lokasiId, int $produkId): int
    {
        return (int) MutasiStok::where('lokasi_id', $lokasiId)->where('produk_id', $produkId)->max('id');
    }

    /** null = "Barang pilihan" putaran pertama: tidak ada daftar wajib. */
    private function queryBelum(Opname $o)
    {
        if ($o->putaran > 1) {
            return Produk::whereIn('id', $o->baris()->where('status', 'hitung_ulang')->select('produk_id'));
        }
        if ($o->cakupan === 'pilihan') {
            return null;
        }

        return Produk::whereIn('id', BatchStok::where('lokasi_id', $o->lokasi_id)->where('jumlah', '>', 0)->select('produk_id'))
            ->whereNotIn('id', $o->baris()->select('produk_id'))->when($o->kategori_id, fn ($q) => $q->where('kategori_id', $o->kategori_id));
    }

    /** Satu baris per tanggal, hanya angka yang diisi petugas. */
    private function hitunganFisik(OpnameBaris $b): array
    {
        return [
            'oleh' => $b->penghitung->nama, 'pada' => $b->dihitung_pada->toIso8601String(),
            'tanggal' => $b->hitungan->groupBy('ed_kunci')->map(fn (Collection $h) => [
                'tgl_kedaluwarsa' => $h[0]->tgl_kedaluwarsa?->toDateString(),
                'baik' => (string) ($h->firstWhere('kondisi', 'baik')?->fisik ?? '0.000'), 'rusak' => (string) ($h->firstWhere('kondisi', 'rusak')?->fisik ?? '0.000'),
            ])->values(),
        ];
    }

    /** @return array<string, string> "ed|kondisi" => jumlah; yang tidak diisi tidak ada di hasil */
    private function bacaHitungan(array $tanggal): array
    {
        $fisik = [];
        foreach ($tanggal as $t) {
            foreach (['baik', 'rusak'] as $kondisi) {
                if (isset($t[$kondisi])) {
                    $k = ($t['tgl_kedaluwarsa'] ?? '9999-12-31')."|$kondisi";
                    $fisik[$k] = Jumlah::tambah($fisik[$k] ?? '0', $t[$kondisi]);
                }
            }
        }

        return $fisik;
    }

    /** Setiap stok yang tercatat harus dijawab, supaya tanggal yang terlewat tidak diam-diam dianggap habis. */
    private function periksa(Produk $p, array $fisik, array $sistem): void
    {
        foreach (array_diff_key($sistem, $fisik) as $k => $_) {
            [$ed, $kondisi] = explode('|', $k);
            $tanggal = $ed === '9999-12-31' ? '' : ' untuk kedaluwarsa '.substr($ed, 5, 2).'/'.substr($ed, 0, 4);
            throw new AturanBisnisException('Isi juga jumlah '.($kondisi === 'rusak' ? 'rusak ' : '')."{$p->nama}$tanggal (0 kalau tidak ada).");
        }
        foreach ($fisik as $k => $jumlah) {
            [$ed, $kondisi] = explode('|', $k);
            if ($ed === '9999-12-31' && $kondisi === 'baik' && $p->punya_kedaluwarsa && Jumlah::banding($jumlah, $sistem[$k] ?? '0') > 0) {
                throw new AturanBisnisException("{$p->nama} wajib punya tanggal kedaluwarsa.");
            }
            if ($ed !== '9999-12-31' && ! $p->punya_kedaluwarsa && ! isset($sistem[$k]) && Jumlah::positif($jumlah)) {
                throw new AturanBisnisException("{$p->nama} tidak memakai tanggal kedaluwarsa.");
            }
        }
    }

    private function pastikanTermasuk(Opname $o, Produk $p, ?OpnameBaris $baris): void
    {
        if ($o->kategori_id && $p->kategori_id !== $o->kategori_id) {
            throw new AturanBisnisException("{$p->nama} bukan kategori {$o->kategori->nama}.");
        }
        // Setelah ditutup sekali, angka tercatat sudah terlihat; barang lain tidak boleh dihitung lagi dengan contekan itu.
        if ($o->putaran > 1 && $baris?->status !== 'hitung_ulang' && $baris?->putaran !== $o->putaran) {
            throw new AturanBisnisException("{$p->nama} tidak diminta dihitung ulang.");
        }
    }

    private function pastikanBerjalan(Opname $o): void
    {
        if ($o->status !== 'berjalan') {
            throw new AturanBisnisException("Sesi {$o->nomor} sudah tidak menerima hitungan.", 409);
        }
    }

    private function kunci(Opname $o): Opname
    {
        return Opname::lockForUpdate()->findOrFail($o->id);
    }

    private function kunciDitutup(Opname $o): Opname
    {
        $o = $this->kunci($o);

        return $o->status === 'ditutup' ? $o : throw new AturanBisnisException("Sesi {$o->nomor} belum ditutup atau sudah dikirim.", 409);
    }

    private function kunciMenunggu(int $id): Opname
    {
        $o = Opname::lockForUpdate()->findOrFail($id);

        return $o->status === 'menunggu' ? $o : throw new AturanBisnisException("Sesi {$o->nomor} tidak sedang menunggu persetujuan.", 409);
    }

    private function rupiah(string $jumlah, string $harga): int
    {
        return BigDecimal::of($jumlah)->multipliedBy($harga)->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}
