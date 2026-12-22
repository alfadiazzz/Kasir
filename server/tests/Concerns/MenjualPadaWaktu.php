<?php

namespace Tests\Concerns;

use App\Models\Pengguna;
use App\Models\Perangkat;
use App\Models\SesiKas;
use App\Models\Transaksi;
use App\Services\Retur\ReturService;
use App\Services\TransaksiService;
use Illuminate\Support\Carbon;

/** Untuk Tahap4TestCase: penjualan dan retur di waktu tertentu. "Sekarang" = Selasa 22 Des 2026 14.00. */
trait MenjualPadaWaktu
{
    private const SEKARANG = '2026-12-22 14:00:00';

    protected function setUp(): void
    {
        Carbon::setTestNow(self::SEKARANG);
        parent::setUp();
    }

    /** Jual Decis pada waktu tertentu lewat layanan yang sama dengan Kasir. */
    protected function jualPada(string $waktu, int $botol, ?Perangkat $kasir = null, array $lain = []): Transaksi
    {
        $kasir ??= $this->kasir;
        Carbon::setTestNow($waktu);
        SesiKas::where('perangkat_id', $kasir->id)->whereDate('tanggal', today())->exists() || $this->bukaKas($kasir);
        $t = app(TransaksiService::class)->simpan($this->stafDi($kasir), $kasir, $lain + [
            'pelanggan_id' => null, 'pembayaran' => $this->tunai($botol * 38000),
            'baris' => [['satuan_produk_id' => $this->decis->satuan[0]->id, 'jumlah' => (string) $botol, 'harga_satuan' => 38000]],
        ]);
        Carbon::setTestNow(self::SEKARANG);

        return $t;
    }

    protected function returPada(string $waktu, Transaksi $t, string $jumlah, string $kondisi = 'baik'): void
    {
        Carbon::setTestNow($waktu);
        SesiKas::where('perangkat_id', $this->kasir->id)->whereDate('tanggal', today())->exists() || $this->bukaKas($this->kasir);
        $r = app(ReturService::class)->ajukan($this->staf, $this->kasir, ['transaksi_id' => $t->id, 'tersegel' => true,
            'baris' => [['transaksi_baris_id' => $t->baris()->first()->id, 'jumlah' => $jumlah, 'kondisi' => $kondisi]]]);
        $this->assertSame('selesai', $r->status);
        Carbon::setTestNow(self::SEKARANG);
    }

    protected function stafDi(Perangkat $kasir): Pengguna
    {
        return $kasir->is($this->kasir) ? $this->staf : Pengguna::where('peran', 'staf')->where('lokasi_id', $kasir->lokasi_id)->firstOrFail();
    }

    protected function kasirMadiun(): Perangkat
    {
        $mdn = $this->cabang('MDN', 'Cabang Madiun');
        $this->pengguna('staf', $mdn);
        $this->isiStok($this->decis, $mdn, '100', '2027-06-30');

        return $this->perangkat('kasir', $mdn);
    }
}
