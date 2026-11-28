<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | Most templating systems load templates from disk. Here we map Laravel's
    | template resolver to search the dedicated root `frontend/views` directory.
    |
    */

    'paths' => [
        base_path('frontend/views'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | This option determines where for the compiled Blade templates will be
    | stored for your application. Typically, this is within storage.
    |
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        realpath(storage_path('framework/views'))
    ),

];

