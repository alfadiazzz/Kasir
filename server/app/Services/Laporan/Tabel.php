<?php

namespace App\Services\Laporan;

use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/** Satu tabel laporan: dikirim per halaman ke aplikasi, seluruhnya ke Excel. */
final class Tabel
{
    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $kolom  [kunci, judul, tipe]; tipe: teks, rupiah, angka, jumlah (desimal), persen, tanggal, waktu
     * @param  Collection|Builder|EloquentBuilder  $sumber  query harus sudah berurutan
     * @param  Closure|null  $ubah  baris sumber → array berkunci kolom
     */
    public function __construct(
        public string $kunci, public string $judul, public array $kolom,
        private Collection|Builder|EloquentBuilder $sumber, private ?Closure $ubah = null,
    ) {}

    public function jumlahBaris(): int
    {
        return $this->sumber instanceof Builder ? $this->sumber->getCountForPagination() : $this->sumber->count();
    }

    public function halaman(int $ke, int $per): Collection
    {
        $baris = $this->sumber instanceof Collection ? $this->sumber->forPage($ke, $per) : (clone $this->sumber)->forPage($ke, $per)->get();

        return ($this->ubah ? $baris->map($this->ubah) : $baris)->values();
    }

    /** @return iterable<array> semua baris tanpa memuat semuanya ke memori */
    public function semua(): iterable
    {
        $baris = match (true) {
            $this->sumber instanceof EloquentBuilder => (clone $this->sumber)->reorder()->lazyByIdDesc(1000),
            $this->sumber instanceof Builder => (clone $this->sumber)->cursor(),
            default => $this->sumber,
        };

        return $this->ubah ? $baris->map($this->ubah) : $baris;
    }
}
