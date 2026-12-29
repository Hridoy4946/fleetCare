<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

/*
|--------------------------------------------------------------------------
| FleetCare application bootstrap (main branch layout)
|--------------------------------------------------------------------------
|
| Code lives in backend/ (app, config, database, routes) and Blade views in
| frontend/views. bootstrap/app.php, artisan and public/index.php forward
| here, so standard Laravel tooling keeps working from the project root.
|
*/

$app = Application::configure(basePath: dirname(__DIR__, 2))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        // Signed-in users who open /login go to their own home page, not the fleet dashboard.
        $middleware->redirectUsersTo('/');
        $middleware->alias(['fleet.operations' => \App\Http\Middleware\FleetOperations::class]);
        // Internal clients may only reach the booking portal (Feature 6).
        $middleware->appendToGroup('web', [\App\Http\Middleware\RestrictClientPortal::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Retain Laravel's default exception handling.
    })->create();

// Map Laravel's internal paths to the segregated backend/ architecture
$app->useAppPath(__DIR__.'/../app');
$app->useConfigPath(__DIR__.'/../config');
$app->useDatabasePath(__DIR__.'/../database');

return $app;
