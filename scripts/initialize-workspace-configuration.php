<?php
declare(strict_types=1);
// Native-only migration: definitions and reference choices, never records or credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/modules/Users/StaffUsers.php';
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
use App\Core\WorkspaceConfiguration as Config;
use App\Modules\Users\StaffUsers;
if (Config::available() || is_file(Config::path() . '.enabled')) { exit("Shared configuration already exists; nothing was replaced.\n"); }
ini_set('session.use_cookies', '0');
ini_set('session.gc_probability', '0');
session_start();
$best = []; $bestScore = -1;
$directory = dirname(StaffUsers::path()) . '/staff-sessions-' . substr(hash('sha256', StaffUsers::path()), 0, 12);
foreach (glob($directory . '/sess_*') ?: [] as $file) {
    $_SESSION = [];
    if (!session_decode((string) file_get_contents($file))) { continue; }
    $auth = $_SESSION['staff_auth'] ?? [];
    $user = is_string($auth['id'] ?? null) ? StaffUsers::get($auth['id']) : null;
    if (!$user || !$user['active'] || !in_array('admin', $user['roles'], true) || ($auth['version'] ?? null) !== $user['auth_version']) { continue; }
    $score = count($_SESSION['validation_lists'] ?? []) * 100 + count($_SESSION['application_demo']['forms'] ?? []) + count($_SESSION['recruitment_forms'] ?? []);
    if ($score > $bestScore) { $best = $_SESSION; $bestScore = $score; }
}
$_SESSION = $best;
\App\Modules\Applications\DemoApplications::seed(require dirname(__DIR__) . '/src/Demo/data.php');
\App\Modules\Recruiting\DemoRecruitmentForms::seed();
$config = Config::capture();
Config::initialize($config);
session_abort();
echo 'Shared configuration initialized: ' . count($config['validation_lists']) . " validation lists. Existing definitions were preserved where available.\n";
echo "Only definitions and choice-usage protection were saved. No campus records or API requests were changed.\n";
