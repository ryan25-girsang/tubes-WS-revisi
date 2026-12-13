<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // Satu berkas route per halaman supaya lima orang bisa bekerja
        // bersamaan tanpa menyentuh baris yang sama.
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/home.php',
            __DIR__.'/../routes/catalog.php',
            __DIR__.'/../routes/museum.php',
            __DIR__.'/../routes/search.php',
            __DIR__.'/../routes/ask.php',
            __DIR__.'/../routes/peta.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
