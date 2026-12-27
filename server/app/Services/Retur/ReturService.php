<?php

namespace App\Services\Retur;

use App\Exceptions\AturanBisnisException;
use App\Models\BatchStok;
use App\Models\Bon;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Persetujuan;
use App\Models\Retur;
use App\Models\ReturBaris;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Models\TransaksiBaris;
use App\Services\Bon\PoinService;
use App\Services\KasService;
use App\Services\OtorisasiService;
use App\Services\PengaturanService;
use App\Services\Penomoran;
use App\Services\StokService;
use App\Support\Jumlah;
use App\Support\KunciKirim;
use App\Support\Rupiah;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Retur (prd.md §7.8, keputusan B3–B5). Di luar syarat (lewat hari, beda cabang, nilai besar) tidak ditolak mati,
 * tapi perlu persetujuan Owner/Admin (HP) atau PIN Owner/Admin di kasir. Retur yang menunggu belum mengubah stok/uang.
 */
class ReturService
{
    /** Status retur yang memakai jatah barang (tidak bisa diretur lagi). */
    private const AKTIF = ['menunggu', 'disetujui', 'selesai'];

    public function __construct(
        private StokService $stok, private KasService $kas, private PoinService $poin, private Penomoran $nomor,
        private OtorisasiService $otorisasi, private PengaturanService $pengaturan,
    ) {}

    /** Transaksi + sisa yang bisa diretur per baris + syarat yang tidak terpenuhi (tanpa memperhitungkan nilai). */
    public function cari(string $nomor, Perangkat $perangkat): array
    {
        $t = Transaksi::with(['baris', 'lokasi', 'pelanggan', 'bonnya'])->where('nomor', trim($nomor))->first()
            ?? throw new AturanBisnisException('Transaksi tidak ditemukan. Periksa nomor di struk.', 404);
        if ($t->status !== 'selesai') {
            throw new AturanBisnisException('Transaksi ini sudah dibatalkan, tidak bisa diretur.');
        }
        $sudah = $this->sudahRetur($t->id);

        return [
            'transaksi' => $t,
            'baris' => $t->baris->map(fn (TransaksiBaris $b) => [
                'id' => $b->id, 'produk_id' => $b->produk_id, 'nama_produk' => $b->nama_produk, 'nama_satuan' => $b->nama_satuan,
                'jumlah' => Jumlah::bulat((string) $b->jumlah), 'sudah_retur' => $sudah[$b->id]['jumlah'] ?? Jumlah::bulat('0'),
                'bisa_retur' => Jumlah::kurang(Jumlah::bulat((string) $b->jumlah), $sudah[$b->id]['jumlah'] ?? '0'),
                'harga_satuan' => (int) $b->harga_satuan, 'subtotal' => (int) $b->subtotal,
            ])->values()->all(),
            'pengecualian' => $this->pengecualian($t, $perangkat, 0),
            'sisa_bon_transaksi' => $t->bonnya && $t->bonnya->status === 'belum_lunas' ? (int) $t->bonnya->sisa : 0,
        ];
    }

    /**
     * @param  array{transaksi_id: int, baris: list<array{transaksi_baris_id: int, jumlah: string, kondisi: string}>, tersegel: bool, metode_uang?: string, referensi?: ?string, alasan?: ?string, token?: ?string}  $in
     */
    public function ajukan(Pengguna $kasir, Perangkat $perangkat, array $in, ?KunciKirim $kunci = null): Retur
    {
        if (empty($in['tersegel'])) {
            throw new AturanBisnisException('Centang konfirmasi bahwa kemasan masih tersegel.');
        }

        $this->nomor->siapkan($perangkat->lokasi_id, 'retur', today()); // di luar transaksi (K-318)

        return DB::transaction(function () use ($kasir, $perangkat, $in, $kunci) {
            if ($lama = $kunci?->cari(Retur::class, $perangkat->id)) {
                return $lama;
            }
            $t = Transaksi::with('baris.produk')->lockForUpdate()->find($in['transaksi_id']) ?? throw new AturanBisnisException('Transaksi tidak ditemukan.');
            if ($t->status !== 'selesai') {
                throw new AturanBisnisException('Transaksi ini sudah dibatalkan, tidak bisa diretur.');
            }
            $baris = $this->siapkanBaris($t, $in['baris']);
            $nilai = array_sum(array_column($baris, 'nilai'));
            $pengecualian = $this->pengecualian($t, $perangkat, $nilai);

            $tanggal = today();
            $urut = $this->nomor->berikut($perangkat->lokasi_id, 'retur', $tanggal);
            $r = Retur::create([
                'nomor' => sprintf('RT-%s-%s-%03d', $perangkat->lokasi->kode, $tanggal->format('ymd'), $urut),
                'transaksi_id' => $t->id, 'pelanggan_id' => $t->pelanggan_id, 'lokasi_id' => $perangkat->lokasi_id,
                'perangkat_id' => $perangkat->id, 'kasir_id' => $kasir->id, 'nilai' => $nilai,
                'metode_uang' => $in['metode_uang'] ?? 'tunai', 'referensi' => $in['referensi'] ?? null, 'alasan' => $in['alasan'] ?? null,
                'status' => 'menunggu', 'pengecualian' => $pengecualian ?: null, 'dibuat_pada' => now(),
            ] + ($kunci?->kolom() ?? []));
            foreach ($baris as $b) {
                $r->baris()->create(['transaksi_baris_id' => $b['baris']->id, 'jumlah' => $b['jumlah'], 'jumlah_dasar' => $b['dasar'], 'kondisi' => $b['kondisi'], 'nilai' => $b['nilai']]);
            }

            if ($pengecualian === []) {
                return $this->jalankan($r, $kasir, $perangkat);
            }
            if (! empty($in['token'])) {
                $izin = $this->otorisasi->pakai($perangkat, $in['token'], 'izin_retur', (string) $t->id);
                $r->update(['diotorisasi_oleh' => $izin->pengguna_id]);

                return $this->jalankan($r, $kasir, $perangkat);
            }
            $z = Persetujuan::create([
                'jenis' => 'retur', 'lokasi_id' => $perangkat->lokasi_id, 'diminta_oleh' => $kasir->id, 'perangkat_id' => $perangkat->id, 'status' => 'menunggu',
                'data' => [
                    'retur_id' => $r->id, 'nomor_retur' => $r->nomor, 'nomor_transaksi' => $t->nomor, 'nilai' => $nilai, 'pengecualian' => $pengecualian,
                    'barang' => array_map(fn ($b) => ['nama' => $b['baris']->nama_produk, 'satuan' => $b['baris']->nama_satuan, 'jumlah' => $b['jumlah'], 'kondisi' => $b['kondisi']], $baris),
                ],
            ]);
            $r->update(['persetujuan_id' => $z->id]);

            return $r;
        });
    }

    /** Setelah disetujui dari HP, kasir menekan Proses: saat itulah stok dan uang berubah. */
    public function proses(Retur $retur, Pengguna $kasir, Perangkat $perangkat, ?string $metodeUang, ?string $referensi, ?KunciKirim $kunci = null): Retur
    {
        return DB::transaction(function () use ($retur, $kasir, $perangkat, $metodeUang, $referensi, $kunci) {
            if ($lama = $kunci?->cari(Retur::class, $retur->perangkat_id, 'proses')) {
                return $lama;
            }
            $r = Retur::lockForUpdate()->findOrFail($retur->id);
            if ($r->lokasi_id !== $perangkat->lokasi_id) {
                throw new AturanBisnisException('Retur ini diajukan di cabang lain.', 403);
            }
            if ($r->status !== 'disetujui') {
                throw new AturanBisnisException($r->status === 'menunggu' ? 'Retur ini masih menunggu persetujuan.' : "Retur ini sudah {$r->status}.");
            }
            $z = Persetujuan::lockForUpdate()->findOrFail($r->persetujuan_id);
            if ($z->dipakai_pada !== null || ! $z->berlaku_sampai?->isFuture()) {
                throw new AturanBisnisException('Persetujuan retur sudah kedaluwarsa. Batalkan dan ajukan lagi.');
            }
            $z->update(['dipakai_pada' => now()]);
            $r->update(array_filter(['metode_uang' => $metodeUang, 'referensi' => $referensi], fn ($v) => $v !== null) + ['diotorisasi_oleh' => $z->diputuskan_oleh] + ($kunci?->kolom('proses') ?? []));

            return $this->jalankan($r, $kasir, $perangkat);
        });
    }

    /** Retur selesai: sama dengan void (hari yang sama, kas masih buka, PIN Owner/Admin). Menunggu/disetujui: cukup kasir. */
    public function batalkan(Retur $retur, Pengguna $kasir, Perangkat $perangkat, ?string $token, string $alasan): Retur
    {
        return DB::transaction(function () use ($retur, $kasir, $perangkat, $token, $alasan) {
            $r = Retur::lockForUpdate()->findOrFail($retur->id);
            $data = ['status' => 'batal', 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $kasir->id, 'alasan_batal' => $alasan];
            if (in_array($r->status, ['menunggu', 'disetujui'], true)) {
                $r->update($data);
                Persetujuan::whereKey($r->persetujuan_id)->where('status', 'menunggu')->update(['status' => 'dibatalkan']);

                return $r;
            }
            if ($r->status !== 'selesai') {
                throw new AturanBisnisException("Retur ini sudah {$r->status}.");
            }
            if (! $r->diproses_pada->isSameDay(now())) {
                throw new AturanBisnisException('Retur hanya bisa dibatalkan di hari yang sama.');
            }
            if (SesiKas::lockForUpdate()->findOrFail($r->sesi_kas_id)->status !== 'buka') {
                throw new AturanBisnisException('Kas retur ini sudah ditutup, tidak bisa dibatalkan.');
            }
            $izin = $this->otorisasi->pakai($perangkat, $token, 'batalkan_retur', (string) $r->id);
            foreach ($r->baris()->with('batch')->get() as $b) {
                foreach ($b->batch as $x) {
                    $this->stok->kurangiBatch($x->batch_tujuan_id, (string) $x->jumlah_dasar, 'retur', $r, 'Pembatalan retur');
                }
            }
            if ((int) $r->kurangi_bon > 0) {
                $bon = Bon::where('transaksi_id', $r->transaksi_id)->lockForUpdate()->firstOrFail();
                $bon->update(['berkurang_retur' => (int) $bon->berkurang_retur - (int) $r->kurangi_bon, 'status' => 'belum_lunas']);
            }
            $r->update($data + ['batal_diotorisasi_oleh' => $izin->pengguna_id]);
            $this->poin->hitungUlang($r->transaksi, 'batal_retur', $r->id, $kasir->id);
            LogAktivitas::catat('retur.dibatalkan', $r, null, ['dibatalkan_oleh' => $kasir->id, 'diotorisasi_oleh' => $izin->pengguna_id, 'alasan' => $alasan]);

            return $r;
        });
    }

    /** Stok kembali ke batch asal (ED terjauh dulu), bon berkurang dulu, sisanya uang; poin dihitung ulang. */
    private function jalankan(Retur $r, Pengguna $kasir, Perangkat $perangkat): Retur
    {
        $sesi = $this->kas->sesiTerbuka($perangkat, 'Buka kas dulu sebelum memproses retur.');
        $t = $r->transaksi;
        $sudah = $this->sudahRetur($t->id, $r->id, ['selesai']);
        foreach ($r->baris()->with('transaksiBaris.produk', 'transaksiBaris.batch')->get() as $rb) {
            $tb = $rb->transaksiBaris;
            $sisaPerBatch = [];
            foreach ($tb->batch as $x) {
                $sisaPerBatch[$x->batch_id] = Jumlah::kurang(Jumlah::bulat((string) $x->jumlah_dasar), $sudah[$tb->id]['batch'][$x->batch_id] ?? '0');
            }
            $asal = BatchStok::whereIn('id', array_keys($sisaPerBatch))->get()->sortByDesc(fn ($b) => $b->tgl_kedaluwarsa?->toDateString() ?? '9999-12-31');
            $perlu = Jumlah::bulat((string) $rb->jumlah_dasar);
            foreach ($asal as $b) {
                if (! Jumlah::positif($perlu)) {
                    break;
                }
                $ambil = Jumlah::min($sisaPerBatch[$b->id], $perlu);
                if (! Jumlah::positif($ambil)) {
                    continue;
                }
                $m = $this->stok->tambah($tb->produk, $r->lokasi_id, $ambil, $b->tgl_kedaluwarsa?->toDateString(), 'retur', $r, $rb->kondisi);
                $rb->batch()->create(['batch_asal_id' => $b->id, 'batch_tujuan_id' => $m->batch_id, 'jumlah_dasar' => $ambil]);
                $perlu = Jumlah::kurang($perlu, $ambil);
            }
            if (Jumlah::positif($perlu)) {
                throw new AturanBisnisException("Jumlah retur {$tb->nama_produk} melebihi yang terjual.");
            }
        }

        $kurangiBon = 0;
        $bon = Bon::where('transaksi_id', $t->id)->lockForUpdate()->first();
        if ($bon && $bon->status === 'belum_lunas') {
            $kurangiBon = min((int) $r->nilai, (int) $bon->sisa);
            $bon->update(['berkurang_retur' => (int) $bon->berkurang_retur + $kurangiBon, 'status' => (int) $bon->sisa === $kurangiBon ? 'lunas' : 'belum_lunas']);
        }
        $r->update([
            'status' => 'selesai', 'sesi_kas_id' => $sesi->id, 'diproses_pada' => now(),
            'kurangi_bon' => $kurangiBon, 'uang_kembali' => (int) $r->nilai - $kurangiBon,
        ]);
        $this->poin->hitungUlang($t, 'retur', $r->id, $kasir->id);
        LogAktivitas::catat('retur.diproses', $r, null, ['nilai' => (int) $r->nilai, 'kurangi_bon' => $kurangiBon, 'uang_kembali' => (int) $r->nilai - $kurangiBon]);

        return $r->refresh();
    }

    /** @return list<array{baris: TransaksiBaris, jumlah: string, dasar: string, kondisi: string, nilai: int}> */
    private function siapkanBaris(Transaksi $t, array $masuk): array
    {
        if ($masuk === []) {
            throw new AturanBisnisException('Pilih barang yang diretur.');
        }
        $sudah = $this->sudahRetur($t->id);
        $hasil = [];
        $dipakai = [];
        foreach ($masuk as $m) {
            $tb = $t->baris->firstWhere('id', (int) $m['transaksi_baris_id']) ?? throw new AturanBisnisException('Barang tidak ada di transaksi ini.');
            if (isset($dipakai[$tb->id])) {
                throw new AturanBisnisException("{$tb->nama_produk} disebut dua kali.");
            }
            $dipakai[$tb->id] = true;
            $jumlah = Jumlah::bulat($m['jumlah']);
            if (! Jumlah::positif($jumlah)) {
                throw new AturanBisnisException('Jumlah retur harus lebih dari 0.');
            }
            if (! $tb->produk->dijual_curah && ! BigDecimal::of($jumlah)->remainder('1')->isZero()) {
                throw new AturanBisnisException("{$tb->nama_produk} tidak dijual curah, jumlah retur harus bilangan bulat.");
            }
            $terjual = Jumlah::bulat((string) $tb->jumlah);
            $sudahJml = $sudah[$tb->id]['jumlah'] ?? '0';
            $bisa = Jumlah::kurang($terjual, $sudahJml);
            $banding = Jumlah::banding($jumlah, $bisa);
            if ($banding > 0) {
                throw new AturanBisnisException("{$tb->nama_produk}: paling banyak ".Jumlah::teks($bisa)." {$tb->nama_satuan} yang bisa diretur.");
            }
            $sisaNilai = (int) $tb->subtotal - ($sudah[$tb->id]['nilai'] ?? 0);
            // Diretur habis → sisa subtotal, supaya total retur tidak pernah melebihi yang dibayar (rencana C6).
            $nilai = $banding === 0 ? $sisaNilai
                : min($sisaNilai, BigDecimal::of($jumlah)->multipliedBy((int) $tb->harga_satuan)->toScale(0, RoundingMode::HalfUp)->toInt());
            $hasil[] = ['baris' => $tb, 'jumlah' => $jumlah, 'dasar' => Jumlah::keDasar($jumlah, (string) $tb->faktor), 'kondisi' => $m['kondisi'], 'nilai' => $nilai];
        }

        return $hasil;
    }

    /** @return list<string> syarat yang tidak terpenuhi, dengan bahasa untuk kartu persetujuan */
    private function pengecualian(Transaksi $t, Perangkat $perangkat, int $nilai): array
    {
        $hasil = [];
        $hari = (int) $t->dibuat_pada->copy()->startOfDay()->diffInDays(today());
        $maks = (int) $this->pengaturan->get('retur_maks_hari');
        if ($hari > $maks) {
            $hasil[] = "lewat {$hari} hari (batas {$maks} hari)";
        }
        if ($t->lokasi_id !== $perangkat->lokasi_id) {
            $hasil[] = 'dibeli di '.$t->lokasi->namaPenjualan();
        }
        $batas = (int) $this->pengaturan->get('retur_batas_persetujuan');
        if ($nilai >= $batas) {
            $hasil[] = 'nilai '.Rupiah::teks($nilai).' (mulai '.Rupiah::teks($batas).' perlu persetujuan)';
        }

        return $hasil;
    }

    /** @return array<int, array{jumlah: string, nilai: int, batch: array<int, string>}> per transaksi_baris_id */
    private function sudahRetur(int $transaksiId, ?int $kecuali = null, array $status = self::AKTIF): array
    {
        $hasil = [];
        $baris = ReturBaris::with('batch')->whereHas('retur', fn ($q) => $q->where('transaksi_id', $transaksiId)->whereIn('status', $status)
            ->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali)))->get();
        foreach ($baris as $b) {
            $h = $hasil[$b->transaksi_baris_id] ?? ['jumlah' => '0', 'nilai' => 0, 'batch' => []];
            $h['jumlah'] = Jumlah::tambah($h['jumlah'], Jumlah::bulat((string) $b->jumlah));
            $h['nilai'] += (int) $b->nilai;
            foreach ($b->batch as $x) {
                $h['batch'][$x->batch_asal_id] = Jumlah::tambah($h['batch'][$x->batch_asal_id] ?? '0', Jumlah::bulat((string) $x->jumlah_dasar));
            }
            $hasil[$b->transaksi_baris_id] = $h;
        }

        return $hasil;
    }
}
