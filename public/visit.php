<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/helpers.php';
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
require dirname(__DIR__) . '/src/Core/SampleData.php';
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/EventPlans.php';
require dirname(__DIR__) . '/modules/Theme/ThemeSettings.php';

use App\Core\CrmModules;
use App\Core\DemoAccess;
use App\Core\SampleData;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Recruiting\DemoRecruitment;
use App\Modules\Recruiting\EventPlans;
use App\Modules\Theme\ThemeSettings;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
if (!DemoAccess::isLocalPreview()) { http_response_code(404); exit('Page not found.'); }
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST'); http_response_code(405); exit('Method not allowed.');
}
try {
    if (!CrmModules::enabled('recruitment')) { http_response_code(404); exit('Page not found.'); }
    DemoAccess::start();
    SampleData::apply();
    // Match the public-facing projection to persisted event definitions and fictional fixtures.
    $events = EventPlans::upcoming(SampleData::data()['events'] + EventPlans::forVisitorPreview());
    $id = $_GET['event'] ?? '';
    if (!is_string($id) || ($id !== '' && !isset($events[$id]))) { http_response_code(404); exit('Event not found.'); }
    $event = $events[$id] ?? null;
    $errors = [];
    if ($method === 'POST') {
        if (!DemoAccess::verifyToken($_POST['csrf'] ?? null)) { http_response_code(403); exit('Reload the event page before signing up.'); }
        if ($event === null) { http_response_code(404); exit('Event not found.'); }
        try {
            DemoRecruitment::registerEvent($id, $event, $_POST);
            $_SESSION['visit_receipt'] = $id;
            header('Location: ./visit.php?event=' . rawurlencode($id), true, 303);
            exit;
        } catch (ApplicationValidation $error) {
            $errors = $error->errors;
            http_response_code(422);
        }
    }
    $confirmed = ($_SESSION['visit_receipt'] ?? null) === $id;
    if ($confirmed) { unset($_SESSION['visit_receipt']); }
    $value = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
} catch (RuntimeException) {
    http_response_code(503); exit('Event registration is temporarily unavailable.');
}
require dirname(__DIR__) . '/modules/Recruiting/views/visit.php';
