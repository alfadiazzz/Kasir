<?php

namespace App\Services\Online;

use App\Support\Jumlah;
use Illuminate\Support\Collection;

/** Keranjang belanja di sesi pembeli: satuan_produk_id → jumlah. Harga dan stok selalu dibaca ulang dari katalog. */
class Keranjang
{
    private const KUNCI = 'keranjang';

    public function __construct(private KatalogOnlineService $katalog) {}

    /** @return array<int, int> */
    public function isi(): array
    {
        return session(self::KUNCI, []);
    }

    /** @return bool false kalau jumlahnya dipotong karena stok kurang */
    public function atur(int $satuanId, int $jumlah): bool
    {
        $isi = $this->isi();
        $satuan = $this->katalog->daftar()->flatMap->satuan->firstWhere('id', $satuanId);
        $boleh = max(0, min($jumlah, $satuan->maks ?? 0));
        if ($boleh > 0) {
            $isi[$satuanId] = $boleh;
        } else {
            unset($isi[$satuanId]);
        }
        session([self::KUNCI => $isi]);

        return $boleh >= $jumlah;
    }

    public function jumlah(int $satuanId): int
    {
        return $this->isi()[$satuanId] ?? 0;
    }

    public function kosongkan(): void
    {
        session()->forget(self::KUNCI);
    }

    public function subtotal(): int
    {
        return $this->baris()->sum('subtotal');
    }

    public function baris(): Collection
    {
        return self::susun($this->isi(), $this->katalog->daftar());
    }

    /**
     * Isi keranjang menjadi baris siap tampil atau siap dipesan. Barang yang sudah tidak dijual online dilewati.
     * `kurang` = stok tidak cukup, dihitung bersama untuk satuan lain dari barang yang sama.
     *
     * @param  array<int, int>  $isi
     */
    public static function susun(array $isi, Collection $katalog): Collection
    {
        $baris = $katalog->flatMap(fn ($b) => $b->satuan->filter(fn ($s) => isset($isi[$s->id]))->map(fn ($s) => (object) [
            'barang' => $b, 'satuan' => $s, 'jumlah' => $isi[$s->id], 'subtotal' => $s->harga * $isi[$s->id],
            'dasar' => Jumlah::keDasar($isi[$s->id], $s->faktor),
        ]))->sortBy(fn ($b) => array_search($b->satuan->id, array_keys($isi), true))->values();
        $diminta = $baris->groupBy('barang.id')->map(fn ($g) => $g->reduce(fn ($c, $b) => Jumlah::tambah($c, $b->dasar), '0'));

        // Bukan arrow function: each() berhenti begitu callback mengembalikan false, sehingga baris berikutnya tidak diperiksa.
        return $baris->each(function ($b) use ($diminta) {
            $b->kurang = Jumlah::banding($b->barang->stok, $diminta[$b->barang->id]) < 0;
        });
    }
}
