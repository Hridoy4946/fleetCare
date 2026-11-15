<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    */
    'default' => env('DB_CONNECTION', 'mongodb'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    */
    'connections' => [

        // ---------------------------------------------------------------
        // MongoDB — primary FleetCare data store
        // Package: mongodb/laravel-mongodb  ^4.x
        // ---------------------------------------------------------------
        'mongodb' => [
            'driver'   => 'mongodb',
            'host'     => env('DB_HOST', '127.0.0.1'),
            'port'     => (int) env('DB_PORT', 27017),
            'database' => env('DB_DATABASE', 'fleetcare'),
            'username' => env('DB_USERNAME') ?: null,
            'password' => env('DB_PASSWORD') ?: null,
            'options'  => [
                // Replica-set name (leave blank for standalone)
                ...(env('DB_REPLICA_SET') ? ['replicaSet' => env('DB_REPLICA_SET')] : []),

                // TLS / SSL
                ...(env('DB_TLS') !== null ? ['tls' => (bool) env('DB_TLS')] : []),
                ...(env('DB_TLS_CA_FILE') ? ['tlsCAFile' => env('DB_TLS_CA_FILE')] : []),

                // Auth source (default: same as database)
                'authSource' => env('DB_AUTH_SOURCE', 'admin'),

                // Read / write concern
                'readPreference' => env('DB_READ_PREFERENCE', 'primary'),
            ],
            // DSN override — takes precedence over individual fields above
            'dsn' => env('MONGODB_URI') ?: (env('DB_DSN') ?: null),
        ],

        // ---------------------------------------------------------------
        // SQLite — used ONLY for testing / queue / cache drivers
        // ---------------------------------------------------------------
        'sqlite' => [
            'driver'                  => 'sqlite',
            'url'                     => env('DATABASE_URL'),
            'database'                => env('DB_SQLITE_DATABASE', database_path('database.sqlite')),
            'prefix'                  => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    | NOTE: MongoDB collections are schema-less. Migrations are still used
    | for index management via Blueprint macros from laravel-mongodb.
    */
    'migrations' => [
        'table'  => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases (Sessions / Cache / Queues)
    |--------------------------------------------------------------------------
    */
    'redis' => [
        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix'  => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'fleetcare'), '_') . '_database_'),
        ],

        'default' => [
            'url'      => env('REDIS_URL'),
            'host'     => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port'     => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url'      => env('REDIS_URL'),
            'host'     => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port'     => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],
    ],

];
