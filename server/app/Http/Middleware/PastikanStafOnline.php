<?php

namespace App\Http\Middleware;

use App\Models\Pengguna;
use App\Models\TokenAkses;
use App\Support\Konteks;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Halaman /staf: token pengguna hasil login PIN disimpan di sesi browser. Tokennya dicek setiap request,
 * jadi perangkat yang dicabut atau akun yang dinonaktifkan langsung kehilangan akses.
 */
class PastikanStafOnline
{
    public function handle(Request $request, Closure $next)
    {
        $token = TokenAkses::findToken((string) $request->session()->get('token_staf'));
        $pengguna = $token?->tokenable;
        if (! $pengguna instanceof Pengguna || ! $pengguna->aktif || $token->expires_at?->isPast() || ! $token->perangkat || $token->perangkat->dicabut()) {
            $request->session()->forget('token_staf');

            return redirect()->route('staf.masuk');
        }
        abort_unless(Gate::forUser($pengguna)->allows('pesanan_online.kelola'), 403);

        $k = Konteks::saat();
        $k->pengguna = $pengguna;
        $k->perangkat = $token->perangkat;
        $k->ip = $request->ip();
        view()->share('petugas', $pengguna);

        return $next($request);
    }
}
