<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Core/LanPreview.php';
use App\Core\LanPreview;
$assert = static function (bool $ok): void { if (!$ok) { throw new RuntimeException('LAN preview assertion failed.'); } };
$server = ['SERVER_NAME' => '10.42.7.17', 'HTTP_HOST' => '10.42.7.17:8000', 'REMOTE_ADDR' => '10.42.4.25'];
$assert(LanPreview::configuredRequest($server, '10.42.7.17', '10.42.4.0/22', 'cli-server'));
$assert(!LanPreview::configuredRequest($server, '10.42.7.17', '10.42.4.0/22', 'cli'));
foreach (['8.8.8.8', '10.42.8.1', '127.0.0.1', '::1', '10.42.4.999'] as $remote) {
    $assert(!LanPreview::configuredRequest(array_replace($server, ['REMOTE_ADDR' => $remote]), '10.42.7.17', '10.42.4.0/22', 'cli-server'));
}
foreach (['localhost:8000', '10.42.7.17:8000.evil.test', '10.42.7.17', '10.42.7.17:9000'] as $host) {
    $assert(!LanPreview::configuredRequest(array_replace($server, ['HTTP_HOST' => $host]), '10.42.7.17', '10.42.4.0/22', 'cli-server'));
}
$assert(!LanPreview::configuredRequest($server, '10.42.7.17', '10.42.4.0/0', 'cli-server'));
$assert(!LanPreview::configuredRequest(array_replace($server, ['REMOTE_ADDR' => '8.8.8.8', 'HTTP_X_FORWARDED_FOR' => '10.42.4.25']), '10.42.7.17', '10.42.4.0/22', 'cli-server'));
$assert(!LanPreview::configuredRequest(array_replace($server, ['SERVER_NAME' => '0.0.0.0']), '10.42.7.17', '10.42.4.0/22', 'cli-server'));
$assert(LanPreview::inSubnet('10.42.7.254', '10.42.4.0/22'));
$assert(!LanPreview::inSubnet('10.42.3.254', '10.42.4.0/22'));

$networks = ['10.42.0.0/16'];
foreach (['10.42.0.1', '10.42.9.71', '10.42.255.254'] as $remote) {
    $assert(LanPreview::configuredRequest(array_replace($server, ['REMOTE_ADDR' => $remote]), '10.42.7.17', '10.42.4.0/22', 'cli-server', $networks));
}
foreach (['10.41.255.254', '10.43.0.1', '8.8.8.8', '127.0.0.1', '::1'] as $remote) {
    $assert(!LanPreview::configuredRequest(array_replace($server, ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => '10.42.9.71']), '10.42.7.17', '10.42.4.0/22', 'cli-server', $networks));
}
$assert(!LanPreview::configuredRequest(array_replace($server, ['REMOTE_ADDR' => '10.42.9.71', 'HTTP_HOST' => 'evil.test:8000']), '10.42.7.17', '10.42.4.0/22', 'cli-server', $networks));
$assert(!LanPreview::configuredRequest(array_replace($server, ['REMOTE_ADDR' => '8.8.8.8']), '10.42.7.17', '10.42.4.0/22', 'cli-server', ['0.0.0.0/0', '8.8.0.0/16']));
echo "LAN request checks passed: exact bind/host/port, actual peer subnet, forwarded-header refusal and default denial.\n";
