<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
require $root.'/modules/Applications/DemoApplications.php';
require $root.'/modules/Recruiting/DemoRecruitmentForms.php';
require $root.'/src/Core/WorkspaceConfiguration.php';
require $root.'/modules/ApiConfig/ApiConnections.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\FormMappings as Maps;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
use App\Core\WorkspaceConfiguration as Config;
use App\Modules\ApiConfig\ApiConnections as Connections;
$options=getopt('',['fetch']);
$resources=['address-types'=>'Address Types','phone-types'=>'Phone Types','email-types'=>'Email Types','emergency-contact-types'=>'Emergency Contact Types','personal-relationship-types'=>'Personal Relationship Types','aptitude-assessments'=>'Aptitude Assessments','graduation-types'=>'Graduation Types','student-types'=>'Colleague Student Types'];
try {
    if(!Config::available())throw new RuntimeException('Shared workspace configuration must exist first.');
    $_SESSION=[];Config::load();
    $backup=Config::path().'.before-application-import-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.bak';
    if(!copy(Config::path(),$backup))throw new RuntimeException('Backup failed. No configuration was changed.');
    $ids=[];
    foreach($resources as $resource=>$name) {
        $matches=array_filter(Lists::all(),static fn($l)=>$l['source']==='api'&&($l['resource']??'')===$resource&&($l['connection']??'ethos-default')==='ethos-default');
        if(count($matches)>1)throw new RuntimeException('Multiple lists exist for '.$resource.'. Review them before setup.');
        if($matches!==[]){$list=reset($matches);$ids[$resource]=$list['id'];continue;}
        $list=Lists::save('',['name'=>$name,'description'=>'Colleague application import reference choices.','source'=>'api','connection'=>'ethos-default','resource'=>$resource,'mapping'=>['code'=>'/code','label'=>'/title','description'=>'/description','active'=>'','activeValue'=>''],'items'=>[]],0);$ids[$resource]=$list['id'];
    }
    foreach(Apps::forms() as $id=>$schema) {
        $fields=[];$fieldIds=array_column($schema['fields'],'id');$changed=false;
        foreach($schema['fields'] as $field) {
            $fields[]=$field;
            foreach(['act_composite'=>'act','sat_score'=>'sat'] as $score=>$test)if($field['id']===$score && !in_array($test.'_date',$fieldIds,true)) {
                $date=['id'=>$test.'_date','label'=>strtoupper($test).' test date','type'=>'date','required'=>false,'help'=>'The date this score was earned; required when importing the score into Colleague.','options'=>[],'width'=>'half'];
                if(isset($field['showWhen']))$date['showWhen']=$field['showWhen'];$fields[]=$date;$changed=true;
            }
        }
        $schema['fields']=$fields;$suggestions=Maps::suggestions($schema,'admissions');$mapping=$schema['fieldMapping']??$suggestions;
        foreach($suggestions['rows'] as $fieldId=>$row) {
            if(!isset($mapping['rows'][$fieldId])){$mapping['rows'][$fieldId]=$row;$changed=true;}
            elseif($mapping['rows'][$fieldId]['target']==='' && $row['target']!==''){$mapping['rows'][$fieldId]['target']=$row['target'];$changed=true;}
        }
        if(!isset($schema['fieldMapping']))$changed=true;
        if($changed){$schema['fieldMapping']=$mapping;Apps::saveSchema($schema,$schema['revision'],$id);echo $schema['name'].': expanded mappings saved; existing answers and snapshots preserved.'."\n";}
    }
    Config::commit();echo "Application import configuration saved with a private rollback copy. No Colleague writes were sent.\n";
    if(!isset($options['fetch']))exit;
    Connections::requireImportSupport('ethos-default');$discovery=Connections::run('resources');
    if(!$discovery['success'])throw new RuntimeException($discovery['message']);$available=array_column($discovery['resources'],'name');$failed=false;
    foreach($ids as $resource=>$id) {
        if(!in_array($resource,$available,true)){echo $resource.": not exposed to this connection; retained for configuration.\n";$failed=true;continue;}
        try {
            $revision=Connections::revision();$fetch=Connections::run('fetch',$resource);
            if(!$fetch['success'])throw new RuntimeException($fetch['message']);
            if(Connections::revision()!==$revision)throw new RuntimeException('Connection changed; data was not imported.');
            Config::load();$list=Lists::get($id);
            if(($list['resource']??'')!==$resource||($list['connection']??'ethos-default')!=='ethos-default')throw new RuntimeException('Reference list changed during fetching.');
            Lists::import($id,$list['revision'],['connection'=>'ethos-default','fetchedAt'=>gmdate('c'),'resources'=>[$resource=>$fetch['data']]]);
            if(Connections::revision()!==$revision)throw new RuntimeException('Connection changed; data was not saved.');
            Config::commit();echo $resource.': '.count(Lists::active(Lists::get($id)))." visible choices imported.\n";
        }catch(Throwable $error){Config::load();echo $resource.': '.$error->getMessage()."\n";$failed=true;}
    }
    exit($failed?1:0);
}catch(Throwable $error){fwrite(STDERR,'Application import setup stopped: '.$error->getMessage()."\n");exit(1);}
