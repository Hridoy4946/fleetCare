<?php
namespace App\Support;
use MongoDB\Client;

/** Raw transactions share the same URI, credentials and options as Eloquent. */
class MongoConnection
{
    public static function client(?string $dsn = null, array $options = [], array $driverOptions = []): Client
    {
        $config = config('database.connections.mongodb');
        $dsn = $dsn ?: ($config['dsn'] ?? null);
        if (!$dsn) {
            $host = $config['host'] ?? '127.0.0.1';
            if (is_array($host)) $host = implode(',', $host);
            $dsn = 'mongodb://'.$host.':'.($config['port'] ?? 27017);
        }
        $configured = array_filter($config['options'] ?? [], fn($value) => $value !== null && $value !== '');
        foreach (['username','password'] as $key) {
            if (!empty($config[$key])) $configured[$key] = $config[$key];
        }
        return new Client($dsn, array_replace($configured, $options), $driverOptions);
    }
}
