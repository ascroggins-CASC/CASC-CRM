<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/StaffAuth.php';
require dirname(__DIR__) . '/modules/Signin/ApplicantAccounts.php';

use App\Core\SessionPolicy;
use App\Core\StaffAuth;
use App\Modules\Signin\ApplicantAccounts;

$path = sys_get_temp_dir() . '/crm-session-policy-test-' . bin2hex(random_bytes(8));
mkdir($path);
putenv('CRM_THEME_STORE=' . $path . '/theme.json');
session_save_path($path);
session_start();
$expect = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
try {
    $expect(ApplicantAccounts::allowsFpmRequest('fpm-fcgi', false, 'on', '1'), 'Nginx could not enable applicant accounts');
    $expect(ApplicantAccounts::allowsFpmRequest('fpm-fcgi', '1', 'on'), 'Legacy pool opt-in was lost');
    $expect(!ApplicantAccounts::allowsFpmRequest('fpm-fcgi', false, 'on'), 'Missing opt-in enabled applicant accounts');
    $expect(!ApplicantAccounts::allowsFpmRequest('fpm-fcgi', false, 'off', '1'), 'HTTP enabled applicant accounts');
    $expect(!ApplicantAccounts::allowsFpmRequest('cli-server', false, 'on', '1'), 'The preview server enabled live applicant accounts');
    $expect(!ApplicantAccounts::allowsFpmRequest('fpm-fcgi', false, 'on', ['1']), 'Invalid flag enabled applicant accounts');
    $expect(SessionPolicy::current()['values'] === SessionPolicy::DEFAULTS, 'Session defaults changed');
    SessionPolicy::save(['revision'=>'new', 'staff_idle'=>'15', 'staff_maximum'=>'90', 'applicant_maximum'=>'20', 'warning'=>'2']);
    ApplicantAccounts::signIn('synthetic');
    $expected = ['remaining'=>1200, 'warning'=>120, 'extendable'=>false];
    $actual = ApplicantAccounts::sessionStatus();
    $expect($actual['remaining'] >= 1199 && $actual['remaining'] <= 1200, 'Applicant session duration was not configured');
    $expect($actual['warning'] === $expected['warning'] && !$actual['extendable'], 'Wrong applicant warning policy');
    $config = SessionPolicy::current();
    SessionPolicy::save(array_replace($config['values'], ['revision'=>$config['revision'], 'applicant_maximum'=>60, 'warning'=>5]));
    $expect(ApplicantAccounts::sessionStatus()['warning'] === 120, 'An existing applicant lost its original warning');
    $_SESSION['applicant_account']['expires'] = time();
    $expect(ApplicantAccounts::user() === null, 'An expired applicant was allowed to load their account');

    $staffWindow = new ReflectionMethod(StaffAuth::class, 'window');
    $now = time();
    $policy = $config['values'];
    $beforeMaximum = ['seen'=>$now, 'started'=>$now - 5390, 'policy'=>$policy];
    $status = $staffWindow->invoke(null, $beforeMaximum);
    $expect($status['remaining'] <= 10 && !$status['extendable'], 'Staff activity bypassed the absolute cap');
    $status = $staffWindow->invoke(null, ['seen'=>$now - 901, 'started'=>$now - 1000, 'policy'=>$policy]);
    $expect($status['remaining'] === 0, 'Staff inactivity did not end the session');
} finally {
    session_destroy();
    putenv('CRM_THEME_STORE');
    foreach (glob($path . '/*') as $file) { unlink($file); }
    rmdir($path);
}
echo "Session policy passed: defaults, applicant duration, existing sessions, inactivity and absolute expiry.\n";
