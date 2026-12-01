<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/src/Core/DraftRecovery.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\DemoApplicantProfile as Profile;
use App\Modules\Applications\ApplicationValidation;
use App\Core\DraftRecovery;
$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$expect = static function (bool $ok, string $message) { if (!$ok) { throw new RuntimeException($message); } };
$profile = Profile::current();
$input = ['applicant_first_name' => 'Changed', 'applicant_last_name' => 'Legal Name', 'applicant_email' => 'changed@example.com', 'status' => 'Draft', 'revision' => '1', 'answers' => []];
$id = Apps::saveApplication('', $input); $record = Apps::record($id);
$expect($record['first_name'] === 'Changed' && $record['last_name'] === 'Legal Name' && $record['name'] === 'Changed Legal Name', 'Structured names not saved');
$expect(Profile::current() === $profile, 'Application changes rewrote profile');
$expect(Profile::names(['name' => 'Legacy Family Name']) === ['first_name' => 'Legacy', 'last_name' => 'Family Name'], 'Legacy full name was lost');
$core = array_column(Profile::coreFields()['head'], null, 'id');
$expect(!$core['core_middle_name']['required'] && !$core['core_suffix']['required'], 'Optional identity fields became required');
$withNames = $input + ['applicant_middle_name' => 'Example', 'applicant_suffix' => 'Jr.'];
$namedId = Apps::saveApplication('', $withNames);
$expect(Profile::optionalNames(Apps::record($namedId)) === ['middle_name' => 'Example', 'suffix' => 'Jr.'], 'Optional identity was not saved');
$withNames['revision'] = '1'; unset($withNames['applicant_middle_name'], $withNames['applicant_suffix']);
Apps::saveApplication($namedId, $withNames);
$expect(Apps::record($namedId)['middle_name'] === 'Example', 'Older client save erased optional identity');
foreach (['applicant_middle_name' => ['bad'], 'applicant_suffix' => str_repeat('x', 101)] as $key => $invalid) {
    try { Apps::saveApplication('', $input + [$key => $invalid]); throw new RuntimeException('Invalid optional name accepted'); } catch (ApplicationValidation) {}
}
$legacySchema = ['name' => 'Legacy name questions', 'description' => '', 'revision' => 1, 'fields' => [
    ['id' => 'middle_name', 'type' => 'text', 'label' => 'Middle name', 'help' => '', 'required' => false, 'options' => []],
    ['id' => 'name_suffix', 'type' => 'text', 'label' => 'Suffix', 'help' => '', 'required' => false, 'options' => []],
]];
$expect(Profile::withoutOptionalNameFields($legacySchema)['fields'] === [], 'Old optional name questions were duplicated');
$_SESSION['application_demo']['forms']['legacy_names'] = $legacySchema;
$legacyInput = $input + ['form_id' => 'legacy_names']; $legacyInput['answers'] = ['middle_name' => 'Older', 'name_suffix' => 'III'];
$legacyId = Apps::saveApplication('', $legacyInput);
$expect(Profile::optionalNames(Apps::record($legacyId)) === ['middle_name' => 'Older', 'suffix' => 'III'], 'Historical name answers lost');
$legacyInput['applicant_middle_name'] = 'Edited'; $legacyInput['applicant_suffix'] = 'II'; $legacyInput['answers'] = [];
Apps::saveApplication($legacyId, $legacyInput);
$expect(Apps::record($legacyId)['values'] === ['middle_name' => 'Edited', 'name_suffix' => 'II'], 'Historical snapshot name keys not preserved');
$expect(Profile::current() === $profile, 'Optional identity rewrote the profile');
$input['status'] = 'Ready for review'; $input['answers'] = ['term' => '2027SP', 'program' => 'NURS', 'student_type' => 'FIRST']; $input['applicant_last_name'] = '';
try { Apps::saveApplication('', $input); throw new RuntimeException('Missing legal name accepted'); } catch (ApplicationValidation) {}
$key = DraftRecovery::key('application', $id); $expect($key !== DraftRecovery::key('visitor-inquiry'), 'Recovery scopes overlap');
DraftRecovery::saved('application', $id); $receipt = DraftRecovery::receipts();
$expect(str_contains($receipt, $key) && !str_contains(DraftRecovery::receipts(), $key), 'Success receipts not one-time');
echo "Applicant profile defaults, editable legal identity, legacy names, validation, and recovery receipts passed.\n";
