<?php
declare(strict_types=1);

// Copy the service into an isolated fixture root.
$root = sys_get_temp_dir() . '/crm-api-config-' . bin2hex(random_bytes(8));
foreach (['', '/config', '/modules', '/modules/ApiConfig', '/src', '/src/Core', '/storage'] as $directory) { mkdir($root . $directory); }
$files = ['src/Core/SampleData.php', 'modules/ApiConfig/EthosConfiguration.php', 'modules/ApiConfig/EthosHttpClient.php',
    'modules/ApiConfig/ApiConnections.php', 'modules/ApiConfig/EthosResourceCatalog.php'];
foreach ($files as $file) { copy(dirname(__DIR__) . '/' . $file, $root . '/' . $file); }
putenv('CRM_STAFF_STORE=' . $root . '/storage/staff-users.json');
require $root . '/modules/ApiConfig/ApiConnections.php';

use App\Modules\ApiConfig\EthosConfiguration as Config;
use App\Modules\ApiConfig\ApiConnections as Connections;

$expect = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function (callable $action): void {
    try { $action(); } catch (RuntimeException) { return; }
    throw new LogicException('Invalid configuration accepted');
};
try {
    $input = ['config_revision'=>'new', 'environment'=>'CoCampus TEST', 'api_key'=>'MOCK_TEST_KEY_123',
        'academic-periods'=>'16', 'academic-programs'=>'15'];
    $expect(isset(Connections::all()[Connections::DEFAULT]), 'Demo lost its example connection');
    $_SESSION['include_examples'] = false;
    $expect(Connections::all() === [], 'Clean workspace listed an unsaved example connection');
    $legacyPath = $root . '/config/ethos.local.json';
    file_put_contents($legacyPath, json_encode($input, JSON_THROW_ON_ERROR));
    $input['config_revision'] = Config::revision();
    $input['api_key'] = '';
    Config::save($input);
    $privatePath = $root . '/storage/ethos-connections/ethos-default.json';
    $saved = json_decode(file_get_contents($privatePath), true, 8, JSON_THROW_ON_ERROR);
    $expect($saved['api_key'] === 'MOCK_TEST_KEY_123', 'Legacy key was not preserved in private storage');
    $expect(Config::display()['keyConfigured'] && !isset(Config::display()['api_key']), 'Key exposed in display settings');
    $reject(static fn () => Config::save($input));
    $input['config_revision'] = Config::revision();
    $reject(static fn () => Config::save(array_replace($input, ['environment'=>'PROD'])));
    $reject(static fn () => Config::save(array_replace($input, ['academic-periods'=>'16; command'])));
    $reject(static fn () => Config::run('arbitrary-action'));
    $reject(static fn () => Config::run('fetch', '../auth'));

    $revision = Config::revision();
    $named = ['config_revision'=>'new', 'connection_name'=>'Alternate TEST', 'provider'=>'ethos',
        'sis'=>'banner', 'environment'=>'Banner TEST', 'api_key'=>'MOCK_NAMED_KEY_456'];
    Config::save($named, 'api_banner');
    $expect(Config::revision() === $revision, 'Named connection changed default settings');
    $expect(Connections::get('api_banner')['sis'] === 'banner' && count(Connections::all()) === 2, 'Named connection was lost');
    $expect(!str_contains(json_encode(Connections::all()), 'MOCK_'), 'Registry exposed credentials');
    $named['config_revision'] = Config::revision('api_banner');
    $named['api_key'] = '';
    Config::save($named, 'api_banner');
    $reject(static fn () => Connections::requireImportSupport('api_banner'));
    Connections::requireImportSupport(Connections::DEFAULT);
    $reject(static fn () => Connections::get('../ethos.local'));
    $reject(static fn () => Connections::get('missing'));
    $reject(static fn () => Config::save(array_replace($named, ['config_revision'=>Config::revision('api_banner'), 'provider'=>'unknown']), 'api_banner'));
    echo "Ethos settings passed: private storage, legacy key preservation, revisions, TEST policy, named connections and credential redaction.\n";
} finally {
    $files = array_merge($files, ['config/ethos.local.json', 'storage/ethos-connections/ethos-default.json',
        'storage/ethos-connections/api_banner.json', 'storage/ethos-connections/connections.lock']);
    foreach ($files as $file) { if (is_file($root . '/' . $file)) { unlink($root . '/' . $file); } }
    foreach (['/modules/ApiConfig', '/modules', '/config', '/src/Core', '/src', '/storage/ethos-connections', '/storage', ''] as $directory) {
        if (is_dir($root . $directory)) { rmdir($root . $directory); }
    }
}
