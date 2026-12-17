<?php

namespace App\Services\Gudang;

use App\Models\Produk;
use App\Services\StokService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * HPP rata-rata tertimbang per satuan dasar, seluruh lokasi (rencana C6). Owner saja yang melihatnya.
 * Wajib dipanggil SEBELUM stok barang masuk ditambahkan (masuk) / SETELAH stok dikurangi (batal),
 * di dalam transaksi pemanggil dengan baris produk terkunci.
 */
class HppService
{
    public function __construct(private StokService $stok) {}

    public function masuk(Produk $produk, string $jumlah, string $hargaDasar): void
    {
        $p = Produk::lockForUpdate()->findOrFail($produk->id);
        $lama = $this->stok->totalSemuaLokasi($p->id);
        if ($p->hpp_rata === null || ! BigDecimal::of($lama)->isPositive()) {
            $baru = BigDecimal::of($hargaDasar);
        } else {
            $baru = BigDecimal::of($lama)->multipliedBy($p->hpp_rata)->plus(BigDecimal::of($jumlah)->multipliedBy($hargaDasar))
                ->dividedBy(BigDecimal::of($lama)->plus($jumlah), 4, RoundingMode::HalfUp);
        }
        $this->simpan($p, $baru);
    }

    /** Rumus terbalik saat barang masuk dibatalkan. $sisa = total stok setelah barang batal dikurangi. */
    public function batal(Produk $produk, string $jumlah, string $hargaDasar): void
    {
        $p = Produk::lockForUpdate()->findOrFail($produk->id);
        if ($p->hpp_rata === null) {
            return;
        }
        $sisa = BigDecimal::of($this->stok->totalSemuaLokasi($p->id));
        if (! $sisa->isPositive()) {
            return; // tidak ada stok tersisa: HPP terakhir dibiarkan sebagai acuan
        }
        $nilai = $sisa->plus($jumlah)->multipliedBy($p->hpp_rata)->minus(BigDecimal::of($jumlah)->multipliedBy($hargaDasar));
        $baru = $nilai->isNegative() ? BigDecimal::zero() : $nilai->dividedBy($sisa, 4, RoundingMode::HalfUp);
        $this->simpan($p, $baru);
    }

    private function simpan(Produk $p, BigDecimal $hpp): void
    {
        $p->hpp_rata = (string) $hpp->toScale(4, RoundingMode::HalfUp);
        $p->save();
    }
}
