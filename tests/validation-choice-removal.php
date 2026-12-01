<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Recruiting\DemoRecruitmentForms as Forms;
use App\Modules\Recruiting\DemoRecruitment as Recruitment;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$expect = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function (callable $action, int $code = 422) use ($expect): void {
    try { $action(); } catch (RuntimeException $error) { $expect($code === 422 ? $error instanceof ApplicationValidation : $error->getCode() === $code, 'Wrong rejection'); return; }
    throw new RuntimeException('Protected deletion succeeded');
};
$list = Lists::get('student_type');
$original = Apps::record('APP-1001');
$expect(Lists::usedCodes('student_type') === ['first'], 'Existing application usage was not backfilled');
$list['items'] = array_values(array_filter($list['items'], static fn ($item) => $item['code'] !== 'RETURNING'));
Lists::save('student_type', $list, 1);
$expect(Apps::schema()['revision'] === 2 && !in_array('RETURNING', Apps::schema()['fields'][3]['options'], true), 'Removal did not update live form');
$expect(Apps::record('APP-1001') === $original, 'Unused choice removal changed historical snapshot');
$expect(in_array('RETURNING', $original['schema']['fields'][3]['options'], true), 'Test needs an offered but unselected historical choice');
$list = Lists::get('student_type'); $used = $list;
$used['usedCodes'] = []; // Forged browser metadata is never authoritative.
$used['items'] = array_values(array_filter($used['items'], static fn ($item) => $item['code'] !== 'FIRST'));
$reject(fn () => Lists::save('student_type', $used, 2));
$expect(Lists::get('student_type') === $list, 'Failed deletion partially changed list');
$reject(fn () => Lists::save('student_type', $list, 1), 409);
$input = ['applicant_name' => 'Usage Test', 'applicant_email' => '', 'status' => 'Draft', 'revision' => '2', 'answers' => ['student_type' => 'TRANSFER']];
$id = Apps::saveApplication('', $input);
$input['revision'] = '1'; $input['answers']['student_type'] = '';
Apps::saveApplication($id, $input);
$list = Lists::get('student_type'); array_pop($list['items']);
$reject(fn () => Lists::save('student_type', $list, 2));
$expect(in_array('transfer', Lists::usedCodes('student_type'), true), 'Clearing answer erased prior usage');
$custom = Lists::save('', ['name' => 'Visits', 'description' => '', 'source' => 'local', 'resource' => '', 'items' => [
    ['code' => 'USED', 'label' => 'Used visit', 'description' => '', 'active' => true],
    ['code' => 'UNUSED', 'label' => 'Unused visit', 'description' => '', 'active' => true],
]], 0);
$schema = Forms::schema(); $schema['fields'][] = ['id' => 'visit', 'type' => 'select', 'label' => 'Visit', 'help' => '', 'required' => false, 'listId' => $custom['id'], 'options' => []];
Forms::saveSchema($schema, 1);
$inquiry = Forms::record(['first_name' => 'Test', 'last_name' => 'Visitor', 'email' => 'removal@example.com', 'contact_preference' => 'Email', 'subject' => 'Question', 'message' => 'Help', 'form_revision' => '2', 'answers' => ['visit' => 'USED']]);
$snapshot = Recruitment::inquiry($inquiry);
$delete = $custom; array_pop($delete['items']); Lists::save($custom['id'], $delete, 1);
$expect(Forms::schema()['revision'] === 3 && Recruitment::inquiry($inquiry) === $snapshot, 'Inquiry snapshot changed or form not invalidated');
$reject(fn () => Lists::save($custom['id'], array_replace($delete, ['items' => []]), 2));
// A used value in another list does not protect a same-named code here.
$other = Lists::save('', ['name' => 'Other', 'description' => '', 'source' => 'local', 'resource' => '', 'items' => $custom['items']], 0);
Lists::save($other['id'], array_replace($other, ['items' => []]), 1);
$expect(Lists::get($other['id'])['items'] === [], 'Usage was not scoped to list identity');
$api = Lists::save('', ['name' => 'Source test', 'description' => '', 'source' => 'local', 'resource' => '', 'items' => $custom['items']], 0);
$api['source'] = 'api'; $api = Lists::save($api['id'], $api, 1);
array_pop($api['items']);
$reject(fn () => Lists::save($api['id'], $api, 2));
$api['source'] = 'local'; Lists::save($api['id'], $api, 2);
$expect(count(Lists::get($api['id'])['items']) === 1, 'Unused API choice not removable after Custom conversion');
$only = Lists::save('', ['name' => 'Only', 'description' => '', 'source' => 'local', 'resource' => '', 'items' => [['code' => 'ONE', 'label' => 'One', 'description' => '', 'active' => true]]], 0);
$schema = Forms::schema(); $schema['fields'][] = ['id' => 'only', 'type' => 'select', 'label' => 'Only', 'help' => '', 'required' => false, 'listId' => $only['id'], 'options' => []];
Forms::saveSchema($schema, Forms::schema()['revision']);
$reject(fn () => Lists::save($only['id'], array_replace($only, ['items' => []]), 1));
echo "Choice removal passed: unused codes, application/inquiry usage, retained prior usage, snapshots, list identity, forged metadata, API ownership, stale writes, and active-choice guard.\n";
