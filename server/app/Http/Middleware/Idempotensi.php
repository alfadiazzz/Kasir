<?php

namespace App\Http\Middleware;

use App\Exceptions\AturanBisnisException;
use App\Models\KunciIdempotensi;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengiriman ulang request yang sama (header Idempotency-Key) tidak diproses dua kali (K-112).
 * - kunci + isi sama, sudah selesai → respons tersimpan dikembalikan (header Idempotent-Replay: true)
 * - kunci sama, isi beda → 409
 * - kunci sama, masih diproses → 409 dengan data.kode = "sedang_diproses" (klien menunggu lalu mencoba lagi dengan kunci sama, K-319)
 * - kunci sama, isi beda → data.kode = "kunci_dipakai" (ditolak, bukan untuk dicoba ulang)
 * Hanya respons sukses (2xx) yang disimpan; selain itu kunci dilepas agar bisa dicoba ulang.
 * Pakai `idempotensi:wajib` untuk rute yang wajib membawa kunci.
 */
class Idempotensi
{
    public function handle(Request $request, Closure $next, string $mode = 'opsional'): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        $kunci = $request->header('Idempotency-Key');
        // Middleware bisa terpasang dua kali (grup + `idempotensi:wajib` di rute); proses sekali saja.
        if ($request->attributes->get('idempotensi_diproses')) {
            if ($kunci === null && $mode === 'wajib') {
                throw new AturanBisnisException('Header Idempotency-Key wajib dikirim untuk tindakan ini.', 400);
            }

            return $next($request);
        }
        $request->attributes->set('idempotensi_diproses', true);
        if ($kunci === null) {
            if ($mode === 'wajib') {
                throw new AturanBisnisException('Header Idempotency-Key wajib dikirim untuk tindakan ini.', 400);
            }

            return $next($request);
        }
        if (! Str::isUuid($kunci)) {
            throw new AturanBisnisException('Idempotency-Key harus berupa UUID.', 400);
        }

        $user = $request->user();
        $pemilik = $user?->currentAccessToken()?->perangkat_id
            ? 'perangkat:'.$user->currentAccessToken()->perangkat_id
            : ($user ? class_basename($user).':'.$user->getKey() : 'anon:'.$request->ip());
        $hash = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent().json_encode($request->allFiles() ? array_keys($request->allFiles()) : []));

        try {
            $catatan = KunciIdempotensi::create([
                'kunci' => $kunci, 'pemilik' => $pemilik, 'rute' => $request->method().' '.$request->path(), 'hash_isi' => $hash, 'dibuat_pada' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $lama = KunciIdempotensi::where('pemilik', $pemilik)->where('kunci', $kunci)->firstOrFail();
            if ($lama->hash_isi !== $hash) {
                throw new AturanBisnisException('Idempotency-Key ini sudah dipakai untuk permintaan lain.', 409, ['kode' => 'kunci_dipakai']);
            }
            if ($lama->status_respons === null) {
                throw new AturanBisnisException('Permintaan yang sama sedang diproses. Tunggu sebentar.', 409, ['kode' => 'sedang_diproses']);
            }

            return new JsonResponse(json_decode($lama->isi_respons, true), $lama->status_respons, ['Idempotent-Replay' => 'true']);
        }

        try {
            $respons = $next($request);
        } catch (\Throwable $e) {
            $catatan->delete();
            throw $e;
        }

        if ($respons->isSuccessful()) {
            $catatan->update(['status_respons' => $respons->getStatusCode(), 'isi_respons' => $respons->getContent()]);
        } else {
            $catatan->delete();
        }

        return $respons;
    }
}
