<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/helpers.php';
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantPage.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantRegistration.php';
require dirname(__DIR__) . '/modules/Signin/DemoApplicantAccounts.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantAccounts.php';
require_once dirname(__DIR__) . '/modules/Signin/GoogleApplicantSignin.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantEmailVerification.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantRateLimit.php';

use App\Core\CrmModules;
use App\Core\Database;
use App\Core\DemoAccess;
use App\Modules\Signin\ApplicantAccounts;
use App\Modules\Signin\ApplicantEmailVerification;
use App\Modules\Signin\ApplicantPage;
use App\Modules\Signin\ApplicantRateLimit;
use App\Modules\Signin\ApplicantRegistration;
use App\Modules\Signin\DemoApplicantAccounts;
use App\Modules\Signin\GoogleApplicantSignin;
use App\Modules\Theme\ThemeSettings;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');
$preview = DemoAccess::isLocalPreview();
$liveApplicant = ApplicantAccounts::enabled() && PHP_SAPI === 'fpm-fcgi' && ($_SERVER['HTTPS'] ?? '') === 'on';
if (!$preview && !$liveApplicant) { http_response_code(404); exit('Page not found.'); }
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$screen = $_GET['view'] ?? 'login';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST'); http_response_code(405); exit('Method not allowed.');
}
if (!in_array($screen, ['login', 'register', 'recover', 'verify', 'applications', 'google-return', 'email-start', 'email-confirm', 'email-sent'], true)) {
    http_response_code(404); exit('Page not found.');
}

$go = static function (string $view = 'login'): never {
    header('Location: ./applicant.php' . ($view === 'login' ? '' : '?view=' . $view), true, 303);
    exit;
};
$registrationErrors = [];
$registrationValues = [];
$accountNotice = '';
$googleConfig = $mailConfig = null;
$registrationEmail = '';
$address = $_SERVER['REMOTE_ADDR'] ?? '';
try {
    $admissionsOpen = CrmModules::enabled('admissions');
    $scholarshipsOpen = CrmModules::enabled('scholarships');
    if (!$admissionsOpen && !$scholarshipsOpen) { http_response_code(404); exit('Page not found.'); }
    if ($liveApplicant) {
        try {
            $mailConfig = ApplicantEmailVerification::configuration();
        } catch (Throwable) {
            error_log('Applicant verification mail configuration could not be loaded.');
        }
        try {
            $googleConfig = ApplicantPage::current()['google_enabled'] ? GoogleApplicantSignin::configuration() : null;
        } catch (RuntimeException) {
            error_log('Applicant Google sign-in configuration could not be loaded.');
        }
        if (!$mailConfig && !$googleConfig) { http_response_code(503); exit('The applicant portal is temporarily unavailable.'); }
        ApplicantAccounts::start();
    } else {
        DemoAccess::start();
    }
    $applicantCsrf = $_SESSION['applicant_csrf'] ??= bin2hex(random_bytes(32));
    $googleProfile = $_SESSION['applicant_google_profile'] ?? null;
    if ($googleProfile && $googleProfile['expires'] < time()) {
        unset($_SESSION['applicant_google_profile']);
        $googleProfile = null;
    }

    $emailProfile = $mailConfig ? ($_SESSION['applicant_verified_email'] ?? null) : null;
    if ($emailProfile && $emailProfile['expires'] <= time()) {
        unset($_SESSION['applicant_verified_email']);
        $emailProfile = null;
    }
    $verifiedEmail = $googleProfile['email'] ?? $emailProfile['email'] ?? null;
    if (in_array($screen, ['email-start', 'email-confirm', 'email-sent'], true) && !$mailConfig) {
        http_response_code(404); exit('Page not found.');
    }
    if ($screen === 'email-confirm' && $method === 'GET' && array_key_exists('token', $_GET)) {
        $_SESSION['applicant_email_token_hash'] = ApplicantEmailVerification::tokenHash($_GET['token']);
        $go('email-confirm');
    }

    if ($screen === 'google-return') {
        if (!$googleConfig || $method !== 'GET') { http_response_code(404); exit('Page not found.'); }
        try {
            $identity = GoogleApplicantSignin::finish($googleConfig, $_GET);
            $id = ApplicantAccounts::findGoogle($identity['subject']);
            if ($id !== null) {
                ApplicantAccounts::signIn($id);
                $go('applications');
            }
            session_regenerate_id(true);
            $_SESSION = ['applicant_google_profile' => $identity + ['expires' => time() + 1200]];
            $go('register');
        } catch (RuntimeException $error) {
            http_response_code(in_array($error->getCode(), [400, 422, 502], true) ? $error->getCode() : 503);
            $accountNotice = 'Google sign-in could not be completed. Please try again with a verified Gmail account.';
            $screen = 'login';
        }
    }

    if ($method === 'POST') {
        $action = $_POST['action'] ?? null;
        if (!in_array($action, ['register', 'verify', 'login', 'logout', 'google', 'postal-lookup', 'email-start', 'email-confirm'], true)) {
            header('Allow: GET'); http_response_code(405); exit('Method not allowed.');
        }
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($applicantCsrf, $token)) {
            http_response_code(403); exit('Reload this page before submitting.');
        }
        if ($action === 'postal-lookup') {
            header('Content-Type: application/json; charset=utf-8');
            if ($screen !== 'register' || ($liveApplicant && $verifiedEmail === null)) {
                http_response_code(403);
                echo '{"errors":["Open account registration before using ZIP lookup."]}';
                exit;
            }
            require_once dirname(__DIR__) . '/modules/ApiConfig/CustomPostalProviders.php';
            try {
                $places = \App\Modules\ApiConfig\CustomPostalProviders::lookupRequest($_POST);
                echo json_encode(['places' => $places], JSON_THROW_ON_ERROR);
            } catch (Throwable $error) {
                $code = $error->getCode();
                http_response_code(in_array($code, [409, 422, 429, 503], true) ? $code : 503);
                echo '{"errors":["ZIP lookup is unavailable. You can enter city and state manually."]}';
            }
            exit;
        }
        if ($action === 'email-start') {
            if (!$mailConfig || $screen !== 'email-start') { http_response_code(404); exit('Page not found.'); }
            $registrationEmail = ApplicantRegistration::email($_POST['email'] ?? null);
            if (strlen($registrationEmail) > 254 || !filter_var($registrationEmail, FILTER_VALIDATE_EMAIL)) {
                http_response_code(422);
                $accountNotice = 'Enter a valid email address.';
            } else {
                try {
                    $db = Database::connect();
                    ApplicantRateLimit::check($db, 'verification-send', $address, $registrationEmail);
                    ApplicantEmailVerification::send($db, $mailConfig, $registrationEmail);
                    $go('email-sent');
                } catch (RuntimeException $error) {
                    http_response_code($error->getCode() === 429 ? 429 : 503);
                    $accountNotice = $error->getCode() === 429 ? $error->getMessage()
                        : 'Verification email could not be sent. Please try again later.';
                }
            }
        }
        if ($action === 'email-confirm') {
            if (!$mailConfig || $screen !== 'email-confirm') { http_response_code(404); exit('Page not found.'); }
            $emailTokenHash = $_SESSION['applicant_email_token_hash'] ?? null;
            try {
                $db = Database::connect();
                ApplicantRateLimit::check($db, 'verification-confirm', $address);
                $email = $emailTokenHash === null ? null : ApplicantEmailVerification::consume($db, $emailTokenHash);
                unset($_SESSION['applicant_email_token_hash']);
                if ($email !== null) {
                    session_regenerate_id(true);
                    $_SESSION = ['applicant_verified_email' => ['email' => $email, 'expires' => time() + 1800]];
                    $go('register');
                }
                http_response_code(422);
            } catch (RuntimeException $error) {
                if ($error->getCode() !== 429) { throw $error; }
                http_response_code(429);
                $accountNotice = $error->getMessage();
            }
        }
        if ($action === 'logout') {
            if ($liveApplicant) {
                $_SESSION = [];
                session_regenerate_id(true);
            } else {
                DemoApplicantAccounts::signOut();
            }
            $go();
        }
        if ($action === 'google') {
            if (!$googleConfig) { http_response_code(404); exit('Google sign-in is unavailable.'); }
            header('Location: ' . GoogleApplicantSignin::begin($googleConfig), true, 303);
            exit;
        }
        if ($action === 'verify') {
            if ($liveApplicant || !$preview || !DemoApplicantAccounts::confirm()) { $go(); }
            $go('applications');
        }
        if ($action === 'login') {
            $screen = 'login';
            $email = ApplicantRegistration::email($_POST['email'] ?? null);
            if ($liveApplicant) {
                if (!$mailConfig) { $go(); }
                try {
                    $db = Database::connect();
                    $email = strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
                    ApplicantRateLimit::check($db, 'password-login', $address, $email);
                    $id = ApplicantAccounts::authenticate($db, $email, $_POST['password'] ?? null);
                    if ($id !== null) {
                        ApplicantAccounts::signIn($id);
                        $go('applications');
                    }
                } catch (RuntimeException $error) {
                    if ($error->getCode() !== 429) { throw $error; }
                    http_response_code(429);
                    $accountNotice = $error->getMessage();
                }
            } elseif (DemoApplicantAccounts::authenticate($email, $_POST['password'] ?? null)) {
                $go('applications');
            }
            if ($accountNotice === '') {
                http_response_code(422);
                $accountNotice = $liveApplicant ? 'The email address or password is incorrect.'
                    : 'Sign-in details did not match a confirmed sample account.';
            }
        }
        if ($action === 'register') {
            if ($liveApplicant && $verifiedEmail === null) { $go($mailConfig ? 'email-start' : 'login'); }
            $screen = 'register';
            $registrationValues = array_intersect_key($_POST, ApplicantRegistration::CONTACT_FIELDS + array_fill_keys(['no_sms', 'international', 'state'], true));
            $registration = ApplicantRegistration::validate($_POST, $verifiedEmail, $googleProfile === null);
            $registrationErrors = $registration['errors'] ?? [];
            if ($registrationErrors === []) {
                try {
                    if ($liveApplicant) {
                        if ($googleProfile !== null) {
                            $id = ApplicantAccounts::registerGoogle($registration['profile'], $googleProfile['subject']);
                        } else {
                            ApplicantRateLimit::check(Database::connect(), 'register', $address, $verifiedEmail);
                            $id = ApplicantAccounts::registerEmail($registration['profile'], $_POST['password']);
                        }
                        ApplicantAccounts::signIn($id);
                        $go('applications');
                    }
                    DemoApplicantAccounts::register($registration['profile'], $_POST['password']);
                    $go('verify');
                } catch (RuntimeException $error) {
                    if (!in_array($error->getCode(), [409, 422, 429], true)) { throw $error; }
                    http_response_code($error->getCode());
                    $registrationErrors[] = $error->getMessage();
                }
            }
            if (http_response_code() < 400) { http_response_code(422); }
        }
    }

    $applicant = $liveApplicant ? ApplicantAccounts::user() : DemoApplicantAccounts::user();
    if ($screen === 'applications' && $applicant === null) { $go(); }
    if ($screen === 'verify' && ($liveApplicant || !$preview || !DemoApplicantAccounts::pending())) { $go(); }
    if ($liveApplicant && $screen === 'recover') { $go(); }
    if ($liveApplicant && $screen === 'register' && $verifiedEmail === null) { $go($mailConfig ? 'email-start' : 'login'); }
    if ($screen === 'login' && $accountNotice === '' && $applicant !== null) { $go('applications'); }
    $settings = ApplicantPage::current();
    $siteTheme = ThemeSettings::current();
} catch (RuntimeException) {
    http_response_code(503); exit('The applicant portal is temporarily unavailable.');
}
$isEditor = false;
require dirname(__DIR__) . '/modules/Signin/views/applicant-page.php';
