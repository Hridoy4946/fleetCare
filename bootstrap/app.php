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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['fleet.operations' => \App\Http\Middleware\FleetOperations::class]);
        // FleetCare uses the default Laravel 'web' and 'api' middleware groups.
        $middleware->appendToGroup('web', [\App\Http\Middleware\RestrictClientPortal::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Retain Laravel's default exception handling.
    })->create();
