<?php
declare(strict_types=1);

use App\Core\SampleData;
use App\Core\SetupAccess;
use App\Modules\Setup\Installer;

require dirname(__DIR__) . '/src/helpers.php';
require dirname(__DIR__) . '/src/Core/StaffAuth.php';
require dirname(__DIR__) . '/src/Core/SampleData.php';
require dirname(__DIR__) . '/src/Core/SetupAccess.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$key = SetupAccess::key();
if ($key === '' || SetupAccess::installed()) {
    http_response_code(404);
    exit('Page not found.');
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

require dirname(__DIR__) . '/src/Core/Database.php';
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/modules/Theme/ThemeSettings.php';
require dirname(__DIR__) . '/modules/Setup/InitialSchema.php';
require dirname(__DIR__) . '/modules/Setup/Installer.php';

umask(0077);
$directory = dirname(SampleData::path()) . '/setup-sessions';
if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory))) {
    http_response_code(503);
    exit('Setup cannot write to the private storage directory. Check the PHP pool’s permissions.');
}
session_save_path($directory);
session_name('cocampus_setup');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/setup.php', 'secure' => true]);
if (!session_start()) {
    http_response_code(503);
    exit('Setup could not start its private session.');
}

$_SESSION['setup_csrf'] ??= bin2hex(random_bytes(32));
$unlocked = SetupAccess::authorize($key, $_SESSION['setup_proof'] ?? null, $_SESSION['setup_expires'] ?? null);
$error = '';
$values = [];
if ($method === 'POST') {
    try {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['setup_csrf'], $_POST['csrf'])) {
            throw new RuntimeException('This setup form expired. Reload the page and try again.', 403);
        }
        if (($_POST['action'] ?? '') === 'unlock') {
            $candidate = $_POST['setup_key'] ?? '';
            if (!is_string($candidate) || strlen($candidate) > 128 || !hash_equals($key, $candidate)) {
                throw new RuntimeException('The setup key is incorrect.', 403);
            }
            session_regenerate_id(true);
            $_SESSION = ['setup_proof' => hash('sha256', $key), 'setup_expires' => time() + 1200, 'setup_csrf' => bin2hex(random_bytes(32))];
            header('Location: ./setup.php', true, 303);
            exit;
        }
        if (($_POST['action'] ?? '') !== 'install' || !$unlocked) {
            throw new RuntimeException('Unlock the setup wizard first.', 403);
        }
        foreach (['database', 'db_username', 'db_socket', 'db_port', 'setup_db_username',
            'first_name', 'last_name', 'username', 'email', 'site_name', 'privacy_email'] as $name) {
            if (is_string($_POST[$name] ?? null) && strlen($_POST[$name]) <= 255) {
                $values[$name] = $_POST[$name];
            }
        }
        Installer::install($_POST);
        $_SESSION = [];
        session_destroy();
        header('Location: ./login.php', true, 303);
        exit;
    } catch (PDOException) {
        http_response_code(503);
        $error = 'Database setup stopped. Check the MariaDB connection and setup account permissions, then retry.';
    } catch (RuntimeException $failure) {
        $status = $failure->getCode();
        http_response_code(in_array($status, [403, 409, 422, 503], true) ? $status : 503);
        $error = $failure->getMessage();
        if (SetupAccess::installed()) {
            header('Location: ./login.php', true, 303);
            exit;
        }
    } catch (Throwable $failure) {
        error_log('CoCampus setup failed: ' . get_class($failure));
        http_response_code(503);
        $error = 'Setup could not finish. Check the PHP error log and retry from this page.';
    }
}
require dirname(__DIR__) . '/modules/Setup/views/index.php';
