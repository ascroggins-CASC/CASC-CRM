<?php
declare(strict_types=1);

namespace App\Modules\Setup;

use PDO;
use PDOException;
use RuntimeException;

/** Applies the shipped baseline only to an empty schema or a setup this checkout started. */
final class InitialSchema
{
    private const TABLE = 'cocampus_installation';
    private const BASELINE = [
        '001_recruitment_prospects.sql', '002_module_forms.sql', '003_staff_accounts.sql',
        '004_employment_outcomes.sql', '005_recruitment_events.sql', '006_applicant_accounts.sql',
        '007_applicant_email_registration.sql',
    ];

    public static function apply(PDO $db, string $database, string $installation): void
    {
        if (!str_contains(strtolower($db->getAttribute(PDO::ATTR_SERVER_VERSION)), 'mariadb')) {
            throw new RuntimeException('Choose a MariaDB database for this installation.', 422);
        }

        $lock = 'cocampus-init:' . substr(hash('sha256', strtolower($database)), 0, 48);
        $acquire = $db->prepare('SELECT GET_LOCK(?, 5)');
        $acquire->execute([$lock]);
        if ((int) $acquire->fetchColumn() !== 1) {
            throw new RuntimeException('Another setup is using this database. Try again shortly.', 409);
        }
        try {
            self::applyWithLock($db, $installation);
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lock]);
        }
    }

    private static function applyWithLock(PDO $db, string $installation): void
    {
        $objects = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
        if ($objects !== [] && !in_array(self::TABLE, $objects, true)) {
            throw new RuntimeException('This database already contains tables. Choose an empty database dedicated to CoCampus.', 409);
        }
        if ($objects === []) {
            $db->exec('CREATE TABLE cocampus_installation (
                entry_name VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                entry_value CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
            ) ENGINE=InnoDB');
        }
        $journal = $db->query('SELECT entry_name, entry_value FROM cocampus_installation')->fetchAll(PDO::FETCH_KEY_PAIR);
        $record = $db->prepare('INSERT INTO cocampus_installation (entry_name, entry_value) VALUES (?, ?)');
        if ($journal === [] && count($objects) <= 1) {
            $record->execute(['installation', $installation]);
            $journal['installation'] = $installation;
        }
        if (!hash_equals($installation, $journal['installation'] ?? '')) {
            throw new RuntimeException('This database belongs to another installation. Choose an empty database.', 409);
        }

        foreach (self::BASELINE as $file) {
            $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/' . $file);
            if ($sql === false) {
                throw new RuntimeException('The release is missing a database migration.', 503);
            }
            $checksum = hash('sha256', str_replace("\r\n", "\n", $sql));
            if (isset($journal[$file])) {
                if (!hash_equals($checksum, $journal[$file])) {
                    throw new RuntimeException('A migration changed after setup started. Return to the original release before retrying.', 409);
                }
                continue;
            }
            try {
                foreach (self::statements($sql) as $statement) {
                    $db->exec($statement);
                }
                $record->execute([$file, $checksum]);
            } catch (PDOException) {
                throw new RuntimeException('Could not apply ' . $file . '. Check the setup account’s database privileges, then retry.', 422);
            }
        }
    }

    /** The baseline uses single SQL statements terminated at the end of the line and no routines. */
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/^[ \t]*--[^\r\n]*/m', '', $sql);
        $statements = preg_split('/;[ \t]*(?:\r?\n|\z)/', $sql);
        if (trim(array_pop($statements)) !== '') {
            throw new RuntimeException('An installation migration has an unterminated statement.', 503);
        }
        return array_map(static function (string $statement): string {
            $statement = trim($statement);
            // MariaDB commits DDL immediately. Each baseline statement must be safe to replay.
            return match (true) {
                str_starts_with($statement, 'CREATE TABLE ') =>
                    preg_replace('/\ACREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $statement),
                str_starts_with($statement, 'CREATE SQL SECURITY INVOKER VIEW ') =>
                    preg_replace('/\ACREATE SQL SECURITY INVOKER VIEW /', 'CREATE SQL SECURITY INVOKER VIEW IF NOT EXISTS ', $statement),
                str_starts_with($statement, 'ALTER TABLE ') =>
                    str_replace('ADD COLUMN ', 'ADD COLUMN IF NOT EXISTS ', $statement),
                $statement === 'INSERT INTO recruitment_event_plan_lock (id) VALUES (1)' =>
                    $statement . ' ON DUPLICATE KEY UPDATE id = VALUES(id)',
                default => throw new RuntimeException('An installation migration contains an unsupported statement.', 503),
            };
        }, $statements);
    }
}
