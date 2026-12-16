<?php

namespace App\Enums;

/** Tingkat harga (prd.md §7.4). */
enum Tingkat: string
{
    case Eceran = 'eceran';
    case Langganan = 'langganan';
    case Grosir = 'grosir';

    public function label(): string
    {
        return match ($this) {
            self::Eceran => 'Eceran',
            self::Langganan => 'Langganan',
            self::Grosir => 'Grosir/Kios',
        };
    }

    public function kolom(): string
    {
        return 'harga_'.$this->value;
    }
}
