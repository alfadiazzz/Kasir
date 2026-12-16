<?php

use App\Exceptions\AturanBisnisException;
use App\Http\Middleware\Idempotensi;
use App\Http\Middleware\PastikanPengguna;
use App\Http\Middleware\PastikanPerangkat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'pengguna' => PastikanPengguna::class,
            'perangkat' => PastikanPerangkat::class,
            'idempotensi' => Idempotensi::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
        $exceptions->dontReport([AturanBisnisException::class]);

        // Semua galat berbentuk {"pesan": "...", "galat": {...}} dalam Bahasa Indonesia (desain.md §6).
        $json = fn (string $pesan, int $status, array $tambahan = []) => response()->json(['pesan' => $pesan] + $tambahan, $status);

        $exceptions->render(fn (AturanBisnisException $e) => $json($e->getMessage(), $e->status, $e->data ? ['data' => $e->data] : []));
        $exceptions->render(fn (ValidationException $e) => $json(collect($e->errors())->flatten()->first() ?? 'Data tidak valid.', 422, ['galat' => $e->errors()]));
        $exceptions->render(fn (AuthenticationException $e) => $json($e->getMessage() === 'Unauthenticated.' ? 'Sesi berakhir. Silakan masuk lagi.' : $e->getMessage(), 401));
        $exceptions->render(fn (AuthorizationException|AccessDeniedHttpException $e) => $json('Anda tidak punya akses untuk tindakan ini.', 403));
        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e) => $json('Data tidak ditemukan.', 404));
        $exceptions->render(fn (ThrottleRequestsException $e) => $json('Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.', 429));
        $exceptions->render(function (Throwable $e) use ($json) {
            if ($e instanceof HttpExceptionInterface) {
                return $json('Permintaan tidak dapat diproses.', $e->getStatusCode());
            }
            if (config('app.debug')) {
                return null; // tampilkan detail saat pengembangan
            }

            return $json('Terjadi kesalahan di server. Coba lagi sebentar lagi.', 500);
        });
    })->create();
