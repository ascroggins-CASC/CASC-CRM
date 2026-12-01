<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/modules/Users/StaffUsers.php';
use App\Modules\Users\StaffUsers;
try {
    if (StaffUsers::enabled()) { throw new RuntimeException('Staff sign-in is already initialized; existing accounts were not changed.'); }
    $password = bin2hex(random_bytes(16));
    $path = dirname(__DIR__) . '/storage/staff-login-setup.txt';
    // Save privately before activation so the initial account is not inaccessible.
    if (file_put_contents($path, "Username: admin\nPassword: $password\nSign in at /login.php. This password stays valid until changed.\n", LOCK_EX) === false) { throw new RuntimeException('Initial credentials could not be saved privately.'); }
    StaffUsers::bootstrap(['first_name' => 'CRM', 'last_name' => 'Administrator', 'username' => 'admin', 'email' => 'admin@localhost.test'], $password);
    echo "Named staff sign-in enabled. Initial login details are in storage/staff-login-setup.txt.\nNo invitation was sent. No Colleague record was changed.\n";
} catch (Throwable) { fwrite(STDERR, "Staff sign-in setup stopped; no existing account was replaced. Inspect private storage and setup prerequisites.\n"); exit(1); }
