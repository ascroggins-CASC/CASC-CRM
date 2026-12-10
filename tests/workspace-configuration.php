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
    $expect(Lists::all() === $starterLists && count($starterLists) === 4, 'Clean workspace did not start with four empty editable lists');
    $terms = $starterLists['delivered_terms'];
    $expect($terms['name'] === 'Terms' && $terms['items'] === [] && $terms['source'] === 'local' && $terms['kind'] === 'academic_terms',
        'Clean workspace did not deliver an empty Academic terms list');
    $terms['name'] = 'Application terms';
    $terms['items'] = [['code' => 'SAMPLE', 'label' => 'Sample term', 'description' => '', 'active' => true]];
    $expect(Lists::save('delivered_terms', $terms, 1)['kind'] === 'academic_terms', 'Renaming or adding custom choices lost the Academic terms type');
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
    $beforeTerms = Config::capture();
    $expect(Lists::addDeliveredTerms(), 'An existing workspace could not add delivered Terms');
    Config::commit();
    $_SESSION = []; Config::load();
    $afterTerms = Config::capture();
    $expect($afterTerms['validation_lists']['delivered_terms'] === $starterLists['delivered_terms'], 'Delivered Terms was not persisted intact');
    unset($afterTerms['validation_lists']['delivered_terms']);
    $expect($afterTerms === $beforeTerms, 'Adding delivered Terms changed other lists, forms, or links');
    $termsRaw = file_get_contents(Config::path());
    $expect(!Lists::addDeliveredTerms(), 'Duplicate delivered Terms was added');
    Config::commit();
    $expect(file_get_contents(Config::path()) === $termsRaw, 'Adding delivered Terms twice rewrote the workspace');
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
