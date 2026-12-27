<?php

namespace App\Services;

use App\Enums\JenisPerangkat;
use App\Exceptions\AturanBisnisException;
use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\SesiKas;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Kas per komputer per hari (prd.md §7.6, rencana C6). */
class KasService
{
    public function __construct(private PengaturanService $pengaturan) {}

    public function aktif(Perangkat $perangkat): ?SesiKas
    {
        return SesiKas::where('perangkat_id', $perangkat->id)->whereDate('tanggal', today())->first();
    }

    /** Sesi kas hari ini yang masih terbuka di komputer ini, dikunci. Wajib di dalam DB::transaction. */
    public function sesiTerbuka(Perangkat $perangkat, string $pesan = 'Buka kas dulu sebelum menjual.'): SesiKas
    {
        $sesi = SesiKas::where('perangkat_id', $perangkat->id)->whereDate('tanggal', today())->where('status', 'buka')->lockForUpdate()->first();

        return $sesi ?? throw new AturanBisnisException($pesan);
    }

    /** Sesi hari sebelumnya yang masih terbuka di komputer ini. */
    public function belumDitutup(Perangkat $perangkat): ?SesiKas
    {
        return SesiKas::where('perangkat_id', $perangkat->id)->where('status', 'buka')->whereDate('tanggal', '<', today())->orderBy('tanggal')->first();
    }

    public function buka(Perangkat $perangkat, Pengguna $oleh, int $modalAwal): SesiKas
    {
        if ($perangkat->jenis !== JenisPerangkat::Kasir || ! $perangkat->lokasi?->berjualan()) {
            throw new AturanBisnisException('Kas hanya bisa dibuka di komputer kasir yang lokasinya melayani penjualan.');
        }
        if ($lama = $this->belumDitutup($perangkat)) {
            throw new AturanBisnisException("Kas tanggal {$lama->tanggal->format('d/m/Y')} belum ditutup. Tutup dulu sebelum membuka kas hari ini.");
        }
        if ($this->aktif($perangkat)) {
            throw new AturanBisnisException('Kas komputer ini hari ini sudah dibuka.');
        }

        try {
            return SesiKas::create([
                'lokasi_id' => $perangkat->lokasi_id, 'perangkat_id' => $perangkat->id, 'tanggal' => today(),
                'dibuka_oleh' => $oleh->id, 'dibuka_pada' => now(), 'modal_awal' => $modalAwal, 'status' => 'buka',
            ])->refresh();
        } catch (UniqueConstraintViolationException) {
            throw new AturanBisnisException('Kas komputer ini hari ini sudah dibuka.');
        }
    }

    public function catatPengeluaran(SesiKas $sesi, Pengguna $oleh, int $jumlah, string $keterangan)
    {
        return DB::transaction(function () use ($sesi, $oleh, $jumlah, $keterangan) {
            $this->kunciTerbuka($sesi);

            return $sesi->pengeluaran()->create(['jumlah' => $jumlah, 'keterangan' => $keterangan, 'pengguna_id' => $oleh->id]);
        });
    }

    /**
     * Uang seharusnya = modal awal + tunai penjualan + pelunasan tunai − retur tunai − pengeluaran (prd.md §7.9).
     * Dokumen yang dibatalkan tidak dihitung.
     *
     * @return array{modal_awal: int, tunai: int, transfer: int, jumlah_transaksi: int, pelunasan_tunai: int, pelunasan_transfer: int, retur_tunai: int, retur_transfer: int, pengeluaran: int, uang_seharusnya: int}
     */
    public function ringkasan(SesiKas $sesi): array
    {
        $bayar = DB::table('pembayaran')->join('transaksi', 'transaksi.id', '=', 'pembayaran.transaksi_id')
            ->where('transaksi.sesi_kas_id', $sesi->id)->where('transaksi.status', 'selesai')
            ->selectRaw("COALESCE(SUM(CASE WHEN pembayaran.metode = 'tunai' THEN pembayaran.jumlah END), 0) AS tunai, COALESCE(SUM(CASE WHEN pembayaran.metode = 'transfer' THEN pembayaran.jumlah END), 0) AS transfer")
            ->first();
        $tunai = (int) $bayar->tunai;
        $pengeluaran = (int) $sesi->pengeluaran()->sum('jumlah');
        $lunas = DB::table('pelunasan')->where('sesi_kas_id', $sesi->id)->where('status', 'selesai')
            ->selectRaw("COALESCE(SUM(CASE WHEN metode = 'tunai' THEN jumlah END), 0) AS tunai, COALESCE(SUM(CASE WHEN metode = 'transfer' THEN jumlah END), 0) AS transfer")->first();
        $retur = DB::table('retur')->where('sesi_kas_id', $sesi->id)->where('status', 'selesai')
            ->selectRaw("COALESCE(SUM(CASE WHEN metode_uang = 'tunai' THEN uang_kembali END), 0) AS tunai, COALESCE(SUM(CASE WHEN metode_uang = 'transfer' THEN uang_kembali END), 0) AS transfer")->first();

        return [
            'modal_awal' => (int) $sesi->modal_awal,
            'tunai' => $tunai,
            'transfer' => (int) $bayar->transfer,
            'jumlah_transaksi' => $sesi->transaksi()->where('status', 'selesai')->count(),
            'pelunasan_tunai' => (int) $lunas->tunai,
            'pelunasan_transfer' => (int) $lunas->transfer,
            'retur_tunai' => (int) $retur->tunai,
            'retur_transfer' => (int) $retur->transfer,
            'pengeluaran' => $pengeluaran,
            'uang_seharusnya' => (int) $sesi->modal_awal + $tunai + (int) $lunas->tunai - (int) $retur->tunai - $pengeluaran,
        ];
    }

    /** @param  array<string, int>|null  $rincian  pecahan => lembar; 'koin' = total Rupiah koin */
    public function tutup(SesiKas $sesi, Pengguna $oleh, ?array $rincian, ?int $uangDihitung, ?string $catatan): SesiKas
    {
        return DB::transaction(function () use ($sesi, $oleh, $rincian, $uangDihitung, $catatan) {
            $this->kunciTerbuka($sesi);
            if ($rincian !== null) {
                $uangDihitung = $this->hitungRincian($rincian);
            }
            if ($uangDihitung === null) {
                throw new AturanBisnisException('Isi rincian pecahan atau total uang yang dihitung.');
            }
            $seharusnya = $this->ringkasan($sesi)['uang_seharusnya'];
            $sesi->update([
                'status' => 'tutup', 'ditutup_oleh' => $oleh->id, 'ditutup_pada' => now(), 'uang_dihitung' => $uangDihitung,
                'rincian_pecahan' => $rincian, 'uang_seharusnya' => $seharusnya, 'selisih' => $uangDihitung - $seharusnya, 'catatan' => $catatan,
            ]);

            return $sesi->refresh();
        });
    }

    public function selisihBesar(SesiKas $sesi): bool
    {
        return $sesi->selisih !== null && abs($sesi->selisih) > (int) $this->pengaturan->get('selisih_kas_ambang');
    }

    private function hitungRincian(array $rincian): int
    {
        $dikenal = array_map('intval', explode(';', (string) $this->pengaturan->get('kas_pecahan')));
        $total = 0;
        foreach ($rincian as $pecahan => $jumlah) {
            if (! is_int($jumlah) || $jumlah < 0) {
                throw new AturanBisnisException("Jumlah pecahan $pecahan harus angka bulat 0 atau lebih.");
            }
            if ($pecahan === 'koin') {
                $total += $jumlah; // total Rupiah koin
            } elseif (in_array((int) $pecahan, $dikenal, true)) {
                $total += (int) $pecahan * $jumlah;
            } else {
                throw new AturanBisnisException("Pecahan $pecahan tidak dikenal.");
            }
        }

        return $total;
    }

    private function kunciTerbuka(SesiKas $sesi): void
    {
        if (SesiKas::lockForUpdate()->findOrFail($sesi->id)->status !== 'buka') {
            throw new AturanBisnisException('Kas ini sudah ditutup.');
        }
    }
}
