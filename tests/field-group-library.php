<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
use App\Core\FieldGroupLibrary as Library;
use App\Core\FormFieldGroups as Groups;
use App\Modules\Applications\DemoApplications as Apps;
$dir=sys_get_temp_dir().'/crm-library-'.bin2hex(random_bytes(5));mkdir($dir);putenv('CRM_STAFF_STORE='.$dir.'/staff.json');
$check=static function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$reject=static function(callable $fn){try{$fn();}catch(RuntimeException){return;}throw new LogicException('Invalid library change accepted');};
try {
    $_SESSION=[];Apps::seed(require dirname(__DIR__).'/src/Demo/data.php');
    $check(count(Library::listing())===6,'Starter groups missing');
    $id=Library::create('Contact preference');$check(!isset(Groups::catalog([])[$id]),'Empty group offered for insertion');
    $schema=Library::schema($id);$schema['fields']=[['id'=>'preference','label'=>'Contact preference','type'=>'text','help'=>'','required'=>false,'options'=>[]]];
    $v2=Library::save($id,$schema,1);$binding=$v2['bindings']['preference']['crm'];
    $field=$v2['fields'][0];$field['id']='consuming_question';$field['fieldTemplate']=['group'=>$id,'slot'=>'preference','instance'=>'group_123456789abc','version'=>2];
    $form=Apps::schema();$form['fields']=[$field];$form=Apps::saveSchema($form,$form['revision']);$original=$form;
    $schema=$v2;$schema['fields'][0]['label']='Updated wording';$schema['fields'][0]['type']='date';$v3=Library::save($id,$schema,2);
    $check(Library::schema($id)['revision']===3,'Version did not advance');$check($v3['bindings']['preference']['crm']===$binding,'Existing slot binding changed');
    $check(Groups::slot($form['fields'][0])['label']==='Contact preference','Existing form resolved to new group version');
    $check(Groups::fieldDefinitions($form['fields'])[$id.'@2']['preference']['allowedTypes']===['text'],'Editor used latest type for an older insertion');
    $check(Apps::validateSchema($form)['fields'][0]['type']==='text','Old insertion became invalid after group update');
    Library::archive($id,3,true);$check(!isset(Groups::catalog([])[$id]),'Archived group offered');$check(Groups::slot($field)!==null,'Archiving broke historical binding');
    Library::archive($id,3,false);$check(Groups::catalog([])[$id]['version']===3,'Restored group missing');
    $copy=Library::create('Copy',$id);$check(Library::schema($copy)['bindings']['preference']['crm']!==$binding,'Duplicated custom group reused another group custom storage key');
    $reject(fn()=>Library::save($id,$schema,2));$reject(fn()=>Library::save($id,['fields'=>'forged'],3));
    $bad=$v3;$bad['fields']=[['id'=>'step','label'=>'A step','type'=>'step','help'=>'','required'=>false,'options'=>[]]];$reject(fn()=>Library::save($id,$bad,3));
    $starter=Library::schema('permanent-address');$starter['fields'][0]['label']='Home street';Library::save('permanent-address',$starter,1);
    $legacy=['id'=>'old','fieldTemplate'=>['group'=>'permanent-address','slot'=>'street','instance'=>'group_123456789abc','version'=>1]];
    $check(Groups::slot($legacy)['label']==='Street address','Starter edit rewrote version 1 binding');
    Library::reset();$check(Library::schema($id)['revision']===3,'Private library did not persist');$check(Apps::forms()['general']===$original,'Library updates changed a consuming form');
    $_SESSION['validation_lists']['test_months'] = ['id'=>'test_months','name'=>'Test months','description'=>'',
        'source'=>'local','revision'=>1,'items'=>[
            ['code'=>'08','label'=>'August','description'=>'','active'=>true],
            ['code'=>'12','label'=>'December','description'=>'','active'=>true],
        ]];
    foreach (['high-school-attendance'=>'high_school', 'college-attendance'=>'college'] as $groupId => $education) {
        $legacyAttendance = Library::schema($groupId);
        foreach ($legacyAttendance['fields'] as &$monthField) {
            if (in_array($monthField['id'], ['start_month', 'end_month'], true)) {
                $monthField['type'] = 'number';
                unset($monthField['listId'], $monthField['choiceOrder']);
            }
        }
        unset($monthField);
        $numeric = Library::save($groupId, $legacyAttendance, 1);
        $dropdown = $numeric;
        foreach ($dropdown['fields'] as &$monthField) {
            if (in_array($monthField['id'], ['start_month', 'end_month'], true)) {
                $monthField['type'] = 'select';
                $monthField['listId'] = 'test_months';
            }
        }
        unset($monthField);
        $savedMonths = Library::save($groupId, $dropdown, 2);
        $catalog = Groups::catalog([])[$groupId];
        $slots = array_column($catalog['fields'], null, 'slot');
        $check($slots['start_year']['allowedTypes'] === ['number'], 'Year binding was loosened');
        $check($slots['gpa']['allowedTypes'] === ['number'], 'GPA binding was loosened');
        $inserted = [];
        foreach (['start_month', 'end_month'] as $slot) {
            $check($savedMonths['bindings'][$slot]['target'] === 'education.'.$education.'.'.$slot, 'Month target changed');
            $check($slots[$slot]['allowedTypes'] === ['number', 'select'], 'Month options missing from picker metadata');
            $field = $slots[$slot];
            $field['fieldTemplate'] = ['group'=>$groupId,'slot'=>$slot,'instance'=>'group_123456789abc','version'=>3];
            $inserted[] = $field;
        }
        $validated = Apps::validateSchema(['name'=>'Attendance form','description'=>'','fields'=>$inserted]);
        $month = $validated['fields'][0];
        $check($month['options'] === ['08', '12'] && $month['optionDetails'][0]['label'] === 'August', 'Choice labels replaced month codes');
        $check(\App\Modules\Applications\ColleagueMappingValues::convert(['conversion'=>'month'], $month['options'][0], $month, []) === [8, ''], 'Month code did not map to an integer');
        $check(Library::definition($groupId, 2)['slots']['start_month']['type'] === 'number', 'Historical month type changed');
        $invalid = $savedMonths;
        foreach ($invalid['fields'] as &$monthField) {
            if ($monthField['id'] === 'start_year') {
                $monthField['type'] = 'select';
                $monthField['listId'] = 'test_months';
            }
        }
        unset($monthField);
        $reject(fn()=>Library::save($groupId, $invalid, 3));
    }
    $schools = ['id'=>'test_schools','name'=>'Test schools','description'=>'','source'=>'api',
        'resource'=>'educational-institutions','revision'=>1,'items'=>[]];
    $schoolCount = 45000;
    for ($i = 0; $i < $schoolCount; $i++) {
        $schools['items'][] = ['code'=>'SCH'.$i,'label'=>'Synthetic school '.$i,'description'=>str_repeat('Example. ', 35),'active'=>true];
    }
    $_SESSION['validation_lists']['test_schools'] = $schools;
    $directory = Library::create('School directory');
    $schema = Library::schema($directory);
    $schema['fields'] = [
        ['id'=>'school','label'=>'School','type'=>'select','help'=>'','required'=>false,'options'=>[],
            'listId'=>'test_schools','excludedChoices'=>['SCH0'],'width'=>'half'],
        ['id'=>'note','label'=>'Note','type'=>'select','help'=>'','required'=>false,'options'=>['Example choice']],
    ];
    $v2School = Library::save($directory, $schema, 1);
    $stored = json_decode(file_get_contents(Library::path()), true, 40, JSON_THROW_ON_ERROR);
    $stored['groups'][$directory]['versions'][2]['fields'][0]['options'] = ['SCH1'];
    $stored['groups'][$directory]['versions'][2]['fields'][0]['optionDetails'] = [$schools['items'][1]];
    file_put_contents(Library::path(), json_encode($stored, JSON_THROW_ON_ERROR));
    $v2School['fields'][0]['width'] = 'full';
    Library::save($directory, $v2School, 2);
    $stored = json_decode(file_get_contents(Library::path()), true, 40, JSON_THROW_ON_ERROR);
    foreach ([2, 3] as $revision) {
        $version = $stored['groups'][$directory]['versions'][$revision];
        $school = $version['fields'][0];
        $check($school['options'] === [] && !isset($school['optionDetails']), 'Library persisted expanded shared choices');
        $check($school['listId'] === 'test_schools' && $school['excludedChoices'] === ['SCH0'], 'List link or exclusions changed');
        $check($version['fields'][1]['options'] === ['Example choice'], 'Local choices were lost');
        $check($school['width'] === ($revision === 2 ? 'half' : 'full'), 'Versioned layout changed');
    }
    $preview = \App\Modules\ValidationLists\DemoValidationLists::resolveSchema(Library::schema($directory));
    $check(count($preview['fields'][0]['options']) === $schoolCount - 1, 'Large list did not resolve for preview');
    echo "Field group library passed: persistence, starter edits, custom creation/copy, versioned insertion contracts, archived history, stale/invalid saves and unchanged consuming forms.\n";
}finally {foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);putenv('CRM_STAFF_STORE');Library::reset();}
