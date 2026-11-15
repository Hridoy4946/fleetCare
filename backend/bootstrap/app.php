<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__, 2))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['fleet.operations' => \App\Http\Middleware\FleetOperations::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Exception handler configuration
    })->create();

// Map Laravel's internal paths to the segregated architecture
$app->useAppPath(__DIR__.'/../app');
$app->useConfigPath(__DIR__.'/../config');
$app->useDatabasePath(__DIR__.'/../database');

return $app;