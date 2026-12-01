<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
require dirname(__DIR__) . '/src/Core/DemoAccess.php';
use App\Core\StaffAuth;
header('Cache-Control: no-store');
if (!StaffAuth::enabled() || !StaffAuth::start() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !StaffAuth::verifyToken($_POST['csrf'] ?? null)) { http_response_code(403); exit('This sign-out request is not allowed.'); }
StaffAuth::logout();
header('Location: ./login.php', true, 303);
