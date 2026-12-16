<?php

namespace App\Support;

use RuntimeException;

final class Pin
{
    public static function kunci(string $pin): string
    {
        $pepper = config('tani99.pin_pepper');
        if (! $pepper) {
            throw new RuntimeException('PIN_PEPPER belum diisi di .env.');
        }

        return hash_hmac('sha256', $pin, $pepper);
    }

    public static function formatSah(string $pin): bool
    {
        return (bool) preg_match('/^\d{6}$/', $pin);
    }

    /** PIN yang terlalu mudah ditebak: semua sama (111111) atau berurutan (123456, 654321). */
    public static function terlaluMudah(string $pin): bool
    {
        if (count(array_unique(str_split($pin))) === 1) {
            return true;
        }

        return str_contains('0123456789', $pin) || str_contains('9876543210', $pin);
    }

    public static function acak(): string
    {
        do {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (self::terlaluMudah($pin));

        return $pin;
    }
}
