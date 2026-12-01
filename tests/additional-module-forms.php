<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require dirname(__DIR__).'/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__).'/modules/ModuleForms/ModuleForms.php';
require dirname(__DIR__).'/src/Core/WorkspaceConfiguration.php';
use App\Modules\ModuleForms\ModuleForms as Forms;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
use App\Core\WorkspaceConfiguration as Config;
$directory=sys_get_temp_dir().'/crm-additional-forms-'.bin2hex(random_bytes(8));mkdir($directory);putenv('CRM_WORKSPACE_CONFIG='.$directory.'/config.json');$_SESSION=[];
$check=static function($condition,$message){if(!$condition)throw new RuntimeException($message);};
$reject=static function($action,$code){try{$action();}catch(RuntimeException $e){if($e->getCode()===$code || ($code===422 && $e instanceof \App\Modules\Applications\ApplicationValidation))return;throw $e;}throw new RuntimeException('Expected rejection');};
try {
    \App\Modules\Applications\DemoApplications::seed(require dirname(__DIR__).'/src/Demo/data.php');\App\Modules\Recruiting\DemoRecruitmentForms::seed();
    $ids=[];
    foreach(['scholarships','employment'] as $module){
        $id=Forms::create($module);$ids[$module]=$id;$schema=Forms::get($module,$id);
        $schema['fields']=[['id'=>'entry_term','label'=>'Entry term','help'=>'','type'=>'select','required'=>false,'listId'=>'terms','options'=>[]]];
        Forms::save($module,$id,$schema,1);$reject(fn()=>Forms::save($module,$id,$schema,1),409);
        $check(Lists::deletionBlocker('terms')!==null,'Referenced list lost protection');
    }
    $list=Lists::get('terms');Lists::save('terms',$list,$list['revision']);
    foreach($ids as $module=>$id){$check(Forms::get($module,$id)['revision']===3,'List change did not invalidate module form');}
    Config::initialize(Config::capture());$_SESSION=[];Config::load();
    foreach($ids as $module=>$id){$check(Forms::get($module,$id)['revision']===3,'Shared configuration lost module form');}
    $reject(fn()=>Forms::get('employment',$ids['scholarships']),404);
    \App\Core\FormUsage::remember('scholarships',$ids['scholarships']);Config::commit();
    $reject(fn()=>Forms::delete('scholarships',$ids['scholarships'],3),422);
    Forms::delete('employment',$ids['employment'],3);Config::commit();$_SESSION=[];Config::load();
    $check(Forms::forms('employment')===[],'Deletion did not persist');
    echo "Additional module forms passed: shared storage, independent modules, validation lists, invalidation, stale saves and protected deletion.\n";
}finally{foreach(glob($directory.'/*')?:[] as $file)unlink($file);rmdir($directory);putenv('CRM_WORKSPACE_CONFIG');}
