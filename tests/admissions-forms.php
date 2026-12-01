<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$expect = static function (bool $ok, string $why): void { if (!$ok) { throw new RuntimeException($why); } };
$reject = static function (callable $action, int $code) use ($expect): void {
    try { $action(); } catch (RuntimeException $error) { $expect($error->getCode() === $code, 'Wrong rejection'); return; }
    throw new RuntimeException('Invalid operation accepted');
};
$legacy = Apps::schema(); $originalRecord = Apps::record('APP-1001');
$id = Apps::createForm('International admissions');
$otherId = Apps::createForm('Returning students');
$expect(count(Apps::forms()) === 3 && Apps::schema($id)['fields'] === [], 'Forms were not independently created');
$schema = Apps::schema($id);
$schema['fields'] = [$legacy['fields'][3]]; // Shared student type, referenced only by this new form after removing default reference.
Apps::saveSchema($schema, 1, $id);
$expect(Apps::schema() === $legacy && Apps::schema($otherId)['revision'] === 1, 'Saving one form changed another');
$reject(static fn () => Apps::saveSchema($schema, 1, $id), 409);
$reject(static fn () => Apps::schema('unknown'), 404);
$recordId = Apps::saveApplication('', ['form_id' => $id, 'revision' => '2', 'applicant_name' => 'Synthetic Applicant', 'applicant_email' => '', 'status' => 'Draft', 'answers' => ['student_type' => 'FIRST']]);
$snapshot = Apps::record($recordId);
$expect($snapshot['form_id'] === $id && $snapshot['schema']['name'] === 'International admissions', 'Application selected the wrong form');
$default = $legacy; $default['fields'] = [];
Apps::saveSchema($default, $legacy['revision']);
$list = Lists::get('student_type'); $list['items'][0]['description'] = 'Updated shared help';
Lists::save('student_type', $list, $list['revision']);
$expect(Apps::schema($id)['revision'] === 3 && Apps::schema()['revision'] === 2 && Apps::schema($otherId)['revision'] === 1, 'Shared list invalidation did not follow all form references');
$expect(Apps::record($recordId) === $snapshot && Apps::record('APP-1001') === $originalRecord, 'Form/list edits changed historical snapshots');
$reject(static fn () => Apps::saveApplication('', ['form_id' => $id, 'revision' => 2]), 409);
$reject(static fn () => Apps::saveApplication($recordId, ['form_id' => 'general', 'revision' => 1]), 0);
$list = Lists::get('student_type'); foreach ($list['items'] as &$item) { $item['active'] = false; } unset($item);
$reject(static fn () => Lists::save('student_type', $list, $list['revision']), 0);
echo "Admissions forms passed: independent forms, selection, stale saves, shared-list invalidation, last-active guard, and historical snapshots.\n";
