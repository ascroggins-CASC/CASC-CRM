<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
use App\Modules\ValidationLists\ReferenceMapping as Mapping;
$_SESSION = []; Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$expect = static function ($ok, $message) { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function ($action) { $rejected = false; try { $action(); } catch (RuntimeException) { $rejected = true; } if (!$rejected) { throw new LogicException('Invalid mapping/import accepted'); } };
$mapping = ['code' => '/classification/value', 'label' => '/name', 'description' => '/help/detail', 'active' => '/status/enabled', 'activeValue' => 'true'];
$input = ['name' => 'Decision choices', 'description' => '', 'source' => 'api', 'resource' => 'admission-decision-types', 'items' => [], 'mapping' => $mapping];
$list = Lists::save('', $input, 0);
$records = [
    ['id' => '00000000-0000-4000-8000-000000000001', 'classification' => ['value' => 'ADMIT'], 'name' => 'Admitted', 'help' => ['detail' => 'Source help'], 'status' => ['enabled' => true]],
    ['id' => '00000000-0000-4000-8000-000000000002', 'classification' => ['value' => 'DENY'], 'name' => 'Denied', 'help' => ['detail' => 'Other help'], 'status' => ['enabled' => false]],
];
$snapshot = ['fetchedAt' => '2026-11-10T14:00:00Z', 'resources' => [$list['resource'] => $records]];
$history = Apps::record('APP-1001');
Lists::refresh($list['id'], 1, static fn () => $snapshot);
$list = Lists::get($list['id']);
$expect(array_column(Lists::active($list), 'code') === ['ADMIT'], 'Mapped availability not applied');
$expect($list['items'][0]['label'] === 'Admitted' && $list['items'][0]['description'] === 'Source help', 'Nested code/help fields not imported');
$expect($list['items'][0]['ethosId'] === $records[0]['id'], 'Source identity lost');
$bad = $list; $bad['mapping']['code'] = '/id'; $reject(static fn () => Lists::save($list['id'], $bad, 2));
$bad = $list; $bad['connection'] = 'api_other'; $reject(static fn () => Lists::save($list['id'], $bad, 2));
$bad = $list; $bad['mapping']['description'] = '/password'; $reject(static fn () => Lists::save($list['id'], $bad, 2));
$list['items'][0]['description'] = 'Local help'; $list = Lists::save($list['id'], $list, 2);
$records[0]['name'] = 'Admitted, updated'; $records[0]['help']['detail'] = 'Changed upstream';
$snapshot['resources'][$list['resource']] = $records;
Lists::import($list['id'], 3, $snapshot); $list = Lists::get($list['id']);
$expect($list['items'][0]['label'] === 'Admitted, updated' && $list['items'][0]['description'] === 'Local help', 'Refresh lost mapped labels or local help');
$before = $list;
$records[1]['classification']['value'] = 'ADMIT'; $snapshot['resources'][$list['resource']] = $records;
$reject(static fn () => Lists::import($list['id'], 4, $snapshot));
$expect(Lists::get($list['id']) === $before, 'Duplicate mapped code caused partial changes');
$expect(Apps::record('APP-1001') === $history, 'Mapping/import changed a historical application');
$expect(Mapping::value(['a/b' => ['~code' => 0]], '/a~1b/~0code') === '0', 'Escaped pointer or zero scalar failed');
$distinct = Mapping::distinctValues([['state' => true], ['state' => false], ['state' => true], ['state' => 0], ['state' => null], ['state' => ''], ['state' => '0']], ['/state']);
$expect($distinct['/state'] === [null, '0', 'false', 'true'], 'Distinct values lost Blank, zero, or false');
$blank = Mapping::normalize(array_replace($mapping, ['activeValue' => null]));
$expect(array_key_exists('activeValue', $blank) && $blank['activeValue'] === null, 'Explicit Blank was discarded');
$reject(static fn () => Mapping::normalize(array_diff_key($mapping, ['activeValue' => true])));
$expect(Mapping::matchesAvailability(['status' => 'null'], '/status', 'null')
    && !Mapping::matchesAvailability(['status' => 'null'], '/status', null)
    && !Mapping::matchesAvailability(['status' => []], '/status', null), 'Blank matched a literal or structured value');
$fields = Mapping::fields([['profile' => ['code' => 'X', 'password' => 'hidden'], 'nullable' => null, 'array' => ['one']]]);
$expect(in_array('/profile/code', $fields, true) && in_array('/nullable', $fields, true) && !in_array('/profile/password', $fields, true), 'Unsafe/missing mapping field discovery');
$records[1]['classification']['value'] = 'DENY'; $snapshot['resources'][$list['resource']] = $records;
$edited = $before; $edited['items'][0]['description'] = 'Edited before loading'; $edited['items'][0]['active'] = false;
$loaded = Lists::saveAndRefresh($list['id'], $edited, 4, static fn () => $snapshot);
$expect($loaded['revision'] === 6 && $loaded['items'][0]['description'] === 'Edited before loading' && !$loaded['items'][0]['active'], 'Combined load lost pending local edits');
$sessionBefore = $_SESSION;
$edited = $loaded; $edited['name'] = 'An unsuccessful edit';
$reject(static fn () => Lists::saveAndRefresh($loaded['id'], $edited, 6, static function () { throw new RuntimeException('Synthetic offline error'); }));
$expect($_SESSION === $sessionBefore, 'Failed combined load partially saved settings or invalidated forms');
$reject(static fn () => Lists::saveAndRefresh('', $input, 0, static function () { throw new RuntimeException('Synthetic offline error'); }));
$expect($_SESSION === $sessionBefore, 'Failed new-list load left an orphan list');
$wrongSource = $snapshot; $wrongSource['connection'] = 'api_other';
$reject(static fn () => Lists::import($loaded['id'], $loaded['revision'], $wrongSource));
$expect($_SESSION === $sessionBefore, 'Wrong-connection snapshot changed list data');
$newRecords = [];
foreach (range(1, 25) as $n) { $newRecords[] = ['id' => sprintf('00000000-0000-4000-8000-%012d', $n), 'classification' => ['value' => 'VALUE' . $n], 'name' => 'Value ' . $n, 'status' => ['enabled' => true]]; }
$new = Lists::saveAndRefresh('', $input, 0, static fn () => ['fetchedAt' => '2026-11-10T15:00:00Z', 'resources' => [$input['resource'] => $newRecords]]);
$expect(count($new['items']) === 25, 'Combined load populated only preview rows');
$reject(static fn () => Lists::saveAndRefresh($loaded['id'], $edited, 6, static function ($resource, $connection) use ($loaded, $snapshot, $expect): array {
    $expect($resource === $loaded['resource'] && $connection === 'ethos-default', 'Wrong resource or connection was fetched');
    $expect(Lists::get($loaded['id']) === $loaded, 'Fetch started with uncommitted list changes');
    Lists::save($loaded['id'], array_replace($loaded, ['name' => 'Changed in another tab']), 6);
    $_SESSION['concurrent_request_marker'] = true;
    return $snapshot;
}));
$expect(Lists::get($loaded['id'])['revision'] === 7 && Lists::get($loaded['id'])['name'] === 'Changed in another tab'
    && $_SESSION['concurrent_request_marker'], 'Import overwrote changes made during the fetch');
$calls = 0;
$reject(static fn () => Lists::saveAndRefresh($new['id'], $new, 1, static function () use (&$calls) { $calls++; return []; }));
$expect($calls === 0, 'Stale combined load reached the API');
echo "Reference mapping checks passed: explicit nested fields, generic resources, availability, stable codes, source identity, local help, failed imports, and history.\n";
