<?php
declare(strict_types=1);
namespace App\Modules\Admissions;
use App\Modules\Applications\FormMappings;
use App\Modules\Applications\ApplicationValidation;
require_once dirname(__DIR__).'/Workflows/WorkflowLibrary.php';

/** Reviewed, TEST-only import packages. Durable receipts stop duplicate/unknown writes. */
final class ApplicationImport
{
    public const NIL='00000000-0000-0000-0000-000000000000';
    public static function directory(): string { return (getenv('CRM_STAFF_STORE')?dirname(getenv('CRM_STAFF_STORE')):dirname(__DIR__,2).'/storage').'/application-imports'; }
    public static function guid(string $id): bool { return $id!==self::NIL && (bool)preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$id); }
    public static function review(array $record,array $mapping): array
    {
        $values=['core_first_name'=>$record['first_name']??'', 'core_last_name'=>$record['last_name']??'', 'core_middle_name'=>$record['middle_name']??'', 'core_suffix'=>$record['suffix']??'', 'core_email'=>$record['email']??'']+$record['values'];
        $workflow=\App\Modules\Workflows\WorkflowLibrary::run($record,'before_import',$mapping);
        $ready=\App\Modules\Workflows\WorkflowLibrary::run($record,'application_ready',$mapping);
        $exportValues=[];$visible=\App\Core\FormBranching::visibility($record['schema']['fields'],$values);$known=FormMappings::fields($record['schema'],'admissions');
        $workflow['errors']=array_merge($workflow['errors'],$ready['errors']);
        if($workflow['catalogRevision']!==$ready['catalogRevision'])$workflow['errors'][]='Workflows changed during the review. Reload the review.';
        foreach($workflow['colleagueValues'] as $target=>$value){
            $ids=array_keys(array_filter($mapping['rows'],static fn($row)=>($row['target']??'')===$target));
            if(count($ids)!==1){$workflow['errors'][]='A workflow destination must be mapped to exactly one question: '.$target;continue;}
            if(!isset($known[$ids[0]])||isset($visible[$ids[0]])&&!$visible[$ids[0]]){$workflow['errors'][]='A workflow destination belongs to a missing or hidden question: '.$target;continue;}
            $exportValues[$ids[0]]=$value;
        }
        foreach($ready['requirements'] as $key=>$item)if(empty($record['workflow']['requirements'][$key]['received']))$workflow['errors'][]='Supplemental item needed: '.$item['title'].'. Save as ready for review to refresh the checklist, then record receipt on the application.';
        $report=FormMappings::preview($record['schema'],'admissions',$mapping,$values,$exportValues);
        $report['workflow']=$workflow;$report['errors']=array_merge($report['errors'],$workflow['errors']);$report['valid']=$report['valid']&&!$workflow['errors'];
        $report['notice']='Review of saved application answers. No Colleague records have been changed.';
        return $report;
    }
    public static function package(array $record,array $mapping,string $personId,string $connectionRevision,string $actor,?int $workflowRevision=null): array
    {
        if(!self::guid($personId)||!preg_match('/^[a-f0-9]{64}$/D',$connectionRevision))throw new ApplicationValidation(['Choose a resolved Colleague person GUID and a configured TEST connection.']);
        if(($record['status']??'')!=='Ready for review')throw new ApplicationValidation(['Save the application as ready for review before preparing an import.']);
        $review=self::review($record,$mapping);
        if($workflowRevision!==null&&$review['workflow']['catalogRevision']!==$workflowRevision)throw new \RuntimeException('Workflows changed. Reload the import review before preparing it.',409);
        if(!$review['valid'])throw new ApplicationValidation($review['errors']);
        $person=$review['payloads']['persons']??[];
        if(empty($person['names'][0]['firstName'])||empty($person['names'][0]['lastName'])||empty($person['dateOfBirth']))throw new ApplicationValidation(['Legal first name, legal last name and date of birth must be mapped before verifying the Colleague person.']);
        $operations=[];
        foreach($review['payloads'] as $key=>$body) {
            $resource=explode(':',$key)[0];
            if($resource==='persons') { $method='PUT';$path='/api/persons/'.$personId;$accept='application/vnd.hedtech.integration.v12.6.0+json';$contentType=$accept; }
            else {
                $body['id']=self::NIL;$method='POST';
                $version=match($resource){'admission-applications-submissions'=>'16.1.0','student-aptitude-assessments'=>'16.1.0',default=>'1'};
                $path='/api/'.($resource==='admission-applications-submissions'?'admission-applications':$resource);
                $accept='application/vnd.hedtech.integration.v'.$version.'+json';
                $contentType=$resource==='admission-applications-submissions'?'application/vnd.hedtech.integration.admission-applications-submissions.v1+json':$accept;
                $link=match($resource){'admission-applications-submissions'=>'applicant','student-aptitude-assessments'=>'student','personal-relationship-initiation-process'=>'subjectPerson',default=>'person'};
                $body[$link]=['id'=>$personId];
                if($resource==='personal-relationship-initiation-process')unset($body['id']);
                if($resource==='admission-applications-submissions') {
                    if(empty($body['academicPeriod']['id'])||empty($body['applicationAcademicPrograms'][0]['program']['id']))throw new ApplicationValidation(['An application import requires entry term and academic program.']);
                    $body['referenceId']='CRM-'.substr(hash('sha256',$record['id']),0,24);
                }
            }
            $operations[]=['key'=>$key,'method'=>$method,'path'=>$path,'accept'=>$accept,'contentType'=>$contentType,'body'=>$body];
        }
        return ['format'=>1,'connection'=>'ethos-default','connectionRevision'=>$connectionRevision,'source'=>['id'=>$record['id'],'revision'=>$record['revision'],'module'=>'admissions','formId'=>$record['form_id']??'general','formName'=>$record['schema']['name'],'formRevision'=>$record['schema']['revision']],
            'personId'=>$personId,'identity'=>['firstName'=>$person['names'][0]['firstName'],'lastName'=>$person['names'][0]['lastName'],'dateOfBirth'=>$person['dateOfBirth']],
            'createdAt'=>gmdate('c'),'createdBy'=>$actor,'policies'=>$mapping['rows'],'operations'=>$operations,'coverage'=>$review['coverage'],'workflow'=>$review['workflow']];
    }
    public static function savePackage(array $package): string
    {
        $dir=self::directory();if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Import storage is unavailable.',503);
        $key=hash('sha256',$package['source']['id']);$path=$dir.'/'.$key.'.json';
        $lock=fopen($dir.'/'.$key.'.lock','c');if(!$lock)throw new \RuntimeException('Import storage is unavailable.',503);
        try { if(!flock($lock,LOCK_EX))throw new \RuntimeException('Import is busy.',409);
            if(is_file($dir.'/'.$key.'.receipt.json'))throw new \RuntimeException('This application already has an import receipt. Review it before creating another package.',409);
            self::write($path,$package);return $key;
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    private static function write(string $path,array $value): void
    {
        $tmp=tempnam(dirname($path),'import-');if(!$tmp)throw new \RuntimeException('Import receipt could not be saved.',503);
        try { if(file_put_contents($tmp,json_encode($value,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n",LOCK_EX)===false||!rename($tmp,$path))throw new \RuntimeException('Import receipt could not be saved.',503); }
        finally{if(is_file($tmp))unlink($tmp);}
    }
    public static function execute(string $key,string $revision,callable $transport): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \RuntimeException('Invalid import package.');
        $base=self::directory().'/'.$key;$lock=fopen($base.'.lock','c');if(!$lock)throw new \RuntimeException('Import package is unavailable.');
        try {
            if(!flock($lock,LOCK_EX|LOCK_NB))throw new \RuntimeException('Import is already running.');
            $package=json_decode((string)file_get_contents($base.'.json'),true,32,JSON_THROW_ON_ERROR);
            if(($package['format']??null)!==1||($package['connection']??'')!=='ethos-default'||!hash_equals($package['connectionRevision'],$revision))throw new \RuntimeException('The connection changed; prepare and review the import again.');
            if(!self::guid($package['personId']))throw new \RuntimeException('The resolved person is invalid.');
            $hash=hash_file('sha256',$base.'.json');$receiptPath=$base.'.receipt.json';
            $receipt=is_file($receiptPath)?json_decode((string)file_get_contents($receiptPath),true,16,JSON_THROW_ON_ERROR):['packageHash'=>$hash,'state'=>'new','steps'=>[]];
            if(!hash_equals($receipt['packageHash'],$hash))throw new \RuntimeException('The package changed after an import started. Review the receipt.');
            if(in_array($receipt['state'],['started','unknown','rejected'],true))throw new \RuntimeException('A previous write requires reconciliation. No request has been repeated.');
            if($receipt['state']==='submitted')return $receipt;
            // Verify the selected GUID against the saved applicant before any write.
            $current=$transport(['method'=>'GET','path'=>'/api/persons/'.$package['personId'],'accept'=>'application/vnd.hedtech.integration.v12.6.0+json']);
            $legal=array_values(array_filter($current['names']??[],static fn($name)=>($name['type']['category']??'')==='legal'));
            $same=static fn($a,$b)=>is_string($a)&&is_string($b)&&strtolower(trim($a))===strtolower(trim($b));
            if(($current['id']??'')!==$package['personId']||count($legal)!==1||!$same($legal[0]['firstName']??null,$package['identity']['firstName'])||!$same($legal[0]['lastName']??null,$package['identity']['lastName'])||($current['dateOfBirth']??'')!==$package['identity']['dateOfBirth'])throw new \RuntimeException('The selected Colleague person does not match the saved application identity. No write was sent.');
            // Build all operations before sending any, so review conflicts fail without a partial import.
            $operations=$package['operations'];
            foreach($operations as &$operation) {
                self::validateOperation($operation,$package['personId']);
                if($operation['method']==='PUT')$operation['body']=self::mergePerson($current,$operation['body'],$package['policies']);
            }unset($operation);
            foreach($operations as $operation) {
                if(!in_array($operation['path'],['/api/admission-applications','/api/person-external-education'],true))continue;
                $link=$operation['path']==='/api/admission-applications'?'applicant':'person';
                $criteria=rawurlencode(json_encode([$link=>['id'=>$package['personId']]],JSON_THROW_ON_ERROR));
                $existing=$transport(['method'=>'GET','path'=>$operation['path'].'?limit=100&offset=0&criteria='.$criteria,'accept'=>$operation['accept']]);
                if(!array_is_list($existing)||count($existing)>100)throw new \RuntimeException('Existing-record checks were incomplete. No write was sent.');
                foreach($existing as $row) {
                    if(($row[$link]['id']??'')!==$package['personId'])throw new \RuntimeException('An existing-record query returned another person. No write was sent.');
                    $duplicate=$link==='applicant'?($row['academicPeriod']['id']??null)===($operation['body']['academicPeriod']['id']??null):($row['institution']['id']??null)===($operation['body']['institution']['id']??null);
                    if($duplicate)throw new \RuntimeException('A Colleague application for this term or attendance record for this institution already exists. Review it before importing; no write was sent.');
                }
            }
            foreach($operations as $operation) {
                $receipt['state']='started';$receipt['activeStep']=$operation['key'];$receipt['updatedAt']=gmdate('c');self::write($receiptPath,$receipt);
                try {$response=$transport($operation);}catch(\Throwable) {
                    $receipt['state']='unknown';self::write($receiptPath,$receipt);throw new \RuntimeException('The API write did not finish reliably. Review the private receipt and Colleague before retrying. No automatic retry was sent.');
                }
                if(!is_array($response)||!self::guid($response['id']??'')) { $receipt['state']='unknown';self::write($receiptPath,$receipt);throw new \RuntimeException('The API response did not identify a saved record. Reconcile the receipt before retrying.'); }
                $link=match($operation['path']){'/api/admission-applications'=>'applicant','/api/person-external-education','/api/person-emergency-contacts'=>'person','/api/student-aptitude-assessments'=>'student','/api/personal-relationship-initiation-process'=>'subjectPerson',default=>null};
                if(($operation['method']==='PUT' && $response['id']!==$package['personId']) || ($link!==null && ($response[$link]['id']??'')!==$package['personId'])){ $receipt['state']='unknown';self::write($receiptPath,$receipt);throw new \RuntimeException('The returned subject identity requires reconciliation.'); }
                $receipt['steps'][]=['key'=>$operation['key'],'id'=>$response['id'],'submittedAt'=>gmdate('c')];
                // The receipt stays started until the entire package completes. A crash requires reconciliation.
                self::write($receiptPath,$receipt);
            }
            $receipt['state']='submitted';unset($receipt['activeStep']);self::write($receiptPath,$receipt);return $receipt;
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    private static function validateOperation(array $operation,string $person): void
    {
        $allowed=['/api/admission-applications','/api/person-external-education','/api/person-emergency-contacts','/api/personal-relationship-initiation-process','/api/student-aptitude-assessments'];
        if(!(($operation['method']==='PUT' && $operation['path']==='/api/persons/'.$person)||($operation['method']==='POST' && in_array($operation['path'],$allowed,true))))throw new \RuntimeException('Unsupported import operation.');
        if(!is_array($operation['body']??null))throw new \RuntimeException('Invalid import body.');
    }
    public static function mergePerson(array $existing,array $incoming,array $policies): array
    {
        $review=[];foreach($policies as $row)if(($row['existing']??'')==='review' && !empty($row['target']))$review[$row['target']]=true;
        $targets=FormMappings::destinations();
        foreach($review as $target=>$yes) {
            $definition=$targets[$target];if($definition['resource']!=='persons')continue;
            $read=static function($data,$path){foreach($path as $key){if(!is_array($data)||!array_key_exists($key,$data))return null;$data=$data[$key];}return $data;};
            $before=$read($existing,$definition['path']);$after=$read($incoming,$definition['path']);
            if($before!==null&&$before!==''&&$before!==[]&&$after!==null&&$before!==$after)throw new \RuntimeException('An existing person value requires staff review before import.');
        }
        $merge=static function(array $old,array $new) use (&$merge):array {
            foreach($new as $key=>$value) {
                if(!array_key_exists($key,$old)||$old[$key]===null||$old[$key]===''||$old[$key]===[])$old[$key]=$value;
                elseif(is_array($value)&&is_array($old[$key])&&!array_is_list($value)&&!array_is_list($old[$key]))$old[$key]=$merge($old[$key],$value);
            }return $old;
        };
        foreach(['names','addresses','emails','phones','races'] as $collection)if(isset($incoming[$collection])) {
            foreach($incoming[$collection] as $entry) {
                $match=null;
                foreach($existing[$collection]??[] as $i=>$old) {
                    $equal=match($collection){'names'=>($entry['type']['category']??'')==='legal'?($old['type']['category']??'')==='legal':(($old['type']['category']??'')===($entry['type']['category']??'')&&strcasecmp($old['lastName']??'',$entry['lastName']??'')===0),'addresses'=>($old['type']['addressType']??'')===($entry['type']['addressType']??''),'emails'=>($old['type']['emailType']??'')===($entry['type']['emailType']??''),'phones'=>($old['type']['phoneType']??'')===($entry['type']['phoneType']??''),'races'=>($old['race']['id']??null)!==null&&($old['race']['id']??null)===($entry['race']['id']??null)||(!empty($old['reporting'][0]['country']['racialCategory'])&&($old['reporting'][0]['country']['racialCategory']??null)===($entry['reporting'][0]['country']['racialCategory']??null)),default=>$old===$entry};
                    if($equal){$match=$i;break;}
                }
                if($match===null)$existing[$collection][]=$entry;
                elseif($collection==='names' && ($entry['type']['category']??'')==='legal')$existing[$collection][$match]=$merge($existing[$collection][$match],$entry);
                // Existing addresses/contact values are not replaced under fill-only-if-blank.
            }unset($incoming[$collection]);
        }
        unset($existing['metadata']);return $merge($existing,$incoming);
    }
}
