<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Register route middleware (alias)
        $middleware->alias([
            'customer.check' => \App\Http\Middleware\CheckCustomer::class,
            'karyawan.check' => \App\Http\Middleware\CheckKaryawan::class,
            'admin.check' => \App\Http\Middleware\CheckAdmin::class,
            'jam.operasional' => \App\Http\Middleware\JamOperasional::class,
        ]);

        // Tambahkan middleware untuk Sanctum
        $middleware->api(prepend: [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);
        
        $middleware->api(append: [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api', // ✅ AKTIFKAN KEMBALI
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->withProviders([
        App\Providers\RateLimitServiceProvider::class,
    ])
    ->create();