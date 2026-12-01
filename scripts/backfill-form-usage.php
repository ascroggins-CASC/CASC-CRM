<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
use App\Core\WorkspaceConfiguration as Config;
use App\Core\FormUsage;
if (!Config::available()) { exit("No shared configuration to migrate.\n"); }
ini_set('session.use_cookies', '0'); ini_set('session.gc_probability', '0'); session_start();
$usage = [];
foreach (array_merge(glob(dirname(__DIR__) . '/storage/staff-sessions-*/sess_*') ?: [], glob(dirname(__DIR__) . '/storage/demo-sessions/sess_*') ?: [], glob(dirname(__DIR__) . '/storage/lan-demo-sessions/sess_*') ?: []) as $file) {
    $_SESSION = [];
    if (!session_decode((string) file_get_contents($file))) { continue; }
    FormUsage::backfill($_SESSION);
    $usage = array_replace_recursive($usage, $_SESSION['form_usage'] ?? []);
}
$_SESSION = []; Config::load();
$_SESSION['form_usage'] = array_replace_recursive($_SESSION['form_usage'] ?? [], $usage);
Config::commit(); session_abort();
echo "Form usage protection saved privately. No forms or records were deleted.\n";
