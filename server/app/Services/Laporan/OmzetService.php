<?php

namespace App\Services\Laporan;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya rumus omzet (rencana Tahap 5 B2, C5), dipakai beranda, laporan, dan Excel:
 * omzet = penjualan selesai (tunai + transfer + bon) pada tanggal transaksi − retur selesai pada tanggal diproses,
 * di cabang tempat retur. Void dan pelunasan tidak ikut. `$sebelum` tidak termasuk.
 */
class OmzetService
{
    /**
     * Dikelompokkan per `lokasi`, `hari` (Y-m-d), atau `jam` (0–23). Dengan `$kategori`, dihitung dari baris barang
     * kategori itu dan `bon` selalu 0, karena bon dicatat per transaksi.
     *
     * @return Collection<int|string, array{penjualan: int, transaksi: int, bon: int, retur: int, omzet: int}>
     */
    public function per(string $kelompok, CarbonInterface $dari, CarbonInterface $sebelum, ?int $lokasi = null, ?int $kategori = null): Collection
    {
        $jual = self::penjualan($dari, $sebelum, $lokasi)->selectRaw($this->kunci($kelompok, 't.lokasi_id', 't.dibuat_pada').' AS kunci')->groupBy('kunci');
        $retur = self::retur($dari, $sebelum, $lokasi)->selectRaw($this->kunci($kelompok, 'r.lokasi_id', 'r.diproses_pada').' AS kunci')->groupBy('kunci');
        if ($kategori) {
            $jual->join('transaksi_baris AS b', 'b.transaksi_id', '=', 't.id')->join('produk AS p', 'p.id', '=', 'b.produk_id')->where('p.kategori_id', $kategori)
                ->selectRaw('SUM(b.subtotal) AS penjualan, COUNT(DISTINCT t.id) AS transaksi, 0 AS bon');
            $retur->join('retur_baris AS rb', 'rb.retur_id', '=', 'r.id')->join('transaksi_baris AS b', 'b.id', '=', 'rb.transaksi_baris_id')
                ->join('produk AS p', 'p.id', '=', 'b.produk_id')->where('p.kategori_id', $kategori)->selectRaw('SUM(rb.nilai) AS retur');
        } else {
            $jual->selectRaw('SUM(t.total) AS penjualan, COUNT(*) AS transaksi, SUM(t.bon) AS bon');
            $retur->selectRaw('SUM(r.nilai) AS retur');
        }
        $jual = $jual->get()->keyBy('kunci');
        $retur = $retur->pluck('retur', 'kunci');

        return $jual->keys()->merge($retur->keys())->unique()->sort()->mapWithKeys(fn ($k) => [$k => [
            'penjualan' => (int) ($jual[$k]->penjualan ?? 0), 'transaksi' => (int) ($jual[$k]->transaksi ?? 0), 'bon' => (int) ($jual[$k]->bon ?? 0),
            'retur' => (int) ($retur[$k] ?? 0), 'omzet' => (int) ($jual[$k]->penjualan ?? 0) - (int) ($retur[$k] ?? 0),
        ]]);
    }

    /** @return array{penjualan: int, transaksi: int, bon: int, retur: int, omzet: int} */
    public static function jumlahkan(Collection $per): array
    {
        return collect(['penjualan', 'transaksi', 'bon', 'retur', 'omzet'])->mapWithKeys(fn ($k) => [$k => (int) $per->sum($k)])->all();
    }

    /** Uang masuk dari pelunasan bon; bukan omzet (sudah dihitung saat barangnya dijual). */
    public function pelunasan(CarbonInterface $dari, CarbonInterface $sebelum, ?int $lokasi = null): int
    {
        return (int) DB::table('pelunasan')->where('status', 'selesai')->where('dibuat_pada', '>=', $dari)->where('dibuat_pada', '<', $sebelum)
            ->when($lokasi, fn ($q) => $q->where('lokasi_id', $lokasi))->sum('jumlah');
    }

    /** @return array{tunai: int, transfer: int, bon: int} jumlahnya sama dengan `penjualan` */
    public function metode(CarbonInterface $dari, CarbonInterface $sebelum, ?int $lokasi = null): array
    {
        $bayar = self::penjualan($dari, $sebelum, $lokasi)->join('pembayaran AS y', 'y.transaksi_id', '=', 't.id')
            ->groupBy('y.metode')->selectRaw('y.metode, SUM(y.jumlah) AS jumlah')->pluck('jumlah', 'metode');

        return [
            'tunai' => (int) ($bayar['tunai'] ?? 0), 'transfer' => (int) ($bayar['transfer'] ?? 0),
            'bon' => (int) self::penjualan($dari, $sebelum, $lokasi)->sum('t.bon'),
        ];
    }

    /** Persen terdekat; null ("–") kalau pembandingnya nol atau negatif. */
    public static function persen(int $sekarang, int $pembanding): ?int
    {
        return $pembanding > 0 ? (int) round(($sekarang - $pembanding) * 100 / $pembanding) : null;
    }

    /** Transaksi yang dihitung sebagai penjualan (alias `t`). */
    public static function penjualan(CarbonInterface $dari, CarbonInterface $sebelum, ?int $lokasi = null): Builder
    {
        return DB::table('transaksi AS t')->where('t.status', 'selesai')->where('t.dibuat_pada', '>=', $dari)->where('t.dibuat_pada', '<', $sebelum)
            ->when($lokasi, fn ($q) => $q->where('t.lokasi_id', $lokasi));
    }

    /** Retur yang mengurangi omzet (alias `r`). */
    public static function retur(CarbonInterface $dari, CarbonInterface $sebelum, ?int $lokasi = null): Builder
    {
        return DB::table('retur AS r')->where('r.status', 'selesai')->where('r.diproses_pada', '>=', $dari)->where('r.diproses_pada', '<', $sebelum)
            ->when($lokasi, fn ($q) => $q->where('r.lokasi_id', $lokasi));
    }

    private function kunci(string $kelompok, string $lokasi, string $waktu): string
    {
        return match ($kelompok) {
            'lokasi' => $lokasi, 'hari' => "DATE($waktu)", 'jam' => "HOUR($waktu)",
        };
    }
}
