<?php

namespace App\Services\Bon;

use App\Models\Pelanggan;
use App\Models\PoinRiwayat;
use App\Models\Transaksi;
use Illuminate\Support\Facades\DB;

/**
 * Poin per transaksi (rencana C6, keputusan B2): bulat ke bawah (uang bersih yang masuk ÷ tarif yang dipotret).
 * Uang bersih = bayar di muka + pelunasan yang dialokasikan ke bon transaksi itu − uang yang dikembalikan lewat retur.
 * Setiap kali angkanya berubah, selisihnya ditulis ke poin_riwayat dan saldo pelanggan ikut diperbarui.
 * Wajib dipanggil di dalam DB::transaction milik pemanggil.
 */
class PoinService
{
    public function uangMasuk(Transaksi $t): int
    {
        $muka = (int) DB::table('pembayaran')->where('transaksi_id', $t->id)->sum('jumlah');
        $lunas = (int) DB::table('pelunasan_alokasi')
            ->join('pelunasan', 'pelunasan.id', '=', 'pelunasan_alokasi.pelunasan_id')
            ->join('bon', 'bon.id', '=', 'pelunasan_alokasi.bon_id')
            ->where('bon.transaksi_id', $t->id)->where('pelunasan.status', 'selesai')
            ->sum('pelunasan_alokasi.jumlah');
        $kembali = (int) DB::table('retur')->where('transaksi_id', $t->id)->where('status', 'selesai')->sum('uang_kembali');

        return $muka + $lunas - $kembali;
    }

    /** @return int perubahan poin (bisa 0) */
    public function hitungUlang(Transaksi $t, string $sumber, int $sumberId, ?int $penggunaId): int
    {
        if ($t->pelanggan_id === null || ! $t->poin_tarif) {
            return 0; // Umum tidak mendapat poin
        }
        $t = Transaksi::lockForUpdate()->findOrFail($t->id);
        $target = $t->status === 'batal' ? 0 : intdiv(max(0, $this->uangMasuk($t)), (int) $t->poin_tarif);
        $delta = $target - (int) $t->poin_diberikan;
        if ($delta === 0) {
            return 0;
        }
        $p = Pelanggan::lockForUpdate()->findOrFail($t->pelanggan_id);
        $saldo = max(0, (int) $p->saldo_poin + $delta);
        $p->update(['saldo_poin' => $saldo]);
        PoinRiwayat::create([
            'pelanggan_id' => $p->id, 'perubahan' => $delta, 'saldo_setelah' => $saldo, 'sumber' => $sumber,
            'sumber_id' => $sumberId, 'transaksi_id' => $t->id, 'pengguna_id' => $penggunaId, 'dibuat_pada' => now(),
        ]);
        $t->update(['poin_diberikan' => $target]);

        return $delta;
    }
}
