<?php

namespace App\Http\Middleware;

use App\Models\Perangkat;
use App\Support\Konteks;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/** Request harus membawa token perangkat terdaftar (dipakai sebelum login PIN). */
class PastikanPerangkat
{
    public function handle(Request $request, Closure $next)
    {
        $perangkat = $request->user();
        if (! $perangkat instanceof Perangkat || ! $perangkat->terdaftar() || $perangkat->dicabut()) {
            throw new AuthenticationException('Perangkat ini belum terdaftar atau sudah dicabut. Hubungi owner/admin.');
        }
        $k = Konteks::saat();
        $k->perangkat = $perangkat;
        $k->ip = $request->ip();

        return $next($request);
    }
}
