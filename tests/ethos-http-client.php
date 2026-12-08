<?php
declare(strict_types=1);

require dirname(__DIR__) . '/modules/ApiConfig/EthosHttpClient.php';

use App\Modules\ApiConfig\EthosHttpClient;

$key = 'SYNTHETIC_TEST_KEY';
$token = 'synthetic.test.token';
$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$reply = static fn (int $status, string $body, array $headers = []): array => compact('status', 'body', 'headers');
$auth = static fn (): array => $reply(200, json_encode($token, JSON_THROW_ON_ERROR));
$discovery = static function (string $method, string $path, string $credential) use ($auth, $key, $token, $reply, $assert): array {
    if ($method === 'POST' && $path === '/auth' && $credential === $key) { return $auth(); }
    $assert($method === 'GET' && $path === '/admin/available-resources' && $credential === $token, 'Unexpected discovery request');
    return $reply(200, '[{"name":"academic-periods"}]');
};
$assert(EthosHttpClient::run('test', '', $key, $discovery)['success'], 'Connection test failed');
$assert(EthosHttpClient::run('resources', '', $key, $discovery)['data'][0]['name'] === 'academic-periods', 'Discovery response was not preserved');

$assert(EthosHttpClient::run('resources', '', $key, $discovery)['resources'][0]['name'] === 'academic-periods',
    'Flat discovery response was not recognized');
foreach (['test', 'resources'] as $action) {
    $emptyCatalog = EthosHttpClient::run($action, '', $key,
        static fn (string $method): array => $method === 'POST' ? $auth() : $reply(200, '[]'));
    $assert(!$emptyCatalog['success'] && str_contains($emptyCatalog['message'], 'no available resources'), 'Empty resource catalog reported success');
}

$requests = [];
$paged = static function (string $method, string $path) use ($auth, $reply, &$requests): array {
    $requests[] = "$method $path";
    if ($path === '/auth') { return $auth(); }
    if (str_contains($path, 'offset=0')) { return $reply(200, '[{"id":"first"}]', ['x-total-count'=>'2']); }
    if (count(array_filter($requests, static fn (string $entry): bool => str_contains($entry, 'offset=1'))) === 1) {
        return $reply(401, 'PRIVATE_ERROR_BODY');
    }
    return $reply(200, '[{"id":"second"}]', ['x-total-count'=>'2']);
};
$result = EthosHttpClient::run('fetch', 'academic-programs', $key, $paged);
$assert($result['success'] && array_column($result['data'], 'id') === ['first', 'second'], 'Pagination or expired-token recovery failed');
$assert(count(array_filter($requests, static fn (string $entry): bool => $entry === 'POST /auth')) === 2, 'Token was not renewed once');
foreach ([
    $reply(200, '[]', ['x-total-count'=>'2']),
    $reply(200, '[{"id":"one"}]', []),
    $reply(200, '[]', ['x-total-count'=>'501']),
    $reply(301, 'PRIVATE_ERROR_BODY'),
] as $failure) {
    $bad = EthosHttpClient::run('fetch', 'academic-programs', $key,
        static fn (string $method): array => $method === 'POST' ? $auth() : $failure);
    $assert(!$bad['success'] && !isset($bad['data']) && !str_contains($bad['message'], 'PRIVATE_ERROR_BODY'), 'A partial response or server error leaked');
}
$preview = EthosHttpClient::run('preview', 'academic-periods', $key, static fn (string $method): array =>
    $method === 'POST' ? $auth() : $reply(200, '[{"id":"earlier","startOn":"2026-01-01"},{"id":"later","startOn":"2027-01-01"}]', ['x-total-count'=>'2']));
$assert($preview['order'] === 'startOn-desc' && $preview['data'][0]['id'] === 'later', 'Terms preview ordering changed');
$assert(!EthosHttpClient::run('fetch', '../auth', $key, static fn () => throw new LogicException('Unexpected request'))['success'], 'Invalid resource reached the transport');
$offsets = [];
$institutionPages = static function (string $method, string $path) use ($auth, $reply, $assert, &$offsets): array {
    if ($method === 'POST') {
        return $auth();
    }
    $assert(preg_match('~^/api/educational-institutions\?limit=100&offset=(\d+)$~', $path, $match) === 1, 'Unexpected institution request');
    $offset = (int) $match[1];
    $offsets[] = $offset;
    $rows = array_map(static fn (int $id): array => [
        'id' => $id, 'title' => "School $id", 'addresses' => ['unneeded fixture data'],
    ], range($offset + 1, min($offset + 100, 10001)));

    return $reply(200, json_encode($rows, JSON_THROW_ON_ERROR), ['x-total-count' => '10001']);
};
$institutions = EthosHttpClient::run('fetch', 'educational-institutions', $key, $institutionPages);
$assert($institutions['success'] && $offsets === range(0, 10000, 100), 'Large institution fetch did not request every page');
$assert(array_column($institutions['data'], 'id') === range(1, 10001), 'Institution fetch lost or duplicated records');
$assert($institutions['data'][0] === ['id' => 1, 'title' => 'School 1'], 'Institution fetch retained unneeded data');
$failedInstitutions = EthosHttpClient::run('fetch', 'educational-institutions', $key,
    static fn (string $method, string $path): array => str_ends_with($path, 'offset=100')
        ? $reply(200, '[]', ['x-total-count' => '10001']) : $institutionPages($method, $path));
$assert(!$failedInstitutions['success'] && !isset($failedInstitutions['data']), 'Institution fetch returned a partial list');
$oversizedInstitutions = EthosHttpClient::run('fetch', 'educational-institutions', $key,
    static fn (string $method): array => $method === 'POST' ? $auth() : $reply(200, '[]', ['x-total-count' => '50001']));
$assert(!$oversizedInstitutions['success'] && !isset($oversizedInstitutions['data']), 'Institution limit was not enforced');

$sample = EthosHttpClient::run('preview', 'student-types', $key,
    static function (string $method, string $path) use ($auth, $reply, $assert): array {
        if ($method === 'POST') {
            return $auth();
        }
        $assert(in_array($path, ['/api/student-types?limit=20&offset=0', '/api/student-types?limit=20&offset=5'], true),
            'Preview requested an unexpected page');
        $first = str_ends_with($path, 'offset=5') ? 6 : 1;
        $rows = array_map(static fn (int $id): array => ['id' => $id], range($first, $first + 19));
        return $reply(200, json_encode($rows, JSON_THROW_ON_ERROR), ['x-total-count' => '25']);
    });
$assert($sample['success'] && array_column($sample['data'], 'id') === range(25, 6), 'Preview did not return the last 20 rows in reverse order');

echo "Ethos HTTP transport passed: authentication, discovery, paging, token renewal, redacted errors, reference bounds, institution projections, and previews.\n";
