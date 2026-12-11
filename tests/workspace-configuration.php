<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
use App\Core\WorkspaceConfiguration as Config;
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Recruiting\DemoRecruitmentForms as Forms;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$directory = sys_get_temp_dir() . '/crm-shared-config-' . bin2hex(random_bytes(8));
mkdir($directory); putenv('CRM_WORKSPACE_CONFIG=' . $directory . '/configuration.json');
putenv('CRM_STAFF_STORE=' . $directory . '/staff-users.json');
$expect = static function (bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } };
try {
    putenv('CRM_WORKSPACE_CONFIG=' . $directory . '/clean.json');
    $_SESSION = ['setup_proof' => 'private'];
    Config::initialize();
    $expect($_SESSION === ['setup_proof' => 'private'], 'Clean initialization changed the setup session');
    $_SESSION = []; Config::load();
    Apps::seed(['admissions' => []]); Forms::seed();
    $groups = \App\Core\FormFieldGroups::class;
    $library = \App\Core\FieldGroupLibrary::class;
    $starterLists = $groups::starterLists();
    $starterIds = array_keys($groups::definitions());
    $expect(Apps::forms() === [] && Forms::forms() === [], 'Clean workspace loaded sample forms');
    $expect(Lists::all() === $starterLists && count($starterLists) === 4, 'Clean workspace did not start with the delivered lists');
    $months = Lists::get($groups::MONTHS_LIST_ID);
    $expect($months['name'] === 'Months' && $months['builtIn'] && !isset(Lists::all()[$groups::MONTHS_LIST_ID]),
        'The built-in Months list appeared in editable validation lists');
    $expect(in_array($groups::MONTHS_LIST_ID, array_column(Lists::editorCatalog(), 'id'), true), 'Months is missing from the form editor');
    $expect(array_column(Lists::active($months), 'code') === array_map(static fn ($month) => sprintf('%02d', $month), range(1, 12)),
        'Delivered month codes do not run from 01 through 12');
    $expect(array_column($months['items'], 'label') === ['January','February','March','April','May','June',
        'July','August','September','October','November','December'], 'Delivered month labels are incorrect');
    foreach (['high-school-attendance', 'college-attendance'] as $attendanceGroup) {
        $attendance = array_column($library::schema($attendanceGroup)['fields'], null, 'id');
        $expect(array_keys($attendance) === ['institution', 'start_month', 'start_year', 'end_month', 'end_year', 'gpa'],
            'Delivered attendance questions are out of order');
        $expect($attendance['institution']['width'] === 'full', 'The institution does not occupy a full row');
        foreach (['start_month', 'start_year', 'end_month', 'end_year'] as $slot) {
            $expect($attendance[$slot]['width'] === 'half', 'The attendance month and year cannot share a row');
        }
        foreach (['start_month', 'end_month'] as $slot) {
            $expect($attendance[$slot]['type'] === 'select' && $attendance[$slot]['listId'] === $groups::MONTHS_LIST_ID
                && $attendance[$slot]['choiceOrder'] === 'code', 'A delivered attendance month is not a calendar-ordered dropdown');
        }
        $expect($attendance['start_year']['type'] === 'number' && $attendance['end_year']['type'] === 'number', 'Attendance years changed type');
    }
    $terms = $starterLists['delivered_terms'];
    $expect($terms['name'] === 'Terms' && $terms['items'] === [] && $terms['source'] === 'local' && $terms['kind'] === 'academic_terms',
        'Clean workspace did not deliver an empty Academic terms list');
    $terms['name'] = 'Application terms';
    $terms['items'] = [['code' => 'SAMPLE', 'label' => 'Sample term', 'description' => '', 'active' => true]];
    $savedTerms = Lists::save('delivered_terms', $terms, 1);
    $expect($savedTerms['kind'] === 'academic_terms', 'Renaming or adding custom choices lost the Academic terms type');
    try {
        Lists::delete('delivered_terms', $savedTerms['revision']);
        throw new LogicException('The delivered Terms list was deleted');
    } catch (\App\Modules\Applications\ApplicationValidation $error) {
        $expect(str_contains($error->getMessage(), 'delivered Terms list cannot be deleted'), 'Wrong delivered list deletion error');
    }
    $expect(Lists::get('delivered_terms') === $savedTerms, 'Rejected deletion changed the delivered Terms list');
    $expect(array_keys($library::listing()) === $starterIds && count($starterIds) === 6, 'Clean workspace omitted delivered groups');
    $country = static fn () => array_column($library::schema('permanent-address')['fields'], null, 'id')['country'];
    $expect($country()['type'] === 'text' && !isset($country()['listId']), 'An empty list took over the country field');
    $countryList = $starterLists['delivered_countries'];
    $countryList['items'] = [['code'=>'001','label'=>'Example country','description'=>'','active'=>true]];
    Lists::save('delivered_countries', $countryList, 1);
    $expect($country()['type'] === 'select' && $country()['listId'] === 'delivered_countries', 'Configured custom list did not become available to the address group');
    $groupId = $library::create('Campus group');
    $firstForm = Apps::createForm('Campus application');
    $firstList = Lists::save('', ['name'=>'Campus options','description'=>'','source'=>'local','resource'=>'','items'=>[]], 0);
    Lists::delete('delivered_colleges', 1);
    Config::commit();
    $_SESSION = []; Config::load();
    $expect(array_keys(Apps::forms()) === [$firstForm] && Lists::get($firstList['id']) !== null, 'Clean workspace did not keep its first custom form and list');
    $expect(Lists::get('delivered_colleges') === null && Lists::get('delivered_countries')['items'][0]['code'] === '001', 'A deleted or edited starter list was reset');
    $expect(array_keys($library::listing()) === [...$starterIds, $groupId], 'A campus group was lost after saving');


    putenv('CRM_WORKSPACE_CONFIG=' . $directory . '/configuration.json');
    $_SESSION = ['staff_csrf' => 'private', 'staff_auth' => ['id' => 'private']];
    Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php'); Forms::seed();
    $general = Forms::schema();
    $id = Forms::createForm('Visit registration');
    $schema = Forms::schema($id);
    $schema['fields'] = [['id'=>'kind', 'type'=>'select', 'label'=>'Student type', 'help'=>'', 'required'=>true, 'listId'=>'student_type', 'options'=>[]]];
    Forms::saveSchema($schema, 1, $id);
    $expect(Forms::schema() === $general, 'Named form changed default');
    try { Forms::saveSchema($schema, 1, $id); throw new LogicException('Stale form accepted'); } catch (RuntimeException $error) { $expect($error->getCode() === 409, 'Wrong stale rejection'); }
    $recordId = Forms::record(['form_id'=>$id, 'form_revision'=>'2', 'first_name'=>'Synthetic', 'last_name'=>'Visitor', 'email'=>'visitor@example.test', 'subject'=>'Visit', 'message'=>'Please arrange a visit.', 'contact_preference'=>'Email', 'answers'=>['kind'=>'FIRST']]);
    $record = \App\Modules\Recruiting\DemoRecruitment::inquiry($recordId);
    $expect($record['form_id'] === $id, 'Inquiry lost originating form');
    Config::initialize(Config::capture());
    $raw = file_get_contents(Config::path());
    $expect(!str_contains($raw, 'visitor@example.test') && !str_contains($raw, 'staff_csrf') && !str_contains($raw, 'staff_auth'), 'Private records leaked into definitions');
    $_SESSION = ['retained_record' => ['answer'=>'unchanged']]; Config::load();
    $expect(Forms::schema($id)['name'] === 'Visit registration' && isset($_SESSION['retained_record']), 'Shared load lost forms or private records');
    $expect(isset(\App\Core\FieldGroupLibrary::listing()['mailing-address']), 'An older workspace lost its starter field group');
    $list = Lists::get('student_type'); $list['items'][0]['label'] = 'New student'; Lists::save('student_type', $list, $list['revision']);
    $expect(Forms::schema($id)['revision'] === 3, 'Named form not invalidated by list change');
    Config::commit();
    $_SESSION = []; Config::load();
    $expect(Lists::get('student_type')['items'][0]['label'] === 'New student', 'List not shared');
    $expect(isset($_SESSION['validation_list_usage']['student_type']['first']), 'Choice use protection not shared');
    try { Forms::deleteForm($id, 3); throw new LogicException('Another login deleted a used form'); } catch (RuntimeException $error) { $expect($error->getCode() === 422, 'Shared form usage not protected'); }
    $expect($record['schema']['fields'][0]['optionDetails'][0]['label'] !== 'New student', 'Historical snapshot altered');
    $before = $_SESSION;
    $external = json_decode(file_get_contents(Config::path()), true); $external['revision']++;
    file_put_contents(Config::path(), json_encode($external));
    Forms::createForm('Stale update'); $_SESSION['new_record'] = 'must rollback';
    try { Config::commit(); throw new LogicException('Concurrent update accepted'); } catch (RuntimeException $error) { $expect($error->getCode() === 409, 'Wrong conflict status'); }
    $expect($_SESSION === $before, 'Conflict did not roll back session');
    unlink(Config::path());
    try { Config::load(); throw new LogicException('Missing shared store silently seeded'); } catch (RuntimeException $error) { $expect($error->getCode() === 503, 'Missing store not fail-closed'); }
    echo "Shared configuration passed: multiple Recruitment forms, shared lists, snapshots, private-data exclusion, usage protection, concurrent-write rollback and missing-store protection.\n";
} finally { foreach (glob($directory . '/*') ?: [] as $file) { unlink($file); } rmdir($directory); }
