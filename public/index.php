<?php
declare(strict_types=1);

// Sample workspace. Local demo roles are not production authentication.
require dirname(__DIR__) . '/src/helpers.php';
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
require dirname(__DIR__) . '/src/Core/FormNavigation.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
require dirname(__DIR__) . '/src/Core/DraftRecovery.php';
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoProspectLink.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/modules/ApiConfig/EthosConfiguration.php';
require dirname(__DIR__) . '/modules/ApiConfig/ApiConnections.php';
require dirname(__DIR__) . '/modules/Theme/ThemeSettings.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantPage.php';
require dirname(__DIR__) . '/modules/Signin/DemoApplicantAccounts.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantAccounts.php';
require dirname(__DIR__) . '/modules/ValidationLists/ApiResourceExplorer.php';
require_once dirname(__DIR__) . '/modules/Users/DemoUsers.php';
require dirname(__DIR__) . '/modules/Users/UserDirectory.php';
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
require_once dirname(__DIR__) . '/src/Core/SampleData.php';
require dirname(__DIR__) . '/modules/ModuleForms/ModuleForms.php';
require dirname(__DIR__) . '/modules/Recruiting/EventPlans.php';
use App\Core\DemoAccess;
use App\Core\WorkspaceAccess;
use App\Modules\Applications\DemoApplications;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\ValidationLists\DemoValidationLists;
use App\Modules\Recruiting\DemoRecruitment;
use App\Modules\Recruiting\DemoProspectLink;
use App\Modules\Recruiting\DemoRecruitmentForms;
if (!\App\Core\StaffAuth::enabled() && \App\Core\StaffAuth::isFpmRequest()) {
    header('Cache-Control: no-store');
    header('Location: ./setup.php', true, 303);
    exit;
}
try {
    DemoAccess::start();
    if (($_GET['page'] ?? '') === 'session-status'
        && in_array(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), ['/', '/index.php'], true)) {
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        if (!\App\Core\StaffAuth::enabled()) { http_response_code(401); echo '{}'; exit; }
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'POST'], true)) { header('Allow: GET, POST'); http_response_code(405); echo '{}'; exit; }
        $status = \App\Core\StaffAuth::sessionStatus();
        if ($status === null) { http_response_code(401); echo '{}'; exit; }
        if ($method === 'POST') {
            if (!\App\Core\StaffAuth::verifyToken($_POST['csrf'] ?? null)) { http_response_code(403); echo '{}'; exit; }
            if ($status['extendable']) { $status = \App\Core\StaffAuth::sessionStatus(true); }
            if ($status === null) { http_response_code(401); echo '{}'; exit; }
        }
        echo json_encode($status, JSON_THROW_ON_ERROR);
        exit;
    }
    if (\App\Core\StaffAuth::enabled()) { \App\Core\StaffAuth::requireUser(); }
} catch (\RuntimeException) { http_response_code(503); exit('Staff sign-in storage is unavailable. Please contact the CRM administrator.'); }
\App\Core\SampleData::apply();
try { \App\Core\CrmModules::current(); }
catch (\RuntimeException) { http_response_code(503); exit('CRM module settings are unavailable. Please contact the administrator.'); }
// The built-in server falls back to index.php for missing paths; do not turn
// private-looking or unknown LAN URLs into successful workspace responses.
if (!DemoAccess::isLocalPreview() && !in_array(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), ['/', '/index.php'], true)) {
    http_response_code(404);
    exit('Page not found.');
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'demo-role') {
    if (!DemoAccess::switchRole($_POST['role'] ?? null, $_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('This demo action is not allowed.');
    }
    header('Location: ./?page=work', true, 303);
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}
$isAdmin = DemoAccess::isAdmin();
$role = DemoAccess::role();
$workspaceModule = WorkspaceAccess::department($role);
$roleLabel = WorkspaceAccess::ROLES[$role ?? ''] ?? 'No access';
$localPreview = DemoAccess::isLocalPreview();
$canReadApi = $localPreview || \App\Core\StaffAuth::user() !== null;
$canManageEthos = $isAdmin && ($localPreview || ($canReadApi && \App\Core\StaffAuth::isFpmRequest()));
$canImportEthos = $localPreview || $canManageEthos;
$adminPages = ['crm-config'=>['CRM Configuration','CrmConfiguration'], 'users' => ['Users', 'Users'], 'theme' => ['Theme', 'Theme'], 'email' => ['Email', 'Email'], 'signin' => ['Sign-in', 'Signin'], 'migrations' => ['Migrations', 'Migrate'], 'api-config' => ['API connections', 'ApiConfig']];
$canView = static fn (string $page): bool => $page === 'prospect-link-preview' && \App\Core\SampleData::disabled() ? false : (in_array($page, ['password', 'profile'], true) ? \App\Core\StaffAuth::user() !== null
    : ((WorkspaceAccess::allows($role, $page) || ($isAdmin && isset($adminPages[$page])))
        && ($localPreview || !isset($adminPages[$page]) || \App\Core\StaffAuth::enabled())));
$demo = WorkspaceAccess::scope(\App\Core\SampleData::data(), $role);
if ($canView('recruiting')) { $demo = DemoRecruitment::workspace($demo, $isAdmin ? 'admin' : $workspaceModule); }
if (\App\Core\StaffAuth::enabled() || $localPreview) {
    try { \App\Core\WorkspaceConfiguration::load(); }
    catch (\RuntimeException) { http_response_code(503); exit('Shared forms and validation lists are unavailable. Please contact the CRM administrator.'); }
}
if ($canView('recruiting-events')) { try { $demo['events'] += \App\Modules\Recruiting\EventPlans::all(); } catch (\RuntimeException) { http_response_code(503);exit('Event storage is temporarily unavailable.'); } }
$pages = [
    'admissions-workflows'=>['Admissions workflows','Workflows'],
    'admissions-workflow'=>['Workflow editor','Workflows'],
    'form-editor' => ['Form Editor', 'FormEditor'],
    'work' => ['Workspaces', 'Dashboard'],
    'field-groups'=>['Field groups','FieldGroups'],
    'field-group'=>['Field group editor','FieldGroups'],
    'field-group-preview'=>['Field group preview','FieldGroups'],
    'inquiry-start' => ['Record inquiry', 'Recruiting'],
    'event-edit'=>['Event planning','Recruiting'],
    'admissions' => ['Admissions', 'Admissions'],
    'scholarships' => ['Scholarships', 'Scholarships'],
    'recruiting' => ['Recruitment', 'Recruiting'],
    'recruiting-events' => ['Recruitment events', 'Recruiting'],
    'prospects' => ['Prospects', 'Recruiting'],
    'prospect' => ['Prospect details', 'Recruiting'],
    'inquiry-new' => ['New inquiry', 'Recruiting'],
    'inquiry' => ['Inquiry details', 'Recruiting'],
    'recruitment-form' => ['Recruitment form editor', 'Recruiting'],
    'recruitment-forms' => ['Recruitment forms', 'Recruiting'],
    'prospect-link-preview' => ['Account linking preview', 'Recruiting'],
    'people' => ['People', 'People'],
    'person' => ['Contact details', 'People'],
    'event' => ['Event details', 'Recruiting'],
    'application-edit' => ['Application details', 'Applications'],
    'application-import' => ['Colleague import review', 'Applications'],
    'application-form' => ['Application form editor', 'ApplicationForms'],
    'application-forms' => ['Admissions forms', 'ApplicationForms'],
    'application-start' => ['New application', 'Applications'],
    'application-form-preview' => ['Admissions form preview', 'ApplicationForms'],
    'recruitment-form-preview' => ['Recruitment form preview', 'Recruiting'],
    'validation-lists' => ['Validation lists', 'ValidationLists'],
    'validation-list-edit' => ['Edit validation list', 'ValidationLists'],
    'password' => ['Change password', 'Signin'],
    'profile' => ['Edit profile', 'Signin'],
];
$pages += array_fill_keys(['employment','employment-students','employment-records','employment-surveys','employment-reporting','employment-config'], ['Employment Outcomes','EmploymentOutcomes']);
$pages += array_fill_keys(['scholarship-forms','scholarship-form','scholarship-form-preview','employment-forms','employment-form','employment-form-preview'], ['Module forms','ModuleForms']);
$pages += $adminPages;
$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : WorkspaceAccess::landing($role);
if ($page === 'applications') {
    if (!$canView('admissions') || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(403); exit('This page is not available.'); }
    header('Location: ' . page_url('admissions'), true, 303); exit;
}
if (isset($pages[$page]) && !$canView($page)) {
    http_response_code(403);
    $page = 'forbidden';
}
if ($page !== 'forbidden' && !isset($pages[$page])) {
    http_response_code(404);
    $page = 'not-found';
}
if ($page === 'crm-config' && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
    && !in_array($_GET['tab'] ?? '', ['modules', 'sessions'], true)) {
    header('Location: ' . page_url('theme'), true, 302);
    exit;
}
$formHubModule = null;
foreach (\App\Core\FormNavigation::MODULES as $moduleId => $navigation) {
    if ($page === $navigation['list']) { $formHubModule = $moduleId; }
}
if ($page === 'form-editor') {
    $allowedFormModules = \App\Core\FormNavigation::allowed($role);
    $requestedModule = $_GET['module'] ?? array_key_first($allowedFormModules);
    if (!is_string($requestedModule) || !isset(\App\Core\FormNavigation::MODULES[$requestedModule])) {
        http_response_code(404); $page = 'not-found';
    } elseif (!isset($allowedFormModules[$requestedModule])) {
        http_response_code(403); $page = 'forbidden';
    } else { $formHubModule = $requestedModule; }
}
$id = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
if ($isAdmin && in_array($page, ['people', 'person'], true)) {
    if ($localPreview) {
        $demo['people'] += \App\Modules\Signin\DemoApplicantAccounts::people();
    }
    if (\App\Core\StaffAuth::user() !== null && \App\Modules\Signin\ApplicantAccounts::enabled()) {
        try { $demo['people'] += \App\Modules\Signin\ApplicantAccounts::people($page === 'person' ? $id : null); }
        catch (\RuntimeException) { http_response_code(503); exit('Applicant People records are temporarily unavailable.'); }
    }
}
if ($canView('recruiting')) {
    foreach ($demo['events'] as $eventId => &$event) {
        $event['registrations'] = array_values(array_unique(array_merge($event['registrations'], DemoRecruitment::eventRegistrations($eventId))));
    }
    unset($event);
}
if ($page==='event-edit' && $id!=='' && !isset(\App\Modules\Recruiting\EventPlans::all()[$id])) { http_response_code(404);$page='not-found'; }
$additionalFormModule = \App\Modules\ModuleForms\ModuleForms::module($page);
if(in_array($page,['field-groups','field-group','field-group-preview'],true)) {
    try { \App\Core\FieldGroupLibrary::all();if($page!=='field-groups')\App\Core\FieldGroupLibrary::get($id); }
    catch(\RuntimeException $error){if($error->getCode()===404){http_response_code(404);$page='not-found';}else{http_response_code(503);exit('The field group library is temporarily unavailable.');}}
}
if ($additionalFormModule !== null && !str_ends_with($page,'-forms') && !isset(\App\Modules\ModuleForms\ModuleForms::forms($additionalFormModule)[$id])) { http_response_code(404); $page='not-found'; }
if (in_array($page, ['application-start', 'application-form-preview', 'recruitment-form-preview','scholarship-form-preview','employment-form-preview','field-group-preview'], true) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
    && !($page !== 'application-start' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'search-form-choices')) {
    header('Allow: GET'); http_response_code(405); exit('This page is read-only. No answers were saved.');
}
if (($page === 'person' && (str_starts_with($id, 'PR-') || !isset($demo['people'][$id]))) || ($page === 'event' && !isset($demo['events'][$id]))) {
    http_response_code(404);
    $page = 'not-found';
}
$applicationErrors = [];
if ($page === 'migrations' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'check-database') {
    if (!$isAdmin || (!$localPreview && \App\Core\StaffAuth::user() === null) || !DemoAccess::verifyToken($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('This action is not allowed for your role or session.');
    }
    $databaseCheck = \App\Core\Database::checkMigrations();
    $handledSettingsPost = true;
}
$userErrors = [];
$userSuccess = $page === 'users' ? ($_SESSION['users_demo_notice'] ?? '') : '';
if ($page === 'users') {
    unset($_SESSION['users_demo_notice']);
    \App\Modules\Users\UserDirectory::seed();
    if ($id !== '' && \App\Modules\Users\UserDirectory::get($id) === null) { http_response_code(404); $page = 'not-found'; }
}
$recruitmentErrors = [];
$existingProspectId = is_string($_GET['prospect'] ?? null) ? $_GET['prospect'] : '';
$inquiryFormId = '';
if (in_array($page, ['recruitment-form', 'recruitment-form-preview', 'inquiry-new'], true)) {
    $inquiryForms = DemoRecruitmentForms::forms();
    $requestedForm = $_GET['form'] ?? array_key_first($inquiryForms);
    $inquiryFormId = is_string($requestedForm) ? $requestedForm : '';
    if ($page === 'inquiry-new' && !isset($_GET['form']) && $inquiryForms === [] && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        header('Location: ' . page_url('inquiry-start'), true, 303); exit;
    }
    if (($page === 'inquiry-new' && !isset($inquiryForms[$inquiryFormId]))
        || ($page !== 'inquiry-new' && !isset($inquiryForms[$id ?: 'general']))) {
        http_response_code(404); $page = 'not-found';
    }
}
if (($page === 'prospect' && DemoRecruitment::prospect($id) === null) || ($page === 'inquiry' && DemoRecruitment::inquiry($id) === null)
    || ($page === 'inquiry-new' && $existingProspectId !== '' && DemoRecruitment::prospect($existingProspectId) === null)) { http_response_code(404); $page = 'not-found'; }
if (($formHubModule !== null && $canView('application-forms')) || in_array($page, ['admissions-workflows','admissions-workflow','admissions', 'application-edit', 'application-start', 'application-form', 'application-form-preview', 'application-forms', 'validation-lists', 'validation-list-edit','application-import'], true)) {
    DemoApplications::seed($demo);
    $applicationForms = DemoApplications::forms();
    $applicationFormId = $_GET['form'] ?? array_key_first($applicationForms);
    if ($page === 'application-edit' && $id === '' && !isset($_GET['form']) && $applicationForms === [] && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        header('Location: ' . page_url('application-start'), true, 303); exit;
    }
    if ((in_array($page, ['application-form', 'application-form-preview'], true) && !isset($applicationForms[$id ?: 'general']))
        || ($page === 'application-edit' && $id === '' && (!is_string($applicationFormId) || !isset($applicationForms[$applicationFormId])))) {
        http_response_code(404); $page = 'not-found';
    }
    if (in_array($page,['application-edit','application-import'],true) && $id !== '' && DemoApplications::record($id) === null) {
        http_response_code(404);
        $page = 'not-found';
    }
    if ($page === 'validation-list-edit' && $id !== '' && DemoValidationLists::get($id) === null) { http_response_code(404); $page = 'not-found'; }
}
if(in_array($page,['admissions-workflows','admissions-workflow'],true))require dirname(__DIR__).'/modules/Workflows/controller.php';
if($page==='api-config'&&($_SERVER['REQUEST_METHOD']??'')==='POST'&&in_array($_POST['action']??'', ['test-postal-provider','save-postal-provider'],true))require dirname(__DIR__).'/modules/ApiConfig/postal-provider-controller.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'clear-sample-records') {
    if ($page !== 'crm-config' || !$isAdmin || (!$localPreview && \App\Core\StaffAuth::user() === null)
        || !DemoAccess::verifyToken($_POST['csrf'] ?? null)) {
        http_response_code(403); exit('This action is not allowed for your role or session.');
    }
    try {
        if (($_POST['confirm_remove'] ?? null) !== '1') {
            throw new \RuntimeException('Confirm removal of the built-in sample records.', 422);
        }
        \App\Core\SampleData::disable();
        $_SESSION['sample_cleanup_notice'] = 'Sample records removed.';
        header('Location: ' . page_url('crm-config') . '&tab=modules#sample-records', true, 303); exit;
    } catch (\RuntimeException $error) {
        http_response_code($error->getCode() ?: 503);
        $applicationErrors = [$error->getMessage()];
        $sampleCleanupError = true;
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($sampleCleanupError)) {
    if($page==='api-config'&&($_POST['action']??'')==='save-postal-settings'&&$isAdmin&&($localPreview||\App\Core\StaffAuth::user()!==null)){
        if(!DemoAccess::verifyToken($_POST['csrf']??null)){http_response_code(403);exit('Your session changed. Reload before saving.');}
        require_once dirname(__DIR__).'/modules/ApiConfig/PostalLookup.php';
        try{\App\Modules\ApiConfig\PostalLookup::save($_POST);header('Location: '.page_url('api-config').'&postal-saved=1#postal-settings',true,303);exit;}
        catch(\RuntimeException $error){http_response_code(in_array($error->getCode(),[409,422,503],true)?$error->getCode():422);$postalError=$error->getMessage();}
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($sampleCleanupError)) {
    $smtpRequest = $page === 'email' && in_array($_POST['action'] ?? '', ['save-smtp', 'test-smtp'], true);
    $imapRequest = $page === 'email' && in_array($_POST['action'] ?? '', ['save-imap', 'test-imap'], true);
    $googleSettingsRequest = $page === 'signin' && in_array($_GET['tab'] ?? '', ['', 'google'], true)
        && ($_POST['action'] ?? '') === 'save-applicant-google';
    $portalUrlRequest = $page === 'email' && ($_POST['action'] ?? '') === 'save-applicant-portal-url';
    if ($smtpRequest || $imapRequest || $googleSettingsRequest || $portalUrlRequest) {
        $staff = \App\Core\StaffAuth::user();
        $testSmtp = ($_POST['action'] ?? '') === 'test-smtp';
        $testImap = ($_POST['action'] ?? '') === 'test-imap';
        if (!$isAdmin || (!$localPreview && $staff === null) || (($testSmtp || $testImap) && $staff === null) || !DemoAccess::verifyToken($_POST['csrf'] ?? null)) {
            http_response_code(403); exit('This action is not allowed for your role or session.');
        }
        try {
            if ($googleSettingsRequest) {
                \App\Modules\Signin\GoogleApplicantSignin::save($_POST);
                $_SESSION['google_settings_notice'] = 'Google sign-in settings saved.';
                header('Location: ' . page_url('signin'), true, 303); exit;
            }
            if ($imapRequest) {
                require_once dirname(__DIR__) . '/modules/Email/ImapSettings.php';
                if ($testImap) {
                    $imap = \App\Modules\Email\ImapSettings::current();
                    $revision = $_POST['revision'] ?? null;
                    if (!is_string($revision) || !hash_equals($imap['revision'], $revision)) {
                        throw new \RuntimeException('IMAP settings changed. Reload before testing.', 409);
                    }
                    if (empty($imap['values']['host'])) { throw new \RuntimeException('Save IMAP settings before testing.', 422); }
                    if (($_SESSION['imap_test_at'] ?? 0) + 30 > time()) { throw new \RuntimeException('Wait 30 seconds before testing IMAP again.', 429); }
                    $_SESSION['imap_test_at'] = time();
                    \App\Modules\Email\ImapSettings::verifyConnection($imap['values']);
                    $_SESSION['email_notice'] = 'IMAP sign-in succeeded.';
                } else {
                    \App\Modules\Email\ImapSettings::save($_POST);
                    $_SESSION['email_notice'] = 'IMAP settings saved.';
                }
                header('Location: ' . page_url('email'), true, 303); exit;
            }
            require_once dirname(__DIR__) . '/modules/Email/SmtpSettings.php';
            if ($portalUrlRequest) {
                \App\Modules\Email\SmtpSettings::savePortalUrl($_POST['portal_url'] ?? null, $_POST['revision'] ?? null);
                $_SESSION['email_notice'] = 'Applicant portal URL saved.';
                header('Location: ' . page_url('email') . '#smtp-portal', true, 303); exit;
            }
            if ($testSmtp) {
                $smtp = \App\Modules\Email\SmtpSettings::current();
                $revision = $_POST['revision'] ?? null;
                if (!is_string($revision) || !hash_equals($smtp['revision'], $revision)) {
                    throw new \RuntimeException('SMTP settings changed. Reload before sending.', 409);
                }
                $recipient = $_POST['recipient'] ?? '';
                if (!is_string($recipient) || strlen($recipient) > 254 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Enter a valid test recipient.', 422);
                }
                if (empty($smtp['values']['host'])) { throw new \RuntimeException('Save SMTP settings before sending.', 422); }
                if (($_SESSION['smtp_test_at'] ?? 0) + 30 > time()) { throw new \RuntimeException('Wait 30 seconds before sending another test.', 429); }
                $_SESSION['smtp_test_at'] = time();
                $transport = \App\Modules\Email\SmtpSettings::campusTransport();
                \App\Modules\Email\SmtpSettings::deliver($transport, $smtp['values'], $recipient, 'CoCampus SMTP test', 'Your campus SMTP server accepted this test message from CoCampus.');
                $_SESSION['smtp_notice'] = 'The SMTP server accepted the test email.';
            } else {
                \App\Modules\Email\SmtpSettings::save($_POST);
                $_SESSION['smtp_notice'] = 'SMTP settings saved.';
            }
            header('Location: ' . page_url('email'), true, 303); exit;
        } catch (\RuntimeException $error) {
            http_response_code(in_array($error->getCode(), [409, 422, 429, 503], true) ? $error->getCode() : 503);
            $applicationErrors = [$error->getMessage()];
        }
        $handledSettingsPost = true;
    }
}
$registrationEditorRequested = ($_GET['page'] ?? '') === 'signin' && ($_GET['tab'] ?? '') === 'applicant'
    && ($_GET['edit'] ?? '') === 'registration';
if ($registrationEditorRequested && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if ($page !== 'signin' || !$isAdmin || (!($localPreview || \App\Core\StaffAuth::user() !== null))
        || !DemoAccess::verifyToken($_POST['csrf'] ?? null) || ($_POST['action'] ?? '') !== 'save-form') {
        http_response_code(403);
        echo '{"error":"This action is not allowed for your role or session."}';
        exit;
    }
    require_once dirname(__DIR__) . '/modules/Signin/ApplicantRegistrationForm.php';
    try {
        $schema = \App\Modules\Signin\ApplicantRegistrationForm::save($_POST, \App\Modules\Signin\ApplicantPage::current());
        $result = ['schema' => $schema, 'message' => 'Create account form saved.'];
        if (($_GET['embed'] ?? '') === '1') {
            $registrationSchema = $schema;
            $isEditor = true;
            ob_start();
            require dirname(__DIR__) . '/modules/Signin/views/applicant-registration.php';
            $result['registrationPreview'] = ob_get_clean();
        }
        echo json_encode($result, JSON_THROW_ON_ERROR);
    } catch (\RuntimeException $error) {
        http_response_code(in_array($error->getCode(), [409,422,503], true) ? $error->getCode() : 503);
        echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR);
    }
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !isset($postalError) && empty($handledSettingsPost) && empty($sampleCleanupError)) {
    if($page==='application-edit'&&($_POST['action']??'')==='receive-workflow-item'){
        if(!DemoAccess::verifyToken($_POST['csrf']??null)){http_response_code(403);exit('Your session changed. Reload before updating the checklist.');}
        try{
            if(!is_string($_POST['item']??null)||!is_string($_POST['revision']??null)||!ctype_digit($_POST['revision']))throw new ApplicationValidation(['Choose a valid supplemental item.']);
            DemoApplications::receiveWorkflowItem($id,$_POST['item'],(int)$_POST['revision'],($_POST['received']??'')==='1');
            header('Location: '.page_url('application-edit',$id),true,303);exit;
        }catch(\RuntimeException $error){http_response_code($error->getCode()===409?409:422);exit(e($error->getMessage()));}
    }
    $eventRequest = $page==='event-edit' && ($_POST['action']??'')==='save-event';
    $applicationImportRequest=$page==='application-import' && ($_POST['action']??'')==='prepare-application-import' && $isAdmin && \App\Core\StaffAuth::user()!==null;
    $sessionSettingsRequest = $page === 'crm-config' && $isAdmin && ($_GET['tab'] ?? '') === 'sessions'
        && ($_POST['action'] ?? '') === 'save-session-policy';
    $crmConfigRequest = $page === 'crm-config' && $isAdmin && ($_POST['action'] ?? '') === 'save-crm-config';
    $schemaRequest = ($_POST['action'] ?? '') === 'save-form' && in_array($page, ['application-form', 'recruitment-form','scholarship-form','employment-form','field-group'], true);
    $libraryRequest=$page==='field-groups' && in_array($_POST['action']??'', ['create-group','duplicate-group','archive-group','restore-group'],true);
    $mappingRequest = in_array($_POST['action'] ?? '', ['save-field-mapping','validate-field-mapping','preview-field-mapping'], true) && in_array($page, ['application-form','recruitment-form'], true);
    $editorChoicesRequest = in_array($_POST['action'] ?? '',['editor-list-choices','editor-choice-page'],true) && in_array($page, ['application-form', 'recruitment-form','scholarship-form','employment-form','field-group'], true);
    $listCsvRequest = $page === 'validation-list-edit' && ($_POST['action'] ?? '') === 'read-list-csv';
    $listPageRequest = ($_POST['action'] ?? '') === 'list-choice-page' && $page === 'validation-list-edit';
    $choiceSearchRequest = ($_POST['action'] ?? '') === 'search-form-choices' && in_array($page, ['application-form','recruitment-form','application-form-preview','recruitment-form-preview','application-edit','inquiry-new','scholarship-form','employment-form','scholarship-form-preview','employment-form-preview','field-group','field-group-preview'], true);
    $createFormRequest = in_array($page, ['application-forms', 'recruitment-forms','scholarship-forms','employment-forms'], true) && ($_POST['action'] ?? '') === 'create-form';
    $deleteFormRequest = in_array($page, ['application-forms', 'recruitment-forms','scholarship-forms','employment-forms'], true) && ($_POST['action'] ?? '') === 'delete-form';
    $addDeliveredTermsRequest = $page === 'validation-lists' && ($_POST['action'] ?? '') === 'add-delivered-terms';
    $deleteListRequest = $page === 'validation-lists' && ($_POST['action'] ?? '') === 'delete-list';
    $listStatusRequest = $page === 'validation-lists' && ($_POST['action'] ?? '') === 'set-list-status';
    $listRequest = (($_POST['action'] ?? '') === 'save-list' || ($canImportEthos && ($_POST['action'] ?? '') === 'load-list-choices')) && $page === 'validation-list-edit';
    $importRequest = $canImportEthos && ($_POST['action'] ?? '') === 'import-reference' && $page === 'validation-list-edit';
    $apiRequest = $page === 'api-config' && $isAdmin && (($canReadApi && ($_POST['action'] ?? '') === 'test-api')
        || ($canManageEthos && ($_POST['action'] ?? '') === 'save-api')
        || ($localPreview && ($_POST['action'] ?? '') === 'refresh-api'));
    $applicantSigninRequest = $page === 'signin' && ($_GET['tab'] ?? '') === 'applicant' && $isAdmin
        && ($localPreview || \App\Core\StaffAuth::user() !== null) && ($_POST['action'] ?? '') === 'save-applicant-signin';
    $themeRequest = $page === 'theme' && $isAdmin && ($localPreview || \App\Core\StaffAuth::user() !== null)
        && in_array($_POST['action'] ?? '', ['save-theme', 'preview-theme-palette'], true);
    $userRequest = $page === 'users' && $isAdmin && ($localPreview || \App\Core\StaffAuth::user() !== null) && in_array($_POST['action'] ?? '', ['save-user', 'set-user-active'], true);
    $passwordRequest = $page === 'password' && \App\Core\StaffAuth::user() !== null && ($_POST['action'] ?? '') === 'change-password';
    $profileRequest = $page === 'profile' && \App\Core\StaffAuth::user() !== null && ($_POST['action'] ?? '') === 'save-profile';
    $explorerRequest = $page === 'validation-list-edit' && $canReadApi && in_array($_POST['action'] ?? '', ['api-resources', 'api-preview'], true);
    $inquiryRequest = ($_POST['action'] ?? '') === 'record-inquiry' && $page === 'inquiry-new';
    $followupRequest = ($_POST['action'] ?? '') === 'update-inquiry' && $page === 'inquiry';
    $linkRequest = $page === 'prospect-link-preview' && $isAdmin && in_array($_POST['action'] ?? '', ['preview-match', 'preview-link'], true);
    if (!DemoAccess::verifyToken($_POST['csrf'] ?? null) || (!$libraryRequest && !$applicationImportRequest && !$eventRequest && !$crmConfigRequest && !$sessionSettingsRequest && !$listStatusRequest && !$addDeliveredTermsRequest && !$deleteListRequest && !$mappingRequest && !$listPageRequest && !$listCsvRequest && !$choiceSearchRequest && !$editorChoicesRequest && !$deleteFormRequest && !$profileRequest && !$passwordRequest && !$userRequest && !$createFormRequest && !$schemaRequest && !$listRequest && !$importRequest && !$apiRequest && !$themeRequest && !$applicantSigninRequest && !$explorerRequest && !$inquiryRequest && !$followupRequest && !$linkRequest && !(($_POST['action'] ?? '') === 'save-application' && $page === 'application-edit'))) {
        http_response_code(403);
        exit('This action is not allowed for your role or session.');
    }
    $fetchListSnapshot = static function (string $resource, string $connection) use ($localPreview): array {
        $sessionId = session_id();
        if (!\App\Core\WorkspaceConfiguration::closeSession()) {
            throw new \RuntimeException('The import could not release your session. Reload and try again.', 503);
        }
        try {
            return DemoValidationLists::fetchSnapshot($resource, $connection);
        } finally {
            // A sign-out or session rotation in another tab must not be undone by this response.
            if (!session_start(['use_cookies' => false]) || session_id() !== $sessionId
                || !DemoAccess::verifyToken($_POST['csrf'] ?? null)
                || (!$localPreview && (!DemoAccess::isAdmin() || !\App\Core\StaffAuth::isFpmRequest()))
                || !WorkspaceAccess::allows(DemoAccess::role(), 'validation-list-edit')) {
                if (session_status() === PHP_SESSION_ACTIVE) { session_abort(); }
                throw new \RuntimeException('Your session or access changed during the import. Sign in before trying again.', 403);
            }
            \App\Core\WorkspaceConfiguration::load();
        }
    };
    try {
        if($libraryRequest) {
            $libraryId=is_string($_POST['group_id']??null)?$_POST['group_id']:'';
            if(in_array($_POST['action'],['create-group','duplicate-group'],true)) {
                $name=is_string($_POST['name']??null)?$_POST['name']:'';
                if($_POST['action']==='duplicate-group')$name=\App\Core\FieldGroupLibrary::schema($libraryId)['name'].' (copy)';
                $newId=\App\Core\FieldGroupLibrary::create($name,$_POST['action']==='duplicate-group'?$libraryId:'');
                header('Location: '.page_url('field-group',$newId),true,303);exit;
            }
            if(!is_string($_POST['revision']??null)||!ctype_digit($_POST['revision']))throw new ApplicationValidation(['Choose a valid group version.']);
            \App\Core\FieldGroupLibrary::archive($libraryId,(int)$_POST['revision'],$_POST['action']==='archive-group');
            header('Location: '.page_url('field-groups'),true,303);exit;
        }
        if($applicationImportRequest) {
            require_once dirname(__DIR__).'/modules/Admissions/ApplicationImport.php';
            $record=DemoApplications::record($id);
            if(!$record || (string)$record['revision']!==($_POST['revision']??null))throw new \RuntimeException('The application changed. Reload its import review.',409);
            $formId=$record['form_id']??'general';
            $definition=DemoApplications::forms()[$formId]??$record['schema'];
            if((string)$definition['revision']!==($_POST['mapping_revision']??null))throw new \RuntimeException('The form mapping changed. Reload its import review.',409);
            $mapping=$definition['fieldMapping']??\App\Modules\Applications\FormMappings::suggestions($record['schema'],'admissions');
            $personGuid=is_string($_POST['person_guid']??null)?trim($_POST['person_guid']):'';
            \App\Modules\ApiConfig\ApiConnections::requireImportSupport('ethos-default');
            if(!is_string($_POST['workflow_revision']??null)||!ctype_digit($_POST['workflow_revision']))throw new \RuntimeException('Reload the import review before preparing it.',409);
            $package=\App\Modules\Admissions\ApplicationImport::package($record,$mapping,$personGuid,\App\Modules\ApiConfig\ApiConnections::revision(),(string)\App\Core\StaffAuth::user()['id'],(int)$_POST['workflow_revision']);
            $preparedImportKey=\App\Modules\Admissions\ApplicationImport::savePackage($package);
        }
        if ($eventRequest) {
            \App\Modules\Recruiting\EventPlans::save($id, $_POST, $_FILES);
            header('Location: '.page_url('recruiting-events').'&saved=1',true,303);exit;
        }
        if ($sessionSettingsRequest) {
            \App\Core\SessionPolicy::save($_POST);
            header('Location: ' . page_url('crm-config') . '&tab=sessions&saved=1', true, 303);
            exit;
        }
        if ($crmConfigRequest) {
            \App\Core\CrmModules::save($_POST);
            header('Location: ' . page_url('crm-config') . '&tab=modules&saved=1', true, 303); exit;
        }
        if ($addDeliveredTermsRequest) {
            if (DemoValidationLists::addDeliveredTerms()) {
                \App\Core\WorkspaceConfiguration::commit();
                $_SESSION['list_status_notice'] = 'The empty delivered Terms list was added.';
            } else {
                $_SESSION['list_status_notice'] = 'The delivered Terms list already exists.';
            }
            header('Location: ' . page_url('validation-lists'), true, 303);
            exit;
        }
        if ($deleteListRequest) {
            if (!is_string($_POST['list_id'] ?? null) || !is_string($_POST['revision'] ?? null) || !ctype_digit($_POST['revision'])) { throw new ApplicationValidation(['Choose a valid validation list and revision.']); }
            DemoValidationLists::delete($_POST['list_id'], (int)$_POST['revision']);
            \App\Core\WorkspaceConfiguration::commit();
            header('Content-Type: application/json; charset=utf-8'); echo json_encode(['deleted'=>true]); exit;
        }
        if($listStatusRequest) {
            if(!is_string($_POST['list_id']??null)||!is_string($_POST['revision']??null)||!ctype_digit($_POST['revision'])||!in_array($_POST['disabled']??null,['0','1'],true))throw new ApplicationValidation(['Choose a valid list, status and revision.']);
            $updated=DemoValidationLists::setDisabled($_POST['list_id'],$_POST['disabled']==='1',(int)$_POST['revision']);
            \App\Core\WorkspaceConfiguration::commit();
            $_SESSION['list_status_notice']='"'.$updated['name'].'" '.(!empty($updated['disabled'])?'is disabled for new selections. Existing forms and saved submissions keep working.':'is enabled and available for new selections.');
            header('Location: '.page_url('validation-lists'),true,303);exit;
        }
        if ($mappingRequest) {
            $module = $page === 'application-form' ? 'admissions' : 'recruitment';
            $formId = $id ?: 'general';
            $mappingSchema = $module === 'admissions' ? DemoApplications::forms()[$formId] : DemoRecruitmentForms::forms()[$formId];
            if (!is_string($_POST['revision'] ?? null) || !ctype_digit($_POST['revision']) || (int)$_POST['revision'] !== $mappingSchema['revision']) { throw new \RuntimeException('This form changed. Reload before saving or previewing its mapping.', 409); }
            $raw = $_POST['mapping'] ?? '';
            if (!is_string($raw) || strlen($raw) > 100000) { throw new ApplicationValidation(['The field mapping is too large.']); }
            try { $mapInput = json_decode($raw, true, 24, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new ApplicationValidation(['The mapping could not be read.']); }
            $mapInput = \App\Modules\Applications\FormMappings::configure($mappingSchema, $module, $mapInput);
            if ($_POST['action'] === 'preview-field-mapping') {
                $rawSamples = $_POST['samples'] ?? '{}';
                if (!is_string($rawSamples) || strlen($rawSamples) > 500000) { throw new ApplicationValidation(['Sample values are too large.']); }
                try { $samples = json_decode($rawSamples, true, 24, JSON_THROW_ON_ERROR); }
                catch (\JsonException) { throw new ApplicationValidation(['Sample values could not be read.']); }
                $report = \App\Modules\Applications\FormMappings::preview($mappingSchema,$module,$mapInput,$samples);
            } else { $report = \App\Modules\Applications\FormMappings::validate($mappingSchema,$module,$mapInput); }
            if ($_POST['action'] === 'save-field-mapping') {
                $mappingSchema['fieldMapping'] = $mapInput;
                $savedMapping = $module === 'admissions' ? DemoApplications::saveSchema($mappingSchema,$mappingSchema['revision'],$formId) : DemoRecruitmentForms::saveSchema($mappingSchema,$mappingSchema['revision'],$formId);
                \App\Core\WorkspaceConfiguration::commit();
                $report['revision'] = $savedMapping['revision']; $report['saved'] = true;
            }
            header('Content-Type: application/json; charset=utf-8'); echo json_encode($report, JSON_THROW_ON_ERROR); exit;
        }
        if ($listPageRequest) {
            if (!is_string($_POST['revision'] ?? null) || !ctype_digit($_POST['revision'])) { throw new ApplicationValidation(['Choose a valid list revision.']); }
            $choiceList = DemoValidationLists::get($id);
            if (!$choiceList) { throw new \RuntimeException('Validation list not found.', 404); }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(DemoValidationLists::choicePage($choiceList, $_POST), JSON_THROW_ON_ERROR); exit;
        }
        if ($choiceSearchRequest) {
            if (in_array($page,['application-form','recruitment-form','scholarship-form','employment-form','field-group'],true)) { $result = DemoValidationLists::searchEditorChoices($_POST); }
            else {
                $searchSchema = match ($page) {
                    'field-group-preview'=>DemoValidationLists::resolveSchema(\App\Core\FieldGroupLibrary::schema($id)),
                    'scholarship-form','employment-form','scholarship-form-preview','employment-form-preview' => \App\Modules\ModuleForms\ModuleForms::schema($additionalFormModule,$id),
                    'application-form-preview' => DemoApplications::schema($id ?: 'general'),
                    'recruitment-form-preview' => DemoRecruitmentForms::schema($id ?: 'general'),
                    'inquiry-new' => DemoRecruitmentForms::schema($inquiryFormId),
                    default => $id !== '' ? DemoApplications::record($id)['schema'] : DemoApplications::schema(is_string($_POST['form_id'] ?? null) ? $_POST['form_id'] : 'general'),
                };
                $field = is_string($_POST['field_id'] ?? null) ? (array_column($searchSchema['fields'],null,'id')[$_POST['field_id']] ?? null) : null;
                if (!$field) { throw new \RuntimeException('Form question not found.',404); }
                $result = DemoValidationLists::searchFieldChoices($field,$_POST);
            }
            header('Content-Type: application/json; charset=utf-8'); echo json_encode($result,JSON_THROW_ON_ERROR); exit;
        }
        if ($editorChoicesRequest) {
            if($_POST['action']==='editor-choice-page') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(DemoValidationLists::editorChoicePage($_POST),JSON_THROW_ON_ERROR);exit;
            }
            $raw = $_POST['lists'] ?? '';
            if (!is_string($raw) || strlen($raw) > 20000) { throw new ApplicationValidation(['Choose valid validation lists.']); }
            try { $requests = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new ApplicationValidation(['The list request could not be read.']); }
            $choices = DemoValidationLists::editorChoices($requests);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['lists'=>$choices], JSON_THROW_ON_ERROR); exit;
        }
        if ($deleteFormRequest) {
            if (!is_string($_POST['form_id'] ?? null)) { throw new \RuntimeException('Choose a valid form.', 422); }
            $revision = is_string($_POST['revision'] ?? null) && ctype_digit($_POST['revision']) ? (int) $_POST['revision'] : -1;
            if ($additionalFormModule !== null) { \App\Modules\ModuleForms\ModuleForms::delete($additionalFormModule,$_POST['form_id'],$revision); }
            elseif ($page === 'application-forms') { DemoApplications::deleteForm($_POST['form_id'], $revision); }
            else { DemoRecruitmentForms::deleteForm($_POST['form_id'], $revision); }
            \App\Core\WorkspaceConfiguration::commit();
            $_SESSION['form_list_notice'] = 'Unused form deleted.';
            header('Location: ' . page_url($page), true, 303); exit;
        }
        if ($profileRequest) {
            $currentUser = \App\Core\StaffAuth::user();
            $revision = is_string($_POST['revision'] ?? null) && ctype_digit($_POST['revision']) ? (int) $_POST['revision'] : -1;
            // Self-service identity only: account ID, username, roles and passwords are server-owned here.
            $profile = ['first_name' => $_POST['first_name'] ?? null, 'last_name' => $_POST['last_name'] ?? null, 'email' => $_POST['email'] ?? null,
                'username' => $currentUser['username'], 'roles' => $currentUser['roles']];
            \App\Modules\Users\StaffUsers::save($currentUser['id'], $profile, $revision);
            $_SESSION['profile_notice'] = 'Profile updated.';
            header('Location: ' . page_url('profile'), true, 303); exit;
        }
        if ($passwordRequest) {
            $currentUser = \App\Core\StaffAuth::user();
            foreach (['current_password', 'password', 'password_confirm'] as $key) { if (!is_string($_POST[$key] ?? null)) { throw new \RuntimeException('Enter valid password fields.', 422); } }
            $changedUser = \App\Modules\Users\StaffUsers::changePassword($currentUser['id'], $currentUser['auth_version'], $_POST['current_password'], $_POST['password'], $_POST['password_confirm']);
            \App\Core\StaffAuth::changedPassword($changedUser);
            $_SESSION['password_notice'] = 'Password changed. Other signed-in sessions have been revoked.';
            header('Location: ' . page_url('password'), true, 303); exit;
        }
        if ($userRequest) {
            $revision = is_string($_POST['revision'] ?? null) && ctype_digit($_POST['revision']) ? (int) $_POST['revision'] : -1;
            if ($_POST['action'] === 'save-user') {
                \App\Modules\Users\UserDirectory::save($id, $_POST, $revision);
                $_SESSION['users_demo_notice'] = \App\Modules\Users\UserDirectory::real() ? 'Staff user saved.' : 'User saved in this demo session.';
            } else {
                if (!in_array($_POST['active'] ?? null, ['0', '1'], true)) { throw new \RuntimeException('Choose a valid user status.', 422); }
                \App\Modules\Users\UserDirectory::setActive($id, $_POST['active'] === '1', $revision);
                $_SESSION['users_demo_notice'] = \App\Modules\Users\UserDirectory::real() ? 'Staff user status updated. Existing sessions are revoked.' : 'Demo user status updated.';
            }
            header('Location: ' . page_url('users'), true, 303); exit;
        }
        if ($createFormRequest && $additionalFormModule !== null) {
            $formId=\App\Modules\ModuleForms\ModuleForms::create($additionalFormModule);
            \App\Core\WorkspaceConfiguration::commit();
            header('Location: '.page_url(\App\Modules\ModuleForms\ModuleForms::prefix($additionalFormModule).'-form',$formId),true,303);exit;
        }
        if ($createFormRequest) {
            $formId = $page === 'recruitment-forms' ? DemoRecruitmentForms::createForm($_POST['name'] ?? 'Untitled recruitment form') : DemoApplications::createForm($_POST['name'] ?? 'Untitled admissions form');
            \App\Core\WorkspaceConfiguration::commit();
            header('Location: ' . page_url($page === 'recruitment-forms' ? 'recruitment-form' : 'application-form', $formId), true, 303); exit;
        }
        if ($explorerRequest) {
            set_time_limit(120);
            $connection = is_string($_POST['connection'] ?? null) ? $_POST['connection'] : \App\Modules\ApiConfig\ApiConnections::DEFAULT;
            if ($_POST['action'] === 'api-resources') { $explorerResult = \App\Modules\ValidationLists\ApiResourceExplorer::catalog(($_POST['refresh'] ?? '') === '1', $connection, is_string($_POST['search'] ?? null) ? $_POST['search'] : ''); }
            else { $explorerResult = \App\Modules\ValidationLists\ApiResourceExplorer::preview(is_string($_POST['resource'] ?? null) ? $_POST['resource'] : '', is_string($_POST['version'] ?? null) ? $_POST['version'] : '', $connection, ($_POST['refresh'] ?? '') === '1'); }
            header('Content-Type: application/json; charset=utf-8'); echo json_encode($explorerResult, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        if ($applicantSigninRequest) {
            \App\Modules\Signin\ApplicantPage::save($_POST, $_FILES);
            $_SESSION['applicant_signin_saved'] = true;
            header('Location: ' . page_url('signin') . '&tab=applicant' . (($_POST['preview_screen'] ?? '') === 'register' ? '&screen=register' : '') . '#applicant-save', true, 303); exit;
        }
        if ($themeRequest) {
            if ($_POST['action'] === 'preview-theme-palette') {
                $colors = \App\Modules\Theme\ThemeSettings::previewCustomColors($_POST, \App\Modules\Theme\ThemeSettings::current());
                $problems = $colors === null ? ['Choose a valid accent and flare color.'] : \App\Modules\Theme\ThemeColors::problems($colors);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'problems' => $problems,
                    'css' => $problems === [] ? \App\Modules\Theme\ThemeColors::css($colors) : '',
                ], JSON_THROW_ON_ERROR);
                exit;
            }
            \App\Modules\Theme\ThemeSettings::save($_POST);
            $_SESSION['theme_saved'] = true;
            header('Location: ' . page_url('theme'), true, 303); exit;
        }
        if ($apiRequest) {
            $connection = is_string($_GET['connection'] ?? null) ? $_GET['connection'] : \App\Modules\ApiConfig\ApiConnections::DEFAULT;
            if ($connection !== 'new') { \App\Modules\ApiConfig\ApiConnections::get($connection); }
            if ($_POST['action'] === 'save-api') {
                $connection = $connection === 'new' ? 'api_' . bin2hex(random_bytes(8)) : $connection;
                \App\Modules\ApiConfig\EthosConfiguration::save($_POST, $connection);
                if (isset($_GET['connection']) && $_GET['connection'] === 'new') { header('Location: ' . page_url('api-config') . '&connection=' . rawurlencode($connection), true, 303); exit; }
                $apiResult = ['success' => true, 'message' => 'API configuration saved. You can now test the connection.'];
            } else {
                set_time_limit(320);
                if ($_POST['action'] === 'refresh-api') { \App\Modules\ApiConfig\ApiConnections::requireImportSupport($connection); }
                $apiResult = \App\Modules\ApiConfig\ApiConnections::run($_POST['action'] === 'test-api' ? 'test' : 'refresh', '', $connection);
            }
        } elseif ($importRequest) {
            $revision = is_string($_POST['revision'] ?? null) && ctype_digit($_POST['revision']) ? (int) $_POST['revision'] : 0;
            set_time_limit(320);
            DemoValidationLists::refresh($id, $revision, $fetchListSnapshot);
            \App\Core\WorkspaceConfiguration::commit();
            header('Location: ' . page_url('validation-list-edit', $id) . '&imported=1', true, 303); exit;
        }
        if ($linkRequest) {
            if ($_POST['action'] === 'preview-match') { DemoProspectLink::begin($_POST); }
            else { DemoProspectLink::decide($_POST); }
            header('Location: ' . page_url('prospect-link-preview'), true, 303);
            exit;
        }
        if ($inquiryRequest || $followupRequest) {
            if ($inquiryRequest) {
                if (($_POST['form_id'] ?? 'general') !== $inquiryFormId) { throw new \RuntimeException('The selected inquiry form changed. Reload before submitting.', 409); }
                $inquiryId = DemoRecruitmentForms::record($_POST);
                \App\Core\WorkspaceConfiguration::commit();
                \App\Core\DraftRecovery::saved('staff-inquiry', ($existingProspectId ?: 'new') . ($inquiryFormId === 'general' ? '' : ':' . $inquiryFormId));
            }
            else { DemoRecruitment::update($id, $_POST); $inquiryId = $id; }
            header('Location: ' . page_url('inquiry', $inquiryId) . '&saved=1', true, 303);
            exit;
        }
        if ($listCsvRequest) {
            require_once dirname(__DIR__) . '/modules/ValidationLists/ChoiceCsv.php';
            $result = \App\Modules\ValidationLists\ChoiceCsv::read($_FILES['choices_csv'] ?? null, $_POST['column_mapping'] ?? null);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_THROW_ON_ERROR);
            exit;
        }
        if ($listRequest) {
            $raw = $_POST['list'] ?? '';
            if (!is_string($raw) || strlen($raw) > 1000000) { throw new ApplicationValidation(['The list is too large.']); }
            try { $input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new ApplicationValidation(['The list could not be read.']); }
            $revision = isset($_POST['revision']) && is_string($_POST['revision']) && ctype_digit($_POST['revision']) ? (int) $_POST['revision'] : 0;
            $loadChoices = ($_POST['action'] ?? '') === 'load-list-choices';
            if ($loadChoices) {
                set_time_limit(320);
                $saved = DemoValidationLists::saveAndRefresh($id, $input, $revision, $fetchListSnapshot);
            } else {
                $saved = DemoValidationLists::save($id, DemoValidationLists::expandItemEdits($id, $input, $revision), $revision);
            }
            \App\Core\WorkspaceConfiguration::commit();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['url' => page_url('validation-list-edit', $saved['id']) . ($loadChoices ? '&imported=1#validation-list-choices' : '&saved=1')]);
            exit;
        }
        if ($schemaRequest) {
            $raw = $_POST['schema'] ?? '';
            if (!is_string($raw) || strlen($raw) > 500000) { throw new ApplicationValidation(['The form is too large.']); }
            try { $schemaInput = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new ApplicationValidation(['The form could not be read.']); }
            $revision = isset($_POST['revision']) && is_string($_POST['revision']) && ctype_digit($_POST['revision']) ? (int) $_POST['revision'] : 0;
            $saved = $page==='field-group'?\App\Core\FieldGroupLibrary::save($id,$schemaInput,$revision):($additionalFormModule !== null ? \App\Modules\ModuleForms\ModuleForms::save($additionalFormModule,$id,$schemaInput,$revision) : ($page === 'recruitment-form' ? DemoRecruitmentForms::saveSchema($schemaInput, $revision, $id ?: 'general') : DemoApplications::saveSchema($schemaInput, $revision, $id ?: 'general')));
            \App\Core\WorkspaceConfiguration::commit();
            header('Content-Type: application/json; charset=utf-8');
            if ($page === 'application-form') { $saved = \App\Modules\Applications\DemoApplicantProfile::withoutOptionalNameFields($saved); }
            echo json_encode(['schema' => DemoValidationLists::definitionSchema($saved), 'lists' => DemoValidationLists::editorCatalog(), 'message' => $page==='field-group'?'Field group saved. Existing forms keep their original questions.':($additionalFormModule !== null ? 'Form definition saved. Submission collection is not connected yet.' : 'Form saved. New ' . ($page === 'recruitment-form' ? 'inquiries' : 'applications') . ' will use it.')]);
            exit;
        }
        if (!$apiRequest) {
            $savedId = DemoApplications::saveApplication($id, $_POST);
            \App\Core\WorkspaceConfiguration::commit();
            $savedFormId = DemoApplications::record($savedId)['form_id'] ?? 'general';
            \App\Core\DraftRecovery::saved('application', $id ?: ($savedFormId === 'general' ? 'new' : 'new-' . $savedFormId));
            header('Location: ' . page_url('application-edit', $savedId) . '&saved=1', true, 303);
            exit;
        }
    } catch (\RuntimeException $error) {
        $status = $error instanceof ApplicationValidation ? 422 : (in_array($error->getCode(), [403, 404, 409, 422], true) ? $error->getCode() : 500);
        http_response_code($status);
        if ($apiRequest) { $apiResult = ['success' => false, 'message' => $error->getMessage()]; }
        if ($userRequest) { $userErrors = [$error->getMessage()]; }
        if ($deleteListRequest || $mappingRequest || $schemaRequest || $listRequest || $explorerRequest || $editorChoicesRequest || $choiceSearchRequest || $listPageRequest || $listCsvRequest) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $error->getMessage()]);
            exit;
        }
        if ($inquiryRequest || $followupRequest || $linkRequest) { $recruitmentErrors = $error instanceof ApplicationValidation ? $error->errors : [$error->getMessage()]; }
        else { $applicationErrors = $error instanceof ApplicationValidation ? $error->errors : [$error->getMessage()]; }
    }
}
$title = $page === 'forbidden' ? 'Access denied' : ($page === 'work' && !$isAdmin ? $roleLabel . ' workspace' : ($pages[$page][0] ?? 'Page not found'));
$applicantSigninSettings = $page === 'signin' && ($_GET['tab'] ?? '') === 'applicant';
if ($page === 'signin') {
    $title = match (true) {
        $registrationEditorRequested => 'Create account form editor',
        $applicantSigninSettings => 'Applicant sign-in',
        default => 'Google sign-in',
    };
}
$applicationPage = in_array($page, ['form-editor','admissions', 'application-edit', 'application-start', 'application-form', 'application-form-preview', 'application-forms', 'validation-lists', 'validation-list-edit','application-import','field-groups','field-group','field-group-preview'], true);
$recruitmentPage = in_array($page, ['recruiting', 'recruiting-events', 'event-edit', 'prospects', 'prospect', 'inquiry-new', 'inquiry', 'event', 'prospect-link-preview', 'recruitment-form', 'recruitment-form-preview', 'recruitment-forms'], true);
$viewName = in_array($page, ['person', 'event'], true) ? 'show' : (in_array($page, ['application-edit', 'validation-list-edit'], true) ? 'edit' : 'index');
$viewName = ['recruiting-events' => 'events', 'prospects' => 'prospects', 'prospect' => 'prospect', 'inquiry-new' => 'inquiry-new', 'inquiry' => 'inquiry', 'prospect-link-preview' => 'link-preview', 'event-edit'=>'event-edit','inquiry-start'=>'inquiry-start', 'recruitment-form' => 'form'][$page] ?? $viewName;
if ($page === 'application-forms') { $viewName = 'forms'; }
if ($page === 'recruitment-forms') { $viewName = 'forms'; }
if ($formHubModule !== null && !in_array($page, ['forbidden','not-found'], true)) {
    $pages[$page] = ['Form Editor', 'FormEditor'];
    $title = 'Form Editor';
    $viewName = 'index';
}
if ($page === 'crm-config' && ($_GET['tab'] ?? '') === 'sessions') { $viewName = 'sessions'; }
if ($page === 'password') { $viewName = 'password'; }
if ($page === 'profile') { $viewName = 'profile'; }
if ($page === 'application-start') { $viewName = 'start'; }
if ($page === 'application-import') { $viewName = 'import'; }
if (in_array($page, ['application-form-preview', 'recruitment-form-preview'], true)) { $viewName = 'preview'; }
if ($page === 'application-form-preview' && ($_GET['portal'] ?? '') === '1') {
    require dirname(__DIR__) . '/modules/ApplicationForms/views/portal-preview.php';
    exit;
}
require dirname(__DIR__) . '/templates/layout-app.php';
