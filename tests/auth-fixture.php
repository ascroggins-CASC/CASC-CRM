<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Users/StaffUsers.php';
use App\Modules\Users\StaffUsers;
$directory = dirname(StaffUsers::path());
if (PHP_SAPI !== 'cli' || !getenv('CRM_STAFF_STORE') || !str_starts_with(basename($directory), 'crm-staff-http-') || !str_starts_with(str_replace('\\', '/', $directory), str_replace('\\', '/', sys_get_temp_dir()) . '/')) { exit(1); }
$password = 'Synthetic test passphrase 2026!';
StaffUsers::bootstrap(['first_name' => 'Synthetic', 'last_name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.test'], $password);
foreach (['admissions_admin', 'admissions', 'recruitment_admin', 'recruitment', 'scholarships_admin', 'scholarships'] as $role) {
    StaffUsers::save('', ['first_name' => 'Synthetic', 'last_name' => 'Staff', 'username' => $role, 'email' => $role . '@example.test', 'roles' => [$role], 'password' => $password, 'password_confirm' => $password], 0);
}
echo "Synthetic accounts initialized in isolated temporary storage.\n";
