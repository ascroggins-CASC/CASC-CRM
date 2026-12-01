<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/WorkspaceAccess.php';
use App\Core\WorkspaceAccess;

$data = require dirname(__DIR__) . '/src/Demo/data.php';
$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$matrix = [
    'admin' => ['work', 'people', 'person', 'admissions', 'applications', 'application-edit', 'application-form', 'validation-lists', 'validation-list-edit', 'recruiting', 'recruiting-events', 'event', 'prospects', 'prospect', 'inquiry-new', 'inquiry', 'prospect-link-preview', 'scholarships', 'users', 'theme', 'email', 'signin', 'migrations'],
    'admissions' => ['work', 'people', 'person', 'admissions', 'application-edit'],
    'recruitment' => ['work', 'recruiting', 'recruiting-events', 'event', 'prospects', 'prospect', 'inquiry-new', 'inquiry'],
    'scholarships' => ['work', 'people', 'person', 'scholarships'],
];
$matrix['admin'][] = 'recruitment-form';
  $matrix['admin'][] = 'application-forms';
$matrix['admin'][] = 'api-config';
$matrix['admissions_admin'] = array_merge($matrix['admissions'], ['application-form', 'application-forms', 'validation-lists', 'validation-list-edit']);
$matrix['recruitment_admin'] = array_merge($matrix['recruitment'], ['recruitment-form']);
$matrix['scholarships_admin'] = $matrix['scholarships'];
foreach ($matrix as $role => $allowed) {
    foreach ($matrix['admin'] as $page) {
        $expect(WorkspaceAccess::allows($role, $page) === in_array($page, $allowed, true), "$role: wrong permission for $page");
    }
    $scoped = WorkspaceAccess::scope($data, $role);
    if ($role === 'admin') {
        $expect($scoped === $data, 'Admin lost access to sample records');
        continue;
    }
    foreach (['admissions', 'scholarships', 'events'] as $key) {
        if (($key === 'events' ? 'recruitment' : $key) !== WorkspaceAccess::department($role)) {
            $expect($scoped[$key] === [], "$role: unrelated department data exposed");
        }
    }
    foreach (['tasks', 'activity'] as $key) {
        foreach ($scoped[$key] as $record) {
            $expect($record['area'] === WorkspaceAccess::ROLES[WorkspaceAccess::department($role)], "$role: unrelated $key exposed");
            $expect(isset($scoped['people'][$record['person']]), "$role: $key references a hidden person");
        }
    }
    $expect(count($scoped['tasks']) > 0, "$role: empty task demo");
}
foreach (WorkspaceAccess::ROLES as $role => $label) {
    foreach (['admissions', 'recruitment', 'scholarships'] as $module) {
        $expect(WorkspaceAccess::can($role, 'forms.manage', $module) === ($role === 'admin' || $role === $module . '_admin'), "$role: wrong form capability for $module");
        $expect(WorkspaceAccess::can($role, 'validation-lists.manage', $module) === ($module === 'admissions' && in_array($role, ['admin', 'admissions_admin'], true)), "$role: wrong list management for $module");
        $expect(!WorkspaceAccess::can($role, 'future-settings.manage', $module), 'Undefined config capability granted');
    }
    if ($role !== 'admin') { $expect(WorkspaceAccess::scope($data, $role) === WorkspaceAccess::scope($data, WorkspaceAccess::department($role)), 'Module admin data scope expanded'); }
}
$expect(!isset(WorkspaceAccess::scope($data, 'scholarships')['people']['P1004']), 'Scholarships can see an unrelated prospect');
$expect(!isset(WorkspaceAccess::scope($data, 'recruitment')['people']['P1006']), 'Recruitment can see an unrelated applicant');
$expect(!isset(WorkspaceAccess::scope($data, 'admissions')['people']['P1004']), 'Admissions can see an unrelated prospect');
foreach ([null, 'staff', 'unknown'] as $role) {
    foreach ($matrix['admin'] as $page) {
        $expect(!WorkspaceAccess::allows($role, $page), 'An invalid role was authorized');
    }
    foreach (WorkspaceAccess::scope($data, $role) as $records) {
        $expect($records === [], 'An invalid role received data');
    }
}
echo "Role permissions and department data scoping passed.\n";
