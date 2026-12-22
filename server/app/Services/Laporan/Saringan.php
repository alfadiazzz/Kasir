<?php

namespace App\Services\Laporan;

use Carbon\CarbonInterface;

/** Filter laporan yang sudah divalidasi. `$sebelum` = awal hari setelah `sampai`. */
final readonly class Saringan
{
    public function __construct(
        public CarbonInterface $dari, public CarbonInterface $sebelum,
        public ?int $lokasi, public ?int $kategori, public bool $lihatModal,
    ) {}

    /** @return list<string> Y-m-d setiap hari di periode ini */
    public function hari(): array
    {
        $hasil = [];
        for ($h = $this->dari->copy(); $h < $this->sebelum; $h = $h->copy()->addDay()) {
            $hasil[] = $h->toDateString();
        }

        return $hasil;
    }
}
