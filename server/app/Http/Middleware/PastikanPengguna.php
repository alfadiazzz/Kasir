<?php

namespace App\Http\Middleware;

use App\Models\Pengguna;
use App\Support\Konteks;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/** Request harus membawa token pengguna (hasil login PIN) dari perangkat yang masih aktif. */
class PastikanPengguna
{
    public function handle(Request $request, Closure $next)
    {
        $pengguna = $request->user();
        $token = $pengguna?->currentAccessToken();
        $perangkat = $token?->perangkat;

        if (! $pengguna instanceof Pengguna || ! $pengguna->aktif || ! $perangkat || $perangkat->dicabut()) {
            throw new AuthenticationException('Sesi berakhir. Silakan masuk lagi dengan PIN.');
        }

        $k = Konteks::saat();
        $k->pengguna = $pengguna;
        $k->perangkat = $perangkat;
        $k->ip = $request->ip();

        if (! $perangkat->terakhir_aktif || $perangkat->terakhir_aktif->lt(now()->subMinute())) {
            $perangkat->forceFill(['terakhir_aktif' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
