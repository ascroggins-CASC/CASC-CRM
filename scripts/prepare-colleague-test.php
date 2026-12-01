<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/modules/ApiConfig/ApiConnections.php';
require dirname(__DIR__) . '/modules/Admissions/ColleagueTestPreparation.php';

use App\Modules\ApiConfig\ApiConnections;
use App\Modules\Admissions\ColleagueTestPreparation;

$root = dirname(__DIR__);
try {
    $raw = @file_get_contents($root . '/storage/colleague-test-input.json');
    if ($raw === false) { throw new RuntimeException('Create the private storage/colleague-test-input.json first.'); }
    try { $input = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); } catch (JsonException) { throw new RuntimeException('The private test input is invalid JSON.'); }
    if (!is_array($input)) { throw new RuntimeException('The private test input must be an object.'); }
    $connection = $input['connection'] ?? ApiConnections::DEFAULT;
    if (!is_string($connection)) { throw new RuntimeException('Choose a valid TEST connection.'); }
    ApiConnections::requireImportSupport($connection);
    $revision = ApiConnections::revision($connection);
    $prepared = ColleagueTestPreparation::prepare($input, static function (string $resource) use ($connection): array {
        $result = ApiConnections::run('fetch', $resource, $connection);
        if (!$result['success']) { throw new RuntimeException($result['message']); }
        return $result['data'];
    });
    if ($revision !== ApiConnections::revision($connection)) { throw new RuntimeException('The connection changed during preparation. Run it again.'); }
    $prepared['connection'] = $connection; $prepared['connectionRevision'] = $revision;
    $prepared['requests'] = [
        'person' => ['method' => 'POST', 'path' => '/api/person-matching-requests', 'accept' => 'application/vnd.hedtech.integration.v1+json',
            'contentType' => 'application/vnd.hedtech.integration.person-matching-requests-initiations-prospects.v1+json'],
        'application' => ['method' => 'POST', 'path' => '/api/admission-applications', 'accept' => 'application/vnd.hedtech.integration.v16.1.0+json',
            'contentType' => 'application/vnd.hedtech.integration.admission-applications-submissions.v1+json'],
    ];
    $temporary = tempnam($root . '/storage', 'colleague-prepare-');
    if ($temporary === false) { throw new RuntimeException('The private preparation file could not be saved.'); }
    try {
        if (file_put_contents($temporary, json_encode($prepared, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n", LOCK_EX) === false || !rename($temporary, $root . '/storage/colleague-test-prepared.json')) { throw new RuntimeException('The private preparation file could not be saved.'); }
    } finally { if (is_file($temporary)) { unlink($temporary); } }
    echo "TEST case prepared with live term/program GUIDs. SSN and payload contents are hidden.\n";
    echo "No person, matching request, or application was submitted. The applicant GUID must be resolved by person matching.\n";
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Preparation stopped: ' . $error->getMessage() . "\n");
    exit(1);
}
