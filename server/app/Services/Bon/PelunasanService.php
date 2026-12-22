<?php

namespace App\Services\Bon;

use App\Exceptions\AturanBisnisException;
use App\Models\Bon;
use App\Models\LogAktivitas;
use App\Models\Pelanggan;
use App\Models\Pelunasan;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\Rekening;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Services\KasService;
use App\Services\OtorisasiService;
use App\Services\Penomoran;
use App\Support\KunciKirim;
use App\Support\Rupiah;
use Illuminate\Support\Facades\DB;

/** Pelunasan bon di cabang mana pun, dialokasikan ke bon tertua dulu (prd.md §7.7). */
class PelunasanService
{
    public function __construct(private KasService $kas, private Penomoran $nomor, private PoinService $poin, private OtorisasiService $otorisasi) {}

    /** @param  array{pelanggan_id: int, jumlah: int, metode: string, uang_diterima?: ?int, rekening_id?: ?int, referensi?: ?string, dikonfirmasi?: bool}  $in */
    public function buat(Pengguna $kasir, Perangkat $perangkat, array $in, ?KunciKirim $kunci = null): Pelunasan
    {
        $this->nomor->siapkan($perangkat->lokasi_id, 'pelunasan', today()); // di luar transaksi (K-318)

        return DB::transaction(function () use ($kasir, $perangkat, $in, $kunci) {
            if ($lama = $kunci?->cari(Pelunasan::class, $perangkat->id)) {
                return $lama;
            }
            $sesi = $this->kas->sesiTerbuka($perangkat, 'Buka kas dulu sebelum menerima pelunasan.');
            $p = Pelanggan::lockForUpdate()->find($in['pelanggan_id']) ?? throw new AturanBisnisException('Pelanggan tidak ditemukan.');
            $bon = Bon::where('bon.pelanggan_id', $p->id)->where('bon.status', 'belum_lunas')
                ->tertuaDulu()->lockForUpdate()->get();
            $sisa = (int) $bon->sum('sisa');
            $jumlah = (int) $in['jumlah'];
            if ($sisa === 0) {
                throw new AturanBisnisException("{$p->nama} tidak punya bon.");
            }
            if ($jumlah <= 0) {
                throw new AturanBisnisException('Jumlah pelunasan harus lebih dari Rp0.');
            }
            if ($jumlah > $sisa) {
                throw new AturanBisnisException('Jumlah pelunasan melebihi sisa bon '.Rupiah::teks($sisa).'.');
            }

            $bayar = ['metode' => $in['metode'], 'uang_diterima' => null, 'kembalian' => 0, 'rekening_id' => null, 'referensi' => $in['referensi'] ?? null];
            if ($in['metode'] === 'tunai') {
                $diterima = (int) ($in['uang_diterima'] ?? $jumlah);
                if ($diterima < $jumlah) {
                    throw new AturanBisnisException('Uang tunai kurang '.Rupiah::teks($jumlah - $diterima).'.');
                }
                $bayar['uang_diterima'] = $diterima;
                $bayar['kembalian'] = $diterima - $jumlah;
            } else {
                if (empty($in['dikonfirmasi'])) {
                    throw new AturanBisnisException('Konfirmasi dulu bahwa dana transfer sudah masuk.');
                }
                $rek = Rekening::find($in['rekening_id'] ?? null) ?? throw new AturanBisnisException('Pilih rekening tujuan transfer.');
                if (! $rek->aktif) {
                    throw new AturanBisnisException('Rekening tujuan transfer tidak aktif.');
                }
                $bayar['rekening_id'] = $rek->id;
            }

            $tanggal = today();
            $urut = $this->nomor->berikut($perangkat->lokasi_id, 'pelunasan', $tanggal);
            $pl = Pelunasan::create($bayar + ($kunci?->kolom() ?? []) + [
                'nomor' => sprintf('PL-%s-%s-%03d', $perangkat->lokasi->kode, $tanggal->format('ymd'), $urut),
                'pelanggan_id' => $p->id, 'lokasi_id' => $perangkat->lokasi_id, 'perangkat_id' => $perangkat->id,
                'sesi_kas_id' => $sesi->id, 'kasir_id' => $kasir->id, 'jumlah' => $jumlah, 'status' => 'selesai', 'dibuat_pada' => now(),
            ]);

            $tersisa = $jumlah;
            foreach ($bon as $b) {
                if ($tersisa === 0) {
                    break;
                }
                $ambil = min((int) $b->sisa, $tersisa);
                $b->update(['terbayar' => (int) $b->terbayar + $ambil, 'status' => (int) $b->sisa === $ambil ? 'lunas' : 'belum_lunas']);
                $pl->alokasi()->create(['bon_id' => $b->id, 'jumlah' => $ambil]);
                if ($b->transaksi_id !== null) { // bon awal tidak memberi poin
                    $this->poin->hitungUlang(Transaksi::findOrFail($b->transaksi_id), 'pelunasan', $pl->id, $kasir->id);
                }
                $tersisa -= $ambil;
            }

            return $pl;
        });
    }

    /** Sama dengan void: hari yang sama, kas pelunasan masih buka, token PIN Owner/Admin (keputusan B5). */
    public function batalkan(Pelunasan $pelunasan, Pengguna $kasir, Perangkat $perangkat, ?string $token, string $alasan): Pelunasan
    {
        return DB::transaction(function () use ($pelunasan, $kasir, $perangkat, $token, $alasan) {
            $pl = Pelunasan::lockForUpdate()->findOrFail($pelunasan->id);
            if ($pl->status === 'batal') {
                throw new AturanBisnisException('Pelunasan ini sudah dibatalkan.');
            }
            if (! $pl->dibuat_pada->isSameDay(now())) {
                throw new AturanBisnisException('Pelunasan hanya bisa dibatalkan di hari yang sama.');
            }
            if (SesiKas::lockForUpdate()->findOrFail($pl->sesi_kas_id)->status !== 'buka') {
                throw new AturanBisnisException('Kas pelunasan ini sudah ditutup, tidak bisa dibatalkan.');
            }
            $izin = $this->otorisasi->pakai($perangkat, $token, 'batalkan_pelunasan', (string) $pl->id);
            $pl->update(['status' => 'batal', 'dibatalkan_pada' => now(), 'dibatalkan_oleh' => $kasir->id, 'diotorisasi_oleh' => $izin->pengguna_id, 'alasan_batal' => $alasan]);
            foreach ($pl->alokasi as $a) {
                $b = Bon::lockForUpdate()->findOrFail($a->bon_id);
                $b->update(['terbayar' => (int) $b->terbayar - (int) $a->jumlah, 'status' => 'belum_lunas']);
                if ($b->transaksi_id !== null) {
                    $this->poin->hitungUlang(Transaksi::findOrFail($b->transaksi_id), 'batal_pelunasan', $pl->id, $kasir->id);
                }
            }
            LogAktivitas::catat('pelunasan.dibatalkan', $pl, null, ['dibatalkan_oleh' => $kasir->id, 'diotorisasi_oleh' => $izin->pengguna_id, 'alasan' => $alasan]);

            return $pl;
        });
    }
}
