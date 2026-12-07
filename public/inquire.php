<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/helpers.php';
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
require dirname(__DIR__) . '/src/Core/DraftRecovery.php';
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/modules/Theme/ThemeSettings.php';
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
require_once dirname(__DIR__) . '/src/Core/SampleData.php';
use App\Core\DemoAccess;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Recruiting\DemoRecruitment;
use App\Modules\Recruiting\DemoRecruitmentForms;

// Visitor experience for local testing only. This does not authorize production intake.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if (!DemoAccess::isLocalPreview()) { http_response_code(404); exit('Page not found.'); }
if (!\App\Core\CrmModules::enabled('recruitment')) { http_response_code(403); exit('Recruitment is currently disabled.'); }
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)) {
    header('Allow: GET, POST'); http_response_code(405); exit('Method not allowed.');
}
DemoAccess::start();
\App\Core\SampleData::apply();
try { \App\Core\WorkspaceConfiguration::load(); }
catch (\RuntimeException) { http_response_code(503); exit('Inquiry forms are temporarily unavailable.'); }
$defaultForm = array_key_first(DemoRecruitmentForms::forms());
if ($defaultForm === null) { http_response_code(404); exit('Recruitment inquiries are currently unavailable.'); }
$requestedForm = $_GET['form'] ?? $defaultForm;
$formId = is_string($requestedForm) ? $requestedForm : '';
try { $schema = DemoRecruitmentForms::schema($formId); }
catch (\RuntimeException) { http_response_code(404); exit('Inquiry form not found.'); }
$visitorUrl = './inquire.php' . ($formId === 'general' ? '' : '?form=' . rawurlencode($formId));
$visitorDraftRecord = $formId === 'general' ? 'new' : $formId;
$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!DemoAccess::verifyToken($_POST['csrf'] ?? null)) { http_response_code(403); exit('Please reload the form before sending your inquiry.'); }
    if (($_POST['action'] ?? '') === 'search-form-choices') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $field = is_string($_POST['field_id'] ?? null) ? (array_column($schema['fields'],null,'id')[$_POST['field_id']] ?? null) : null;
            if (!$field) { throw new \RuntimeException('Form question not found.',404); }
            echo json_encode(\App\Modules\ValidationLists\DemoValidationLists::searchFieldChoices($field,$_POST),JSON_THROW_ON_ERROR);
        } catch (\RuntimeException $error) { http_response_code(in_array($error->getCode(),[403,404,409],true) ? $error->getCode() : 422); echo json_encode(['error'=>$error->getMessage()]); }
        exit;
    }
    if (($_POST['form_id'] ?? 'general') !== $formId || !is_string($_POST['submission'] ?? null) || !is_string($_SESSION['inquirer_submissions'][$formId] ?? null)
        || !hash_equals($_SESSION['inquirer_submissions'][$formId], $_POST['submission'])) {
        http_response_code(409); exit('This form was already sent or changed in another tab. Reload to start a new inquiry.');
    }
    // Visitors may create their own inquiry only, never attach to an existing prospect ID.
    $input = array_intersect_key($_POST, array_flip(['first_name', 'last_name', 'email', 'phone', 'date_of_birth', 'school', 'subject', 'message', 'contact_preference', 'answers', 'form_revision', 'form_id']));
    try {
        DemoRecruitmentForms::record($input);
        \App\Core\WorkspaceConfiguration::commit();
        \App\Core\DraftRecovery::saved('visitor-inquiry', $visitorDraftRecord);
        unset($_SESSION['inquirer_submissions'][$formId]);
        $_SESSION['inquirer_sent_forms'][$formId] = true;
        header('Location: ' . $visitorUrl, true, 303); exit;
    } catch (\RuntimeException $error) {
        if (!$error instanceof ApplicationValidation && $error->getCode() !== 409) { throw $error; }
        http_response_code($error instanceof ApplicationValidation ? 422 : 409);
        $errors = $error instanceof ApplicationValidation ? $error->errors : [$error->getMessage()];
    }
}
$sent = !empty($_SESSION['inquirer_sent_forms'][$formId]);
unset($_SESSION['inquirer_sent_forms'][$formId]);
$_SESSION['inquirer_submissions'][$formId] ??= bin2hex(random_bytes(24));
$value = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$values = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
require dirname(__DIR__) . '/modules/Recruiting/views/inquirer.php';
