<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require dirname(__DIR__).'/modules/Workflows/WorkflowLibrary.php';
require dirname(__DIR__).'/modules/Admissions/ApplicationImport.php';
require dirname(__DIR__).'/src/Core/WorkspaceAccess.php';
use App\Modules\Workflows\WorkflowEngine as Engine;
use App\Modules\Workflows\WorkflowLibrary as Library;
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\FormMappings as Maps;
use App\Modules\Admissions\ApplicationImport as Import;
$directory=sys_get_temp_dir().'/crm-workflow-test-'.bin2hex(random_bytes(5));mkdir($directory);putenv('CRM_WORKFLOW_STORE='.$directory.'/rules.json');
$check=static function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$reject=static function(callable $fn){try{$fn();}catch(RuntimeException){return;}throw new LogicException('Unsafe workflow accepted.');};
try {
    $_SESSION=[];Apps::seed(require dirname(__DIR__).'/src/Demo/data.php');
    $schema=['name'=>'Synthetic rules','revision'=>1,'description'=>'','fields'=>[
        ['id'=>'category','label'=>'Applicant type','type'=>'select','options'=>['CC','REG'],'required'=>false,'help'=>'','optionDetails'=>['CC'=>['label'=>'Concurrent'],'REG'=>['label'=>'Regular']]],
        ['id'=>'age','label'=>'Age','type'=>'number','options'=>[],'required'=>false,'help'=>''],
        ['id'=>'phone','label'=>'Phone','type'=>'tel','options'=>[],'required'=>false,'help'=>''],
        ['id'=>'birth_date','label'=>'Date of birth','type'=>'date','options'=>[],'required'=>false,'help'=>'']]];
    $schema['fieldMapping']=Maps::suggestions($schema,'admissions');$mapping=$schema['fieldMapping'];
    $record=['id'=>'APP-RULE','form_id'=>'general','revision'=>1,'status'=>'Ready for review','first_name'=>'Example','last_name'=>'Student','email'=>'example@example.test','schema'=>$schema,'values'=>['category'=>'CC','age'=>'17','phone'=>'9185550100','birth_date'=>'2000-01-01']];
    $definition=['name'=>'Concurrent requirements','events'=>array_keys(Engine::EVENTS),'branches'=>[
        ['name'=>'Concurrent under 18','when'=>['mode'=>'all','items'=>[['field'=>'category','operator'=>'eq','value'=>'CC'],['mode'=>'any','items'=>[['field'=>'age','operator'=>'lt','value'=>'18'],['field'=>'age','operator'=>'empty','value'=>'']]]]],'actions'=>[
            ['type'=>'require_item','title'=>'Parent permission','instructions'=>'Return a signed permission form.'],
            ['type'=>'email','recipient'=>'applicant','subject'=>'Next steps for {{core_first_name}}','body'=>'Please provide permission.'],
            ['type'=>'set_colleague','target'=>'person.phone','source'=>'constant','value'=>'9185550199']]],
        ['name'=>'Fallback branch','when'=>['mode'=>'all','items'=>[['field'=>'category','operator'=>'filled','value'=>'']]],'actions'=>[['type'=>'require_item','title'=>'Other item','instructions'=>'']]]], 'otherwise'=>[]];
    $out=Engine::evaluate($definition,$record,'application_ready',$mapping);$check(count($out['requirements'])===1&&$out['matchedBranch']==='Concurrent under 18','AND/OR or first branch failed');$check(count($out['emails'])===1&&!$out['colleagueValues'],'Wrong event actions');$check(current($out['emails'])['subject']==='Next steps for Example','Email placeholder failed');
    $bad=$definition;$bad['branches'][0]['when']['items'][0]['value']='Concurrent';$reject(fn()=>Engine::normalize($bad,$schema,null,true));
    $bad=$definition;$bad['branches'][0]['actions'][2]['target']='person.first_name';$reject(fn()=>Engine::normalize($bad,$schema,null,true));
    $badRecord=$record;$badRecord['values']['age']='not a number';$reject(fn()=>Engine::evaluate($definition,$badRecord,'before_import',$mapping));
    $bad=$definition;$bad['branches'][0]['when']['items']=[['field'=>'birth_date','operator'=>'lt','value'=>'2020-01-01']];$badRecord=$record;$badRecord['values']['birth_date']='2020-99-99';$reject(fn()=>Engine::evaluate($bad,$badRecord,'before_import',$mapping));
    $id=Library::create('Concurrent requirements','general');$saved=Library::save($id,$definition,1,$schema,true);$check($saved['published']===1&&$saved['enabled'],'Publication failed');
    $reject(fn()=>Library::save($id,$definition,1,$schema,true));
    $before=$record;$out=Library::run($record,'before_import');$check($out['colleagueValues']['person.phone']==='9185550199'&&$record===$before,'Derived values changed source');
    $ready=Library::onReady($record,null);$itemId=array_key_first($ready['workflow']['requirements']);$check(!$ready['workflow']['requirements'][$itemId]['received'],'New item marked received');
    $_SESSION['application_demo']['records'][$record['id']]=$ready;
    // Standalone receipt updates use the same actor fallback as private session demos.
    $ready['workflow']['requirements'][$itemId]+=['receivedAt'=>'2030-01-01','receivedBy'=>'test'];$ready['workflow']['requirements'][$itemId]['received']=true;
    $again=Library::onReady($record,$ready);$check($again['workflow']['requirements'][$itemId]['received'],'Receipt was lost');
    $review=Import::review($ready,$mapping);$check($review['payloads']['persons']['phones'][0]['number']==='9185550199','Export override missing');$check($record['values']['phone']==='9185550100','Original answer changed');
    $check($review['crm']['applicant.phone']==='9185550100','Workflow changed CRM answer payload');
    $branchSchema=$schema;$branchSchema['fields'][]=['id'=>'conditional','label'=>'Conditional','type'=>'text','options'=>[],'required'=>false,'help'=>'','showWhen'=>['field'=>'category','operator'=>'equals','value'=>'CC']];
    $branchMap=Maps::suggestions($branchSchema,'admissions');$branchPreview=Maps::preview($branchSchema,'admissions',$branchMap,$record['values']+['conditional'=>'Original branch'],['category'=>'REG']);
    $coverage=array_column($branchPreview['coverage'],null,'field');$check($coverage['conditional']['visible'],'Export values changed answer-based visibility');
    $pending=Import::review($record,$mapping);$check((bool)array_filter($pending['errors'],static fn($message)=>str_contains($message,'Parent permission')),'Pending requirement did not block import');
    Library::activate($id,$saved['revision'],false,1);$check(!Library::run($record,'before_import')['colleagueValues'],'Pause did not stop rules');
    $saved=Library::get($id);$changed=$definition;$changed['branches'][0]['actions'][2]['value']='9185550188';$saved=Library::save($id,$changed,$saved['revision'],$schema,true);
    Library::activate($id,$saved['revision'],true,1);$check(Library::run($record,'before_import')['colleagueValues']['person.phone']==='9185550199','Rollback failed');
    $other=Library::create('Conflicting export','general');Library::save($other,$changed,1,$schema,true);$check(!Library::run($record,'before_import')['valid'],'Conflicting rules accepted');
    foreach(\App\Core\WorkspaceAccess::ROLES as $role=>$label)$check(\App\Core\WorkspaceAccess::allows($role,'admissions-workflow')===in_array($role,['admin','admissions_admin'],true),'Workflow role boundary failed');
    file_put_contents($directory.'/rules.json','broken');$reject(fn()=>Library::run($record,'before_import'));
    echo "Workflows passed: typed conditions, nested groups, stable codes, event actions, protected identity, immutable publication, stale saves, rollback, receipts, original answers, export checks, conflicts, roles and storage failure.\n";
}finally{foreach(glob($directory.'/*') as $file)unlink($file);rmdir($directory);putenv('CRM_WORKFLOW_STORE');}
