<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$fixture = sys_get_temp_dir() . '/crm-person-link-' . bin2hex(random_bytes(6));
foreach (['scripts', 'modules/People', 'src/Demo', 'config', 'storage'] as $directory) { mkdir($fixture . '/' . $directory, 0777, true); }
copy($root . '/scripts/link-colleague-person.php', $fixture . '/scripts/link-colleague-person.php');
copy($root . '/modules/People/ExternalPersonIdentities.php', $fixture . '/modules/People/ExternalPersonIdentities.php');
$write = static fn (string $path, array $value) => file_put_contents($fixture . '/' . $path, json_encode($value, JSON_THROW_ON_ERROR));
$run = static function (string $person, int $expectedCode, string $expectedText) use ($fixture): void {
    $process = proc_open([PHP_BINARY, $fixture . '/scripts/link-colleague-person.php', '--crm-person=' . $person], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== $expectedCode || !str_contains($output, $expectedText) || str_contains($output, '0012345')) { throw new RuntimeException('Unexpected CLI linkage result.'); }
};
try {
    file_put_contents($fixture . '/src/Demo/data.php', '<?php return ' . var_export(['people' => ['P1001' => ['name' => 'Synthetic Applicant'], 'P1002' => ['name' => 'Different Applicant']]], true) . ';');
    $write('config/ethos.local.json', ['sis' => 'colleague']);
    $write('storage/colleague-test-prepared.json', ['mode' => 'prepare-only', 'connection' => 'ethos-default', 'connectionRevision' => hash_file('sha256', $fixture . '/config/ethos.local.json'), 'personRequest' => ['names' => ['legal' => ['firstName' => 'Synthetic', 'lastName' => 'Applicant']]]]);
    $hash = hash_file('sha256', $fixture . '/storage/colleague-test-prepared.json');
    $receipt = ['connection' => 'ethos-default', 'caseHash' => $hash, 'personId' => '11111111-1111-4111-8111-111111111111', 'outcome' => 'newPerson', 'verifiedAt' => '2026-11-13T21:00:00Z', 'verifiedFields' => ['legalFirstName', 'legalLastName', 'dateOfBirth']];
    $identity = ['connection' => 'ethos-default', 'caseHash' => $hash, 'personGuid' => $receipt['personId'], 'colleaguePersonId' => '0012345', 'verifiedAt' => '2026-11-13T21:00:00Z'];
    $write('storage/colleague-test-person-result.json', $receipt);
    $write('storage/colleague-test-person-identity.json', $identity);
    $run('UNKNOWN', 1, 'CRM person not found');
    $run('P1002', 1, 'differs from the verified test applicant');
    if (is_file($fixture . '/storage/person-external-identities.json')) { throw new RuntimeException('Failed selection created a link.'); }
    $run('P1001', 0, 'identity assigned');
    $run('P1001', 0, 'identity assigned');
    $before = file_get_contents($fixture . '/storage/person-external-identities.json');
    $identity['caseHash'] = str_repeat('f', 64); $write('storage/colleague-test-person-identity.json', $identity);
    $run('P1001', 1, 'not bound');
    if (file_get_contents($fixture . '/storage/person-external-identities.json') !== $before) { throw new RuntimeException('Mismatched case changed an identity.'); }
    echo "Person linkage CLI checks passed: explicit existing target, wrong-person guard, verified case binding, private output and idempotent assignment.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($fixture);
}
