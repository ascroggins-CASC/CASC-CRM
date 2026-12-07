<?php
declare(strict_types=1);
$directory = sys_get_temp_dir() . '/crm-staff-unit-' . bin2hex(random_bytes(6));
mkdir($directory);
putenv('CRM_STAFF_STORE=' . $directory . '/staff-users.json');
require dirname(__DIR__) . '/modules/Users/StaffUsers.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
use App\Core\StaffAuth;
use App\Modules\Users\StaffUsers;
$assert = static function (bool $ok): void { if (!$ok) { throw new RuntimeException('Staff account assertion failed.'); } };
$reject = static function (callable $action, int $code) use ($assert): void { try { $action(); } catch (RuntimeException $error) { $assert($error->getCode() === $code); return; } $assert(false); };
$details = ['first_name' => 'Synthetic', 'last_name' => 'Administrator', 'username' => 'admin', 'email' => 'admin@example.test'];
$password = 'Synthetic password for tests!';
try {
    $assert(StaffAuth::allowsFpmRequest('fpm-fcgi', '1', 'on'));
    $assert(!StaffAuth::allowsFpmRequest('fpm-fcgi', false, 'on'));
    $assert(StaffAuth::allowsFpmRequest('fpm-fcgi', false, 'on', '1'));
    $assert(!StaffAuth::allowsFpmRequest('fpm-fcgi', false, 'off', '1'));
    $assert(!StaffAuth::allowsFpmRequest('cli-server', false, 'on', '1'));
    $assert(!StaffAuth::allowsFpmRequest('fpm-fcgi', '1', 'off'));
    $assert(!StaffAuth::allowsFpmRequest('cgi-fcgi', '1', 'on'));
    $assert(!StaffAuth::allowsFpmRequest('cli-server', '1', 'on'));
    $assert(!StaffUsers::enabled());
    StaffUsers::bootstrap($details, $password);
    $assert(StaffUsers::enabled() && count(StaffUsers::all()) === 1);
    $reject(fn () => StaffUsers::bootstrap($details, $password), 409);
    $admin = array_values(StaffUsers::all())[0];
    $assert(!isset($admin['password_hash']));
    $assert(!str_contains(file_get_contents(StaffUsers::path()), $password));
    $assert(StaffUsers::authenticate('ADMIN', $password, '127.0.0.1')['id'] === $admin['id']);
    $assert(StaffUsers::authenticate('admin', 'wrong', '127.0.0.1') === null);
    $reject(fn () => StaffUsers::setActive($admin['id'], false, 1), 422);
    $input = ['first_name' => 'Synthetic', 'last_name' => 'Director', 'username' => 'director', 'email' => 'director@example.test', 'roles' => ['admissions_admin', 'admissions', 'scholarships'], 'password' => $password, 'password_confirm' => $password];
    $id = StaffUsers::save('', $input, 0);
    $assert(StaffUsers::get($id)['roles'] === ['admissions_admin', 'scholarships']);
    $reject(fn () => StaffUsers::save('', $input, 0), 422);
    $reject(fn () => StaffUsers::save($id, $input, 0), 409);
    $reject(fn () => StaffUsers::save('', array_replace($input, ['username' => 'short', 'email' => 'short@example.test', 'password' => 'short', 'password_confirm' => 'short']), 0), 422);
    StaffUsers::setActive($id, false, 1);
    $assert(StaffUsers::authenticate('director', $password, '127.0.0.2') === null);
    StaffUsers::setActive($id, true, 2);
    $user = StaffUsers::authenticate('director', $password, '127.0.0.2');
    $oldVersion = $user['auth_version'];
    $reject(fn () => StaffUsers::changePassword($id, $oldVersion, 'wrong', 'Changed synthetic password!', 'Changed synthetic password!'), 422);
    StaffUsers::changePassword($id, $oldVersion, $password, 'Changed synthetic password!', 'Changed synthetic password!');
    $assert(StaffUsers::get($id)['auth_version'] > $oldVersion);
    $assert(StaffUsers::authenticate('director', $password, '127.0.0.3') === null);
    $assert(StaffUsers::authenticate('director', 'Changed synthetic password!', '127.0.0.3') !== null);
    for ($i = 0; $i < 5; $i++) { $assert(StaffUsers::authenticate('admin', 'wrong', '127.0.0.4') === null); }
    $assert(StaffUsers::authenticate('admin', $password, '127.0.0.4') === null);
    $snapshot = file_get_contents(StaffUsers::path());
    unlink(StaffUsers::path());
    $assert(StaffUsers::enabled());
    $reject(fn () => StaffUsers::all(), 503);
    file_put_contents(StaffUsers::path(), $snapshot);
    $assert(count(StaffUsers::all()) === 2);
    echo "Staff accounts passed: durable hashes, bootstrap, validation, role normalization, activation, version revocation, password changes, throttling and fail-closed storage.\n";
} finally {
    foreach (glob($directory . '/*') as $file) { unlink($file); }
    rmdir($directory);
    putenv('CRM_STAFF_STORE');
}
