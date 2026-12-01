<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/People/ExternalPersonIdentities.php';
use App\Modules\People\ExternalPersonIdentities;
$directory = sys_get_temp_dir() . '/crm-person-identity-' . bin2hex(random_bytes(6));
mkdir($directory);
$path = $directory . '/identities.json';
$store = new ExternalPersonIdentities($path);
$assert = static function (bool $condition): void { if (!$condition) { throw new RuntimeException('Identity assertion failed.'); } };
$reject = static function (callable $action) use ($assert): void {
    try { $action(); } catch (RuntimeException) { return; }
    $assert(false);
};
try {
    $identity = ['connection' => 'ethos-default', 'personGuid' => '11111111-1111-4111-8111-111111111111', 'colleaguePersonId' => '0012345', 'caseHash' => str_repeat('a', 64), 'verifiedAt' => '2026-11-13T21:00:00Z'];
    $assert($store->forPerson('P1001') === []);
    $store->link('P1001', $identity);
    $assert($store->forPerson('P1001')[0]['institutionPersonId'] === '0012345');
    $assert($store->forPerson('P1002') === []);
    $before = file_get_contents($path);
    $store->link('P1001', $identity);
    $assert(file_get_contents($path) === $before);
    $reject(fn () => $store->link('P1002', $identity));
    $reject(fn () => $store->link('P1001', array_replace($identity, ['colleaguePersonId' => '9999999'])));
    $reject(fn () => $store->link('P1002', array_replace($identity, ['personGuid' => '22222222-2222-4222-8222-222222222222'])));
    $reject(fn () => $store->link('P1002', array_replace($identity, ['colleaguePersonId' => 12345])));
    $reject(fn () => $store->link('P1002', array_replace($identity, ['personGuid' => '00000000-0000-0000-0000-000000000000'])));
    $assert(file_get_contents($path) === $before);
    $store->link('P1002', array_replace($identity, ['connection' => 'second-campus']));
    $assert(count($store->forPerson('P1002')) === 1);
    file_put_contents($path, '{broken');
    $reject(fn () => $store->link('P1003', $identity));
    $assert(file_get_contents($path) === '{broken');
    echo "External person identity checks passed: leading zeros, idempotency, per-connection uniqueness, overwrite refusal, invalid evidence and corruption protection.\n";
} finally {
    foreach (glob($directory . '/*') as $file) { unlink($file); }
    rmdir($directory);
}
