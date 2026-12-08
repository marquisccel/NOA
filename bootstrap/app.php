<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Di belakang proxy (Vercel, Render) alamat dan skema asli datang lewat header X-Forwarded-*.
        // Daftar proxy tepercaya diatur di AppServiceProvider dari config('noa.proxy_tepercaya') (tetap berlaku saat config di-cache).
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'peternak' => \App\Http\Middleware\EnsurePeternak::class,
            'tolak.demo' => \App\Http\Middleware\TolakAkunDemo::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\EnsureAkunAktif::class,
            \App\Http\Middleware\HeaderKeamanan::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Dua permintaan bersamaan yang menulis data unik yang sama: indeks basis data menolak yang kedua. Tampilkan pesan ramah, bukan galat 500.
        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return back()->withInput()->with('peringatan', 'Data yang sama baru saja tersimpan. Muat ulang halaman, lalu periksa catatan Anda.');
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
