<?php
declare(strict_types=1);

namespace App\Modules\Setup;

use App\Core\Database;
use App\Core\SampleData;
use App\Core\SetupAccess;
use App\Core\WorkspaceConfiguration;
use App\Modules\Applications\DemoApplications;
use App\Modules\Recruiting\DemoRecruitmentForms;
use App\Modules\Theme\ThemeSettings;
use App\Modules\Users\StaffUsers;
use PDO;
use PDOException;
use RuntimeException;

final class Installer
{
    public static function databaseSettings(#[\SensitiveParameter] array $input): array
    {
        $database = self::text($input, 'database', 64);
        $username = self::text($input, 'db_username', 128);
        if (!preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $database) || $username === '' || strcasecmp($username, 'root') === 0) {
            throw new RuntimeException('Enter the database name and a dedicated CRM database username.', 422);
        }
        $config = ['database' => $database, 'username' => $username, 'password' => self::password($input, 'db_password')];
        $socket = self::text($input, 'db_socket', 255);
        if ($socket !== '') {
            if (!str_starts_with($socket, '/') || str_contains($socket, ';')) {
                throw new RuntimeException('Enter an absolute MariaDB socket path.', 422);
            }
            $config['socket'] = $socket;
        } else {
            $port = filter_var($input['db_port'] ?? '3306', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($port === false) {
                throw new RuntimeException('Enter a valid local MariaDB port.', 422);
            }
            $config['port'] = $port;
        }
        return $config;
    }

    public static function install(#[\SensitiveParameter] array $input): void
    {
        if (!SetupAccess::authorized()) {
            throw new RuntimeException('Setup access expired. Unlock the wizard again.', 403);
        }
        foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
            if (!extension_loaded($extension)) {
                throw new RuntimeException('Enable PHP ' . $extension . ' in the CRM pool before continuing.', 503);
            }
        }
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('The PHP pool must support Argon2id password hashing.', 503);
        }
        $runtime = self::databaseSettings($input);
        $setupUser = self::text($input, 'setup_db_username', 128);
        $setupPassword = self::password($input, 'setup_db_password');
        if ($setupUser === '' && $setupPassword !== '') {
            throw new RuntimeException('Enter a setup database username with the setup database password.', 422);
        }
        $migration = $setupUser === '' ? $runtime : array_replace($runtime, ['username' => $setupUser, 'password' => $setupPassword]);
        $admin = array_intersect_key($input, array_flip(['first_name', 'last_name', 'username', 'email']));
        $adminPassword = self::password($input, 'admin_password');
        if ($adminPassword !== self::password($input, 'admin_confirmation')) {
            throw new RuntimeException('The administrator passwords do not match.', 422);
        }
        StaffUsers::validateBootstrap($admin, $adminPassword);
        $campus = self::text($input, 'site_name', 64);
        $privacy = self::text($input, 'privacy_email', 254);
        if ($privacy !== '' && !filter_var($privacy, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid privacy contact email or leave it blank.', 422);
        }

        $storage = dirname(SampleData::path());
        $lock = @fopen($storage . '/setup.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('PHP cannot write to the private storage directory.', 503);
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another setup request is running. Try again shortly.', 409);
            }
            clearstatcache();
            if (SetupAccess::installed()) {
                throw new RuntimeException('CoCampus is already installed. Open the sign-in page.', 409);
            }
            $databasePath = Database::setupPath();
            $saved = is_file($databasePath) ? @file_get_contents($databasePath) : false;
            if (is_link($databasePath) || (is_file($databasePath) && ($saved === false || json_decode($saved, true) !== $runtime))
                || (!is_file($databasePath) && getenv('CRM_DATABASE_CONFIG', true) === false && Database::configured())) {
                throw new RuntimeException('A different database configuration is already present. Setup will not replace it.', 409);
            }
            $state = $storage . '/setup-installation';
            $owner = is_file($state) ? (string) @file_get_contents($state) : bin2hex(random_bytes(32));
            if (!preg_match('/\A[a-f0-9]{64}\z/', $owner)) {
                throw new RuntimeException('The private setup state could not be read.', 503);
            }
            if (!is_file($state)) {
                self::write($state, $owner);
            }

            try {
                $runtimeDb = Database::connectWith($runtime);
                $migrationDb = $setupUser === '' ? $runtimeDb : Database::connectWith($migration);
            } catch (RuntimeException) {
                throw new RuntimeException('Could not connect to MariaDB. Check the database name, connection, users, and passwords.', 422);
            }
            InitialSchema::apply($migrationDb, $runtime['database'], $owner);
            self::verifyRuntimeAccount($runtimeDb);
            if ($saved === false) {
                self::write($databasePath, json_encode($runtime, JSON_THROW_ON_ERROR));
            }
            self::write(SampleData::path(), "Sample data disabled.\n");
            if (!WorkspaceConfiguration::available()) {
                $setupSession = $_SESSION;
                try {
                    $_SESSION = ['sample_data_disabled' => true];
                    DemoApplications::seed(SampleData::data());
                    DemoRecruitmentForms::seed();
                    WorkspaceConfiguration::initialize(WorkspaceConfiguration::capture());
                } finally {
                    $_SESSION = $setupSession;
                }
            }
            $theme = ThemeSettings::current();
            ThemeSettings::save(['theme_revision' => ThemeSettings::revision(), 'site_name' => $campus,
                'privacy_email' => $privacy, 'palette' => $theme['palette']]);
            StaffUsers::bootstrap($admin, $adminPassword);
            // StaffUsers also writes its own independent authentication marker.
            self::write($storage . '/setup-complete', "CoCampus installed.\n");
        } finally {
            fclose($lock);
        }
    }

    private static function verifyRuntimeAccount(PDO $db): void
    {
        try {
            $db->beginTransaction();
            $db->query('SELECT id FROM recruitment_event_plan_lock WHERE id = 1')->fetchColumn();
            $db->query('SELECT id FROM people LIMIT 0');
            $key = random_bytes(32);
            $db->prepare('INSERT INTO applicant_rate_limits (bucket_key, attempts, expires_at) VALUES (?, 0, 0)')->execute([$key]);
            $db->prepare('UPDATE applicant_rate_limits SET attempts = 1 WHERE bucket_key = ?')->execute([$key]);
            $db->prepare('DELETE FROM applicant_rate_limits WHERE bucket_key = ?')->execute([$key]);
        } catch (PDOException) {
            throw new RuntimeException('The saved CRM database user needs SELECT, INSERT, UPDATE, and DELETE on this database.', 422);
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    }

    private static function text(#[\SensitiveParameter] array $input, string $key, int $limit): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new RuntimeException('Check the length and format of the setup fields.', 422);
        }
        return trim($value);
    }

    private static function password(#[\SensitiveParameter] array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen($value) > 1024 || str_contains($value, "\0")) {
            throw new RuntimeException('A password contains unsupported characters or is too long.', 422);
        }
        return $value;
    }

    private static function write(string $path, #[\SensitiveParameter] string $contents): void
    {
        $directory = dirname($path);
        $temporary = @tempnam($directory, 'setup-');
        try {
            if ($temporary === false || realpath(dirname($temporary)) !== realpath($directory) || is_link($path)
                || !@chmod($temporary, 0600) || @file_put_contents($temporary, $contents) !== strlen($contents)
                || !@rename($temporary, $path)) {
                throw new RuntimeException('Setup could not save private files. Check the PHP pool’s storage permissions.', 503);
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
