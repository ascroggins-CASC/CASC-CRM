<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/modules/People/ExternalPersonIdentities.php';
use App\Modules\People\ExternalPersonIdentities;

// Explicit native TEST linkage only. The demo role simulator cannot authorize this action.
$root = dirname(__DIR__);
try {
    $options = getopt('', ['crm-person:']);
    $crmId = $options['crm-person'] ?? null;
    if (!is_string($crmId) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $crmId)) { throw new RuntimeException('Supply the existing CRM person ID with --crm-person.'); }
    $people = (require $root . '/src/Demo/data.php')['people'];
    if (!isset($people[$crmId])) { throw new RuntimeException('CRM person not found. Create the originating CRM person before linking; no person is created by this command.'); }
    $read = static function (string $file) use ($root): array {
        $raw = @file_get_contents($root . '/storage/' . $file);
        if ($raw === false) { throw new RuntimeException('Required private verification evidence is missing.'); }
        try { $value = json_decode($raw, true, 24, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('Private verification evidence could not be read.'); }
        if (!is_array($value)) { throw new RuntimeException('Private verification evidence is invalid.'); }
        return $value;
    };
    $prepared = $read('colleague-test-prepared.json');
    $personReceipt = $read('colleague-test-person-result.json');
    $identity = $read('colleague-test-person-identity.json');
    $hash = hash_file('sha256', $root . '/storage/colleague-test-prepared.json');
    $connection = $prepared['connection'] ?? '';
    if (!is_string($connection) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $connection)) { throw new RuntimeException('Invalid prepared connection.'); }
    $configPath = $connection === 'ethos-default' ? $root . '/config/ethos.local.json' : $root . '/config/api-connections/' . $connection . '.json';
    if ($prepared['mode'] !== 'prepare-only' || !is_file($configPath) || hash_file('sha256', $configPath) !== ($prepared['connectionRevision'] ?? null)
        || ($personReceipt['caseHash'] ?? null) !== $hash || ($identity['caseHash'] ?? null) !== $hash
        || ($personReceipt['connection'] ?? null) !== $connection || ($identity['connection'] ?? null) !== $connection
        || ($personReceipt['personId'] ?? null) !== ($identity['personGuid'] ?? null)
        || !in_array($personReceipt['outcome'] ?? '', ['newPerson', 'existingPerson'], true)
        || empty($personReceipt['verifiedAt']) || array_diff(['legalFirstName', 'legalLastName', 'dateOfBirth'], $personReceipt['verifiedFields'] ?? []) !== []) {
        throw new RuntimeException('The verified identity is not bound to this resolved TEST case and connection.');
    }
    // Explicit ID selection is required; names only guard against choosing a different fixture.
    $legal = $prepared['personRequest']['names']['legal'];
    $expectedName = trim($legal['firstName'] . ' ' . $legal['lastName']);
    $normalize = static fn (string $value): string => strtolower(preg_replace('/\s+/u', ' ', trim($value)));
    if ($normalize($people[$crmId]['name']) !== $normalize($expectedName)) {
        throw new RuntimeException('The selected CRM person differs from the verified test applicant. No identity was assigned.');
    }
    (new ExternalPersonIdentities($root . '/storage/person-external-identities.json'))->link($crmId, $identity);
    echo "Verified Colleague identity assigned to the explicitly selected CRM person. Existing links are protected. No Colleague write was sent.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Identity linkage stopped: ' . ($exception instanceof RuntimeException ? $exception->getMessage() : 'Private evidence could not be processed.') . "\n");
    exit(1);
}
