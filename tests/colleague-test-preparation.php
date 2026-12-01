<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Admissions/ColleagueTestPreparation.php';
use App\Modules\Admissions\ColleagueTestPreparation as Preparation;
$expect = static function ($ok, $message) { if (!$ok) { throw new RuntimeException($message); } };
$input = ['firstName' => 'Integration', 'lastName' => 'Fixture', 'dateOfBirth' => '2000-01-01', 'ssn' => '000000000', 'termCode' => 'FUTURE', 'programCode' => 'TEST.PROG'];
$data = [
    'academic-periods' => [['id' => '00000000-0000-4000-8000-000000000001', 'code' => 'FUTURE', 'category' => ['type' => 'term'], 'endOn' => '2099-12-31T00:00:00Z']],
    'academic-programs' => [['id' => '00000000-0000-4000-8000-000000000002', 'code' => 'TEST.PROG', 'status' => 'active']],
];
$calls = [];
$read = static function ($resource) use (&$calls, $data) { $calls[] = $resource; return $data[$resource]; };
$prepared = Preparation::prepare($input, $read);
$expect($calls === ['academic-periods', 'academic-programs'], 'Preparation requested a person/application operation');
$expect($prepared['mode'] === 'prepare-only' && $prepared['applicationTemplate']['applicant']['id'] === null, 'Preparation implied a resolved person or submission');
$expect($prepared['personRequest']['matchingCriteria']['credential'] === ['type' => 'ssn', 'value' => $input['ssn']], 'Credential representation incorrect');
$expect($prepared['personRequest']['matchingCriteria']['dateOfBirth'] === '2000-01-01', 'DOB was reformatted incorrectly');
$expect($prepared['applicationTemplate']['academicPeriod']['id'] === $data['academic-periods'][0]['id'], 'Term code was not resolved to GUID');
$reject = static function ($input, $reader) use ($expect): void {
    $rejected = false;
    try { Preparation::prepare($input, $reader); } catch (RuntimeException $error) { $rejected = true; $expect(!str_contains($error->getMessage(), $input['ssn']), 'Validation exposed the supplied identifier'); }
    $expect($rejected, 'Invalid test preparation accepted');
};
$bad = $input; $bad['dateOfBirth'] = '2000-02-30'; $reject($bad, $read);
$bad = $input; $bad['ssn'] = 'SENSITIVE_INVALID_IDENTIFIER'; $reject($bad, $read);
$bad = $input; $bad['termCode'] = 'MISSING'; $reject($bad, $read);
$inactive = $data; $inactive['academic-programs'][0]['status'] = 'inactive';
$reject($input, static fn ($resource) => $inactive[$resource]);
$duplicates = $data; $duplicates['academic-periods'][] = $duplicates['academic-periods'][0];
$reject($input, static fn ($resource) => $duplicates[$resource]);
echo "Colleague TEST preparation checks passed: read-only lookups, DOB/identifier validation, unique GUID resolution, active programs, and unresolved-person template.\n";
