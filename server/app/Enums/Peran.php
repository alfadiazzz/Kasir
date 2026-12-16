<?php

namespace App\Enums;

enum Peran: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Staf = 'staf';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin pusat',
            self::Staf => 'Staf operasional',
        };
    }
}
