<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    public static function setupPath(): string
    {
        return getenv('CRM_DATABASE_CONFIG', true) ?: dirname(__DIR__, 2) . '/storage/database.local.json';
    }

    private static function path(): string
    {
        $setup = self::setupPath();
        return getenv('CRM_DATABASE_CONFIG', true) !== false || file_exists($setup) || is_link($setup)
            ? $setup : dirname(__DIR__, 2) . '/config/database.local.json';
    }

    public static function configured(): bool
    {
        $path = self::path();
        return getenv('CRM_DATABASE_CONFIG', true) !== false || file_exists($path) || is_link($path);
    }

    public static function connect(): PDO
    {
        try {
            $contents = @file_get_contents(self::path());
            if ($contents === false) { throw new RuntimeException('Database configuration is unavailable.', 503); }
            $config = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($config)) { throw new RuntimeException('Database configuration is invalid.', 503); }
            return self::connectWith($config);
        } catch (\JsonException) {
            throw new RuntimeException('Database storage is unavailable.', 503);
        }
    }

    public static function connectWith(#[\SensitiveParameter] array $config): PDO
    {
        if (!is_string($config['database'] ?? null) || !preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $config['database'])
            || !is_string($config['username'] ?? null) || $config['username'] === '' || !is_string($config['password'] ?? '')) {
            throw new RuntimeException('Database configuration is invalid.', 503);
        }
        if (array_key_exists('socket', $config)) {
            if (!is_string($config['socket']) || !str_starts_with($config['socket'], '/')
                || preg_match('/[;\x00-\x1f]/', $config['socket']) || isset($config['port'])) {
                throw new RuntimeException('Database socket configuration is invalid.', 503);
            }
            $address = 'unix_socket=' . $config['socket'];
        } else {
            $port = $config['port'] ?? 3306;
            if (!is_int($port) || $port < 1 || $port > 65535) {
                throw new RuntimeException('Database port configuration is invalid.', 503);
            }
            $address = 'host=127.0.0.1;port=' . $port;
        }
        try {
            return new PDO('mysql:' . $address . ';dbname=' . $config['database'] . ';charset=utf8mb4',
                $config['username'], $config['password'] ?? '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 5,
                    PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
                ]);
        } catch (\PDOException) {
            throw new RuntimeException('Database storage is unavailable.', 503);
        }
    }
}
