<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/helpers.php';
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
require dirname(__DIR__) . '/modules/Theme/ThemeSettings.php';
use App\Core\StaffAuth;
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
$error = '';
try {
    if (!StaffAuth::enabled()) { http_response_code(404); exit('Staff sign-in has not been initialized.'); }
    if (!StaffAuth::start()) { http_response_code(403); exit('Sign-in is not available from this address.'); }
    if (StaffAuth::user()) { header('Location: ./', true, 303); exit; }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!StaffAuth::verifyToken($_POST['csrf'] ?? null)) { http_response_code(403); $error = 'This sign-in form expired. Please try again.'; }
        elseif (is_string($_POST['username'] ?? null) && strlen($_POST['username']) <= 64 && is_string($_POST['password'] ?? null)
            && StaffAuth::login($_POST['username'], $_POST['password'])) { header('Location: ./', true, 303); exit; }
        else { http_response_code(401); $error = 'Unable to sign in. Check your username and password, or try again later.'; }
    } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { header('Allow: GET, POST'); http_response_code(405); exit('Method not allowed.'); }
} catch (\RuntimeException) { http_response_code(503); $error = 'Staff sign-in is unavailable. Please contact the CRM administrator.'; }
$siteTheme = \App\Modules\Theme\ThemeSettings::current();
require dirname(__DIR__) . '/modules/Signin/views/login.php';
