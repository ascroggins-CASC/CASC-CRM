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
    echo "Field group library passed: persistence, starter edits, custom creation/copy, versioned insertion contracts, archived history, stale/invalid saves and unchanged consuming forms.\n";
}finally {foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);putenv('CRM_STAFF_STORE');Library::reset();}
