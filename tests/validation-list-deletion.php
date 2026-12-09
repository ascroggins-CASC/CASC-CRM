<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$expect = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function (callable $action, int $status = 422) use ($expect): void {
    try { $action(); } catch (RuntimeException $error) {
        $expect($status === 422 ? $error instanceof ApplicationValidation : $error->getCode() === $status, 'Wrong rejection'); return;
    }
    throw new RuntimeException('Deletion should have been rejected');
};
$newList = static fn () => Lists::save('', ['name'=>'Deletion test', 'description'=>'', 'source'=>'local', 'resource'=>'', 'items'=>[['code'=>'ONE','label'=>'One','description'=>'','active'=>true]]], 0);
$unused = $newList();
$reject(fn () => Lists::delete($unused['id'], 0), 409);
$expect(Lists::get($unused['id']) !== null, 'Stale delete changed a list');
Lists::delete($unused['id'], 1);
$expect(Lists::get($unused['id']) === null, 'Unused list remains');
$reject(fn () => Lists::delete($unused['id'], 1), 404);
$starter = Lists::get('student_type');
$starterField = array_values(array_filter($_SESSION['application_demo']['schema']['fields'],
    static fn (array $field): bool => ($field['listId'] ?? '') === 'student_type'))[0];
$starterChoices = array_column(Lists::choicesForField($starter, $starterField), 'label');
Lists::delete('student_type', $starter['revision']);
$expect(Lists::get('student_type') === null, 'Removable starter list remains');
$detachedField = array_values(array_filter($_SESSION['application_demo']['schema']['fields'],
    static fn (array $field): bool => $field['id'] === $starterField['id']))[0];
$expect(!isset($detachedField['listId']) && $detachedField['options'] === $starterChoices, 'Starter form choices were lost');
foreach (['admissions', 'recruitment'] as $module) {
    $list = $newList();
    $field = ['id'=>'test_list','type'=>'select','listId'=>$list['id']];
    if ($module === 'admissions') { $_SESSION['application_demo']['forms']['secondary'] = ['fields'=>[$field]]; }
    else { $_SESSION['recruitment_forms']['secondary'] = ['fields'=>[$field]]; }
    $reject(fn () => Lists::delete($list['id'], 1));
    unset($_SESSION['application_demo']['forms']['secondary'], $_SESSION['recruitment_forms']['secondary']);
    $recordKey = $module === 'admissions' ? 'application_demo' : 'recruitment_demo';
    $recordsKey = $module === 'admissions' ? 'records' : 'inquiries';
    $_SESSION[$recordKey][$recordsKey]['deletion-test'] = ['schema'=>['fields'=>[$field]],'values'=>[]];
    $reject(fn () => Lists::delete($list['id'], 1));
    $_SESSION[$recordKey][$recordsKey]['deletion-test']['values']['test_list'] = 'ONE';
    Lists::usedCodes($list['id']);
    unset($_SESSION[$recordKey][$recordsKey]['deletion-test']);
    $reject(fn () => Lists::delete($list['id'], 1));
    $expect(Lists::get($list['id']) === $list, 'Protected list changed');
}
// Source ownership does not prevent removing a wholly unused imported list.
$api = $newList(); $_SESSION['validation_lists'][$api['id']]['source'] = 'api';
$_SESSION['validation_lists'][$api['id']]['syncedAt'] = gmdate('c');
Lists::delete($api['id'], 1);
$expect(Lists::get($api['id']) === null, 'Unused imported list remains');
echo "Validation list deletion passed: unused local/API lists, stale requests, missing lists, both modules, saved snapshots and retained usage.\n";
