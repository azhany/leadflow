<?php

use App\Http\Middleware\EnsureSalesUser;
use App\Http\Middleware\InternalServiceAuth;
use App\Http\Middleware\RequestContext;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            RequestContext::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'internal.service' => InternalServiceAuth::class,
            'sales.auth' => EnsureSalesUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/demo/*') || $request->expectsJson(),
        );
    })->create();
