<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Recruiting\DemoRecruitment as Recruitment;
use App\Modules\Recruiting\DemoRecruitmentForms as Forms;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$_SESSION = [];
$expect = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function (callable $action, int $code = 422) use ($expect): void {
    try { $action(); } catch (RuntimeException $error) { $expect($code === 422 ? $error instanceof ApplicationValidation : $error->getCode() === $code, 'Unexpected rejection: ' . $error->getMessage()); return; }
    throw new RuntimeException('Invalid form operation accepted');
};
$schema = Forms::schema();
$expect(!isset($_SESSION['application_demo']), 'Inquiry form created Admissions applications');
$expect($schema['fields'][0]['options'][0] === 'NURS', 'Recruitment default list missing');
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$admissions = Apps::schema();
$schema['fields'][] = ['id' => 'student_type', 'type' => 'radio', 'label' => 'Student type', 'help' => 'Choose one.', 'required' => true,
    'listId' => 'student_type', 'options' => ['FORGED'], 'optionDetails' => [['code' => 'FORGED', 'label' => 'Forged']]];
$saved = Forms::saveSchema($schema, 1);
$expect(end($saved['fields'])['options'] === ['FIRST', 'TRANSFER', 'RETURNING'], 'Recruitment trusted forged list options');
$expect(Apps::schema() === $admissions, 'Recruitment form altered Admissions form');
$reject(fn () => Forms::saveSchema($schema, 1), 409);
$bad = $saved; $bad['fields'][0]['listId'] = 'unknown';
$reject(fn () => Forms::saveSchema($bad, 2));
$input = ['first_name' => 'Form', 'last_name' => 'Visitor', 'email' => 'forms@example.com', 'subject' => 'A question', 'message' => 'Please send information.', 'contact_preference' => 'Email', 'form_revision' => '2'];
$reject(fn () => Forms::record($input));
$reject(fn () => Forms::record($input + ['answers' => ['student_type' => 'FORGED']]));
$input['answers'] = ['program' => 'NURS', 'student_type' => 'FIRST'];
$id = Forms::record($input);
$record = Recruitment::inquiry($id);
$expect($record['values']['student_type'] === 'FIRST', 'Stable code not stored');
$expect(Recruitment::prospect($record['prospect_id'])['program_interest'] === 'Nursing', 'Program display label missing');
$list = Lists::get('student_type'); $list['items'][0]['label'] = 'New student'; $list['items'][0]['description'] = 'Updated guide'; $list['items'][2]['active'] = false;
Lists::save('student_type', $list, 1);
$expect(Forms::schema()['revision'] === 3 && Apps::schema()['revision'] === 2, 'Shared list did not invalidate both form versions');
$expect(Recruitment::inquiry($id) === $record, 'Historical inquiry snapshot changed');
$expect(Forms::schema()['fields'][2]['optionDetails'][0]['label'] === 'New student', 'Live list label not refreshed');
$reject(fn () => Forms::record($input), 409);
$reject(fn () => Forms::saveSchema($saved, 2), 409);
$input['form_revision'] = '3'; $input['answers']['student_type'] = 'RETURNING';
$reject(fn () => Forms::record($input));
$local = Lists::save('', ['name' => 'Visit preference', 'description' => 'Recruitment-only reference usage', 'source' => 'local', 'resource' => '',
    'items' => [['code' => 'TOUR', 'label' => 'Campus tour', 'description' => 'A guided visit.', 'active' => true]]], 0);
$schema = Forms::schema(); $schema['fields'][] = ['id' => 'visit', 'type' => 'select', 'label' => 'Visit', 'help' => '', 'required' => false, 'listId' => $local['id'], 'options' => []];
Forms::saveSchema($schema, 3);
$disabled = $local; $disabled['items'][0]['active'] = false;
$reject(fn () => Lists::save($local['id'], $disabled, 1));
$expect(Lists::get($local['id']) === $local, 'Rejected list edit partially applied');
$local['items'][0]['label'] = 'Guided campus tour'; Lists::save($local['id'], $local, 1);
$expect(Forms::schema()['revision'] === 5 && Apps::schema()['revision'] === 2, 'Recruitment-only list invalidated unrelated form');
$schema = Forms::schema(); $schema['fields'] = []; Forms::saveSchema($schema, 5);
$expect(Recruitment::inquiry($id) === $record, 'Removing form fields deleted inquiry history');
$expect($record['schema']['fields'][2]['optionDetails'][0]['label'] === 'First-time college student', 'Saved historical choice label lost');
$coreLayout = \App\Modules\Recruiting\DemoRecruitmentForms::coreFields();
foreach ($coreLayout['head'] as $coreField) { $expect($coreField['width'] === 'half', 'Recruitment core preview field does not use two columns'); }
$expect($coreLayout['tail'][2]['width'] === 'full', 'Long inquiry message should stay full width');
echo "Recruitment forms passed: shared lists, forged choices, required answers, separate schemas, snapshots, inactive codes, stale saves/submissions, list invalidation and core preview columns.\n";
