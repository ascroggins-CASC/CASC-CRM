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
        return self::connectWith(self::configuration());
    }

    private static function configuration(): array
    {
        try {
            $contents = @file_get_contents(self::path());
            if ($contents === false) { throw new RuntimeException('Database configuration is unavailable.', 503); }
            $config = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($config)) { throw new RuntimeException('Database configuration is invalid.', 503); }
            return $config;
        } catch (\JsonException) {
            throw new RuntimeException('Database configuration is invalid.', 503);
        }
    }

    public static function connectWith(#[\SensitiveParameter] array $config): PDO
    {
        try { return self::open($config); }
        catch (\PDOException) { throw new RuntimeException('Database storage is unavailable.', 503); }
    }

    public static function checkMigrations(): array
    {
        if (!self::configured()) {
            return ['message' => 'No database configuration was found for this installation.', 'journal' => null];
        }
        try { $config = self::configuration(); }
        catch (RuntimeException $error) { return ['message' => $error->getMessage(), 'journal' => null]; }
        if (!class_exists(PDO::class) || !in_array('mysql', PDO::getAvailableDrivers(), true)) {
            return ['message' => 'The PHP worker is missing the PDO MySQL driver (pdo_mysql).', 'journal' => null];
        }
        try { $db = self::open($config); }
        catch (RuntimeException $error) {
            if (!$error instanceof \PDOException) { return ['message' => $error->getMessage(), 'journal' => null]; }
            $message = match ((int) ($error->errorInfo[1] ?? $error->getCode())) {
                1044, 1045, 1698 => 'MariaDB refused access. Check the saved account, password, and database grants.',
                1049 => 'MariaDB could not find the configured database.',
                2002, 2003 => 'The PHP worker could not reach MariaDB. Check the service and configured socket or TCP port.',
                default => 'The PHP worker could not connect to MariaDB. Check the server logs for details.',
            };
            return ['message' => $message, 'journal' => null];
        }
        try {
            $journal = $db->query("SELECT entry_name, entry_value FROM cocampus_installation WHERE entry_name <> 'installation'")
                ->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\PDOException $error) {
            $message = match ((int) ($error->errorInfo[1] ?? $error->getCode())) {
                1146 => 'Database connected. The CoCampus migration journal is missing.',
                1142, 1143 => 'Database connected. The saved account cannot read the migration journal.',
                default => 'Database connected. The migration journal could not be read.',
            };
            return ['message' => $message, 'journal' => null];
        }
        return ['message' => 'Database connected. The migration journal was read.', 'journal' => $journal];
    }

    private static function open(#[\SensitiveParameter] array $config): PDO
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
        return new PDO('mysql:' . $address . ';dbname=' . $config['database'] . ';charset=utf8mb4',
            $config['username'], $config['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ]);
    }
}
