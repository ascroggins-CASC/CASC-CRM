<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/modules/ApiConfig/ApiConnections.php';

use App\Modules\ApiConfig\ApiConnections;

$action = $argv[1] ?? '';
$connection = $argv[2] ?? ApiConnections::DEFAULT;
if (!in_array($action, ['test', 'resources', 'refresh'], true) || $argc > 3) {
    fwrite(STDERR, "Usage: php scripts/ethos.php test|resources|refresh [connection-id]\n");
    exit(2);
}

try {
    if ($action === 'refresh') { ApiConnections::requireImportSupport($connection); }
    $result = ApiConnections::run($action, '', $connection);
    fwrite($result['success'] ? STDOUT : STDERR, $result['message'] . PHP_EOL);
    if ($result['success'] && $action === 'resources') {
        foreach ($result['resources'] as $resource) { fwrite(STDOUT, $resource['name'] . PHP_EOL); }
    }
    exit($result['success'] ? 0 : 1);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
