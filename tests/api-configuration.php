<?php
declare(strict_types=1);
// Copy the service into an isolated fixture root; never read/write the campus configuration.
$root = sys_get_temp_dir() . '/crm-api-config-' . bin2hex(random_bytes(8));
foreach (['', '/config', '/modules', '/modules/ApiConfig', '/scripts', '/src', '/src/Core'] as $directory) { mkdir($root . $directory); }
copy(dirname(__DIR__) . '/src/Core/SampleData.php', $root . '/src/Core/SampleData.php');
copy(dirname(__DIR__) . '/modules/ApiConfig/EthosConfiguration.php', $root . '/modules/ApiConfig/EthosConfiguration.php');
foreach (['ApiConnections.php', 'EthosResourceCatalog.php'] as $file) { copy(dirname(__DIR__) . '/modules/ApiConfig/' . $file, $root . '/modules/ApiConfig/' . $file); }
require $root . '/modules/ApiConfig/EthosConfiguration.php';
require $root . '/modules/ApiConfig/ApiConnections.php';
use App\Modules\ApiConfig\EthosConfiguration as Config;
use App\Modules\ApiConfig\ApiConnections as Connections;
$expect = static function ($ok, $message) { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function ($action) { $rejected = false; try { $action(); } catch (RuntimeException) { $rejected = true; } if (!$rejected) { throw new LogicException('Invalid configuration accepted'); } };
try {
    $input = ['config_revision' => 'new', 'environment' => 'CoCampus TEST', 'api_key' => 'MOCK_TEST_KEY_123', 'academic-periods' => '16', 'academic-programs' => '15'];
    $expect(isset(Connections::all()[Connections::DEFAULT]), 'Demo lost its example connection');
    $_SESSION['include_examples'] = false;
    $expect(Connections::all() === [], 'Clean workspace listed an unsaved example connection');
    Config::save($input);
    $expect(isset(Connections::all()[Connections::DEFAULT]), 'Clean workspace hid a configured connection');
    $expect(Config::display()['keyConfigured'] && !isset(Config::display()['api_key']), 'Key exposed in display settings');
    $reject(static fn () => Config::save($input));
    $input['config_revision'] = Config::revision(); $input['api_key'] = ''; $input['environment'] = 'Updated TEST';
    Config::save($input);
    $raw = json_decode(file_get_contents($root . '/config/ethos.local.json'), true);
    $expect($raw['api_key'] === 'MOCK_TEST_KEY_123', 'Blank password discarded saved key');
    $input['config_revision'] = Config::revision(); $input['environment'] = 'PRODUCTION';
    $reject(static fn () => Config::save($input));
    $input['environment'] = 'TEST'; $input['academic-periods'] = '16; command';
    $reject(static fn () => Config::save($input));
    // Exercise the real native process bridge with a synthetic script, without HTTP.
    file_put_contents($root . '/scripts/ethos-admin.ps1', "param([string]\$Action)\n@{success=\$true;message='Synthetic connection successful'} | ConvertTo-Json -Compress\n");
    $result = Config::run('test');
    $expect($result['success'] && $result['message'] === 'Synthetic connection successful', 'Process bridge did not parse success');
    file_put_contents($root . '/scripts/ethos-admin.ps1', "param([string]\$Action)\n@{success=\$false;message='HTTP 401 MOCK_TEST_KEY_123'} | ConvertTo-Json -Compress\n");
    $result = Config::run('test');
    $expect(!$result['success'] && $result['message'] === 'HTTP 401 [hidden]', 'Process bridge did not redact failure');
    $reject(static fn () => Config::run('arbitrary-action'));
    $defaultRevision = Config::revision();
    $named = ['config_revision' => 'new', 'connection_name' => 'Another campus TEST', 'provider' => 'ethos', 'sis' => 'banner', 'environment' => 'Banner TEST', 'api_key' => 'MOCK_NAMED_KEY_456'];
    Config::save($named, 'api_banner');
    $expect(Config::revision() === $defaultRevision, 'New connection changed legacy configuration');
    $expect(Connections::get('api_banner')['sis'] === 'banner' && count(Connections::all()) === 2, 'Named connection metadata missing');
    $expect(!str_contains(json_encode(Connections::all()), 'MOCK_'), 'Registry exposed credentials');
    $named['config_revision'] = Config::revision('api_banner'); $named['api_key'] = '';
    Config::save($named, 'api_banner');
    $reject(static fn () => Connections::requireImportSupport('api_banner'));
    Connections::requireImportSupport(Connections::DEFAULT);
    $reject(static fn () => Connections::get('../ethos.local'));
    $reject(static fn () => Connections::get('missing'));
    $bad = $named; $bad['config_revision'] = Config::revision('api_banner'); $bad['provider'] = 'unimplemented';
    $reject(static fn () => Config::save($bad, 'api_banner'));
    file_put_contents($root . '/scripts/ethos-admin.ps1', "param([string]\$Action,[string]\$ConnectionId='ethos-default')\n@{success=\$false;message=(\$ConnectionId + ' MOCK_NAMED_KEY_456')} | ConvertTo-Json -Compress\n");
    $result = Connections::run('test', '', 'api_banner');
    $expect($result['message'] === 'api_banner [hidden]', 'Native bridge used or exposed the wrong connection key');
    echo "API configuration checks passed: private saves, blank-key preservation, revision checks, TEST validation, native bridge success/failure, secret redaction.\n";
} finally {
    foreach (['/config/ethos.local.json', '/config/api-connections/api_banner.json', '/modules/ApiConfig/ApiConnections.php', '/modules/ApiConfig/EthosResourceCatalog.php', '/modules/ApiConfig/EthosConfiguration.php', '/scripts/ethos-admin.ps1'] as $file) { if (is_file($root . $file)) { unlink($root . $file); } }
    if (is_dir($root . '/config/api-connections')) { rmdir($root . '/config/api-connections'); }
    unlink($root . '/src/Core/SampleData.php');
    foreach (['/modules/ApiConfig', '/modules', '/scripts', '/config', '/src/Core', '/src', ''] as $directory) { rmdir($root . $directory); }
}
