<?php

use App\Http\Middleware\AkunAktif;
use App\Http\Middleware\CatatAktivitas;
use App\Http\Middleware\LayananOutlet;
use App\Http\Middleware\OutletAktif;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => RoleMiddleware::class, 'layanan' => LayananOutlet::class, 'medis' => \App\Http\Middleware\TenagaKesehatan::class]);
        // Outlet aktif dari sesi harus ditetapkan sebelum route model binding (data ber-scope outlet)
        // Akun nonaktif / password diganti → sesi lama berakhir (lihat AkunAktif)
        $middleware->web(append: [AkunAktif::class, OutletAktif::class, CatatAktivitas::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, OutletAktif::class);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
