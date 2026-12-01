<?php
declare(strict_types=1);
namespace App\Modules\Workflows;
use App\Modules\Applications\ApplicationValidation;
require_once __DIR__.'/WorkflowEngine.php';

/** Private, versioned definitions. Publication never changes saved answers. */
final class WorkflowLibrary
{
    private static function path(): string
    {
        return getenv('CRM_WORKFLOW_STORE') ?: (getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__,2).'/storage').'/admissions-workflows.json';
    }
    public static function snapshot(): array
    {
        $path=self::path();if(!is_file($path))return ['format'=>1,'revision'=>0,'workflows'=>[]];
        try {
            if(filesize($path)>10000000)throw new \RuntimeException();
            $data=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
            if(($data['format']??null)!==1||!is_int($data['revision']??null)||!is_array($data['workflows']??null))throw new \RuntimeException();
            foreach($data['workflows'] as $id=>$item)if(!is_string($id)||!is_array($item['draft']??null)||!is_array($item['versions']??null)||!is_bool($item['enabled']??null)||!is_int($item['revision']??null))throw new \RuntimeException();
            return $data;
        }catch(\Throwable){throw new \RuntimeException('Workflow storage is unavailable. Contact the CRM administrator.',503);}
    }
    public static function all(): array {return self::snapshot()['workflows'];}
    public static function get(string $id): array {return self::all()[$id]??throw new \RuntimeException('Workflow not found.',404);}
    private static function actor(): string {return class_exists(\App\Core\StaffAuth::class)?(string)(\App\Core\StaffAuth::user()['id']??'local-preview'):'local-preview';}
    private static function mutate(callable $callback): mixed
    {
        $path=self::path();$dir=dirname($path);
        if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Workflow storage is unavailable.',503);
        $lock=fopen($path.'.lock','c');if(!$lock)throw new \RuntimeException('Workflow storage is unavailable.',503);
        $tmp=false;
        try {
            if(!flock($lock,LOCK_EX))throw new \RuntimeException('Workflows are busy. Try again.',409);
            $data=self::snapshot();$result=$callback($data['workflows']);$data['revision']++;
            $json=json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);if(strlen($json)>10000000)throw new ApplicationValidation(['The workflow library is full.']);
            $tmp=tempnam($dir,'workflow-');if(!$tmp||file_put_contents($tmp,$json."\n")===false||!rename($tmp,$path))throw new \RuntimeException('Workflow could not be saved.',503);
            return $result;
        }finally{if($tmp&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function create(string $name,string $formId): string
    {
        $name=trim($name);if($name===''||strlen($name)>120)throw new ApplicationValidation(['Enter a workflow name within 120 characters.']);
        return self::mutate(static function(&$items)use($name,$formId){
            if(count($items)>=100)throw new ApplicationValidation(['Use at most 100 workflows.']);
            $id='workflow_'.bin2hex(random_bytes(8));
            $items[$id]=['id'=>$id,'formId'=>$formId,'revision'=>1,'enabled'=>false,'published'=>0,'draft'=>['name'=>$name,'events'=>array_keys(WorkflowEngine::EVENTS),'branches'=>[],'otherwise'=>[]],'versions'=>[],'updatedAt'=>gmdate('c'),'updatedBy'=>self::actor()];return $id;
        });
    }
    public static function save(string $id,array $input,int $revision,array $schema,bool $publish): array
    {
        $definition=WorkflowEngine::normalize($input,$schema,null,$publish);
        return self::mutate(static function(&$items)use($id,$definition,$revision,$publish){
            $item=$items[$id]??throw new \RuntimeException('Workflow not found.',404);
            if($item['revision']!==$revision)throw new \RuntimeException('This workflow changed. Reload before saving.',409);
            $item['draft']=$definition;$item['revision']++;$item['updatedAt']=gmdate('c');$item['updatedBy']=self::actor();
            if($publish){
                if(count($item['versions'])>=25)throw new ApplicationValidation(['This workflow has reached its 25 published-version limit.']);
                $version=count($item['versions'])+1;$item['versions'][$version]=['definition'=>$definition,'at'=>gmdate('c'),'by'=>self::actor()];$item['published']=$version;$item['enabled']=true;
            }
            return $items[$id]=$item;
        });
    }
    public static function activate(string $id,int $revision,bool $enabled,int $version): void
    {
        self::mutate(static function(&$items)use($id,$revision,$enabled,$version){
            $item=$items[$id]??throw new \RuntimeException('Workflow not found.',404);
            if($item['revision']!==$revision)throw new \RuntimeException('This workflow changed. Reload before changing its status.',409);
            if($enabled&&!isset($item['versions'][$version]))throw new ApplicationValidation(['Publish a version before enabling this workflow.']);
            if($enabled)$item['published']=$version;
            $item['enabled']=$enabled;$item['revision']++;$item['updatedAt']=gmdate('c');$item['updatedBy']=self::actor();$items[$id]=$item;
        });
    }
    public static function run(array $record,string $event,?array $mapping=null): array
    {
        $catalog=self::snapshot();$result=['catalogRevision'=>$catalog['revision'],'valid'=>true,'errors'=>[],'trace'=>[],'colleagueValues'=>[],'requirements'=>[],'emails'=>[]];
        foreach($catalog['workflows'] as $id=>$item){
            if(!$item['enabled']||$item['formId']!==($record['form_id']??'general'))continue;
            $definition=$item['versions'][$item['published']]['definition']??null;
            if(!$definition){$result['errors'][]='An enabled workflow has no published version.';continue;}
            if(!in_array($event,$definition['events'],true))continue;
            try {
                $out=WorkflowEngine::evaluate($definition,$record,$event,$mapping??WorkflowEngine::mapping($record['schema']),$id,$item['published']);
                foreach($out['colleagueValues'] as $target=>$value){
                    if(isset($result['colleagueValues'][$target])&&$result['colleagueValues'][$target]!==$value)throw new ApplicationValidation(['Two workflows set different values for '.$target.'. Pause or correct one workflow.']);
                    $result['colleagueValues'][$target]=$value;
                }
                $result['trace'][]=['id'=>$id,'name'=>$definition['name'],'version'=>$item['published'],'branch'=>$out['matchedBranch'],'conditions'=>$out['trace']];
                $result['requirements']+=$out['requirements'];$result['emails']+=$out['emails'];
            }catch(ApplicationValidation $error){foreach($error->errors as $message)$result['errors'][]=$definition['name'].': '.$message;}
        }
        if($result['errors']){$result['valid']=false;$result['colleagueValues']=[];$result['requirements']=[];$result['emails']=[];}
        return $result;
    }
    public static function onReady(array $record,?array $previous): array
    {
        $forms=\App\Modules\Applications\DemoApplications::forms();
        $out=self::run($record,'application_ready',WorkflowEngine::mapping($forms[$record['form_id']??'general']??$record['schema']));
        foreach($out['requirements'] as $key=>&$item){
            $old=$previous['workflow']['requirements'][$key]??null;
            if($old&&$old['received']){$item['received']=true;$item['receivedAt']=$old['receivedAt'];$item['receivedBy']=$old['receivedBy'];}
        }unset($item);
        if(!$out['trace']&&!$out['errors']&&!isset($previous['workflow']))return $record;
        $out['evaluatedAt']=gmdate('c');$out['history']=array_slice($previous['workflow']['history']??[],-19);
        $out['history'][]=['at'=>$out['evaluatedAt'],'sourceRevision'=>$record['revision'],'trace'=>$out['trace'],'errors'=>$out['errors']];
        $record['workflow']=$out;return $record;
    }
}
