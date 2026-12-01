<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require dirname(__DIR__).'/modules/Admissions/ApplicationImport.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\FormMappings as Maps;
use App\Modules\Admissions\ApplicationImport as Import;
$dir=sys_get_temp_dir().'/crm-import-test-'.bin2hex(random_bytes(5));mkdir($dir);putenv('CRM_STAFF_STORE='.$dir.'/staff.json');
$check=static function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$reject=static function(callable $fn){try{$fn();}catch(RuntimeException){return;}throw new LogicException('Invalid import accepted.');};
$guid=static fn($n)=>sprintf('10000000-0000-4000-8000-%012d',$n);
try {
    $_SESSION=[];Apps::seed(require dirname(__DIR__).'/src/Demo/data.php');
    foreach(['country'=>'countries','school'=>'educational-institutions','contact'=>'emergency-contact-types','assessment'=>'aptitude-assessments','term'=>'academic-periods','program'=>'academic-programs'] as $key=>$resource) {
        $_SESSION['validation_lists']['test-'.$key]=['id'=>'test-'.$key,'name'=>$key,'description'=>'Synthetic','source'=>'api','resource'=>$resource,'connection'=>'ethos-default','syncedAt'=>'2030-01-01T00:00:00Z','revision'=>1,'items'=>[['code'=>$key==='country'?'USA':strtoupper($key),'label'=>'Synthetic '.$key,'description'=>'','active'=>true,'ethosId'=>$guid(count($_SESSION['validation_lists']))]]];
    }
    $fields=[];foreach(['permanent_street','permanent_city','permanent_state','permanent_postal','previous_names','emergency_first_name','emergency_last_name','emergency_phone','signature'] as $id)$fields[]=['id'=>$id,'label'=>$id,'type'=>'text','required'=>false,'options'=>[]];
    foreach(['race_native','race_black','race_white'] as $id)$fields[]=['id'=>$id,'label'=>$id,'type'=>'checkbox','required'=>false,'options'=>[]];
    foreach(['birth_date','act_date'] as $id)$fields[]=['id'=>$id,'label'=>$id,'type'=>'date','required'=>false,'options'=>[]];
    foreach(['high_school_from_month','high_school_from_year','high_school_graduation_month','high_school_graduation_year','high_school_gpa','act_composite'] as $id)$fields[]=['id'=>$id,'label'=>$id,'type'=>'number','required'=>false,'options'=>[]];
    foreach(['permanent_country'=>'country','high_school'=>'school','term'=>'term','program'=>'program'] as $id=>$key)$fields[]=['id'=>$id,'label'=>$id,'type'=>'select','required'=>false,'options'=>[],'listId'=>'test-'.$key];
    $fields[]=['id'=>'hispanic_latino','label'=>'Ethnicity','type'=>'radio','required'=>false,'options'=>['Hispanic/Latino','Non-Hispanic/Latino']];
    foreach($fields as &$field)$field['help']='';unset($field);
    $schema=Apps::validateSchema(['name'=>'Synthetic import form','description'=>'Synthetic validation only.','fields'=>$fields]);$schema['revision']=1;
    $mapping=Maps::suggestions($schema,'admissions');$mapping['constants']=['emergency.type'=>['list'=>'test-contact','code'=>'CONTACT'],'assessment.act.type'=>['list'=>'test-assessment','code'=>'ASSESSMENT']];
    $record=['id'=>'APP-SYNTHETIC','revision'=>1,'status'=>'Ready for review','first_name'=>'Example','last_name'=>'Student','email'=>'example@example.test','schema'=>$schema,'values'=>[
        'permanent_street'=>'1 Example Lane','permanent_city'=>'New York','permanent_state'=>'NY','permanent_postal'=>'10001','permanent_country'=>'USA','birth_date'=>'2000-01-01',
        'previous_names'=>"Earlier\nOld",'hispanic_latino'=>'Non-Hispanic/Latino','race_native'=>'1','race_black'=>'1','race_white'=>'0','high_school'=>'SCHOOL',
        'high_school_from_month'=>'08','high_school_from_year'=>'2014','high_school_graduation_month'=>'05','high_school_graduation_year'=>'2018','high_school_gpa'=>'3.75',
        'emergency_first_name'=>'Contact','emergency_last_name'=>'Person','emergency_phone'=>'9185550100','act_composite'=>'24','act_date'=>'2017-10-01','term'=>'TERM','program'=>'PROGRAM','signature'=>'Example Student']];
    $before=$_SESSION;$review=Import::review($record,$mapping);$check($review['valid'],implode(' ',$review['errors']));
    $check($_SESSION===$before,'Import review mutated the workspace');
    $p=$review['payloads']['persons'];$check(count($p['races'])===2,'Multiple races lost or unchecked race exported');
    $check($p['ethnicity']['reporting'][0]['country']['ethnicCategory']==='nonHispanic','Ethnicity misclassified');
    $check($p['addresses'][0]['address']['place']['country']['region']['code']==='US-NY','Address state not normalized');
    $check(count($p['names'])===3 && $p['names'][0]['type']['category']==='legal' && $p['names'][1]['lastName']==='Earlier','Previous names replaced legal name');
    $check($review['payloads']['person-external-education:high_school']['attendancePeriods'][0]['startOn']===['month'=>8,'year'=>2014] || $review['payloads']['person-external-education:high_school']['attendancePeriods'][0]['startOn']===['year'=>2014,'month'=>8],'Partial attendance dates were changed');
    $check(!isset($review['payloads']['person-external-education:high_school']['graduationDetails']['graduatedOn']),'Graduation day was invented');
    $check($review['payloads']['person-emergency-contacts']['contact']['name']===['fullName'=>'Contact Person'],'Unsupported emergency name components exported');
    $check(count(array_filter($review['coverage'],fn($r)=>$r['field']==='signature'&&$r['destination']===''))===1,'Unmapped answer disappeared from coverage');
    $bad=$record;unset($bad['values']['act_date']);$check(!Import::review($bad,$mapping)['valid'],'Missing test date accepted');
    $bad=$record;$bad['values']['act_composite']='999';$check(!Import::review($bad,$mapping)['valid'],'Invalid test score accepted');
    $bad=$record;$bad['values']['permanent_country']='FORGED';$check(!Import::review($bad,$mapping)['valid'],'Forged country accepted');
    $revision=str_repeat('a',64);$package=Import::package($record,$mapping,$guid(100),$revision,'synthetic-admin');
    $check(count($package['operations'])===5,'Grouped records did not produce separate import operations');
    $key=Import::savePackage($package);$calls=[];
    $current=['id'=>$guid(100),'names'=>[['type'=>['category'=>'legal'],'firstName'=>'Example','lastName'=>'Student','fullName'=>'Example Student']],'dateOfBirth'=>'2000-01-01','gender'=>'female'];
    $transport=static function($op)use(&$calls,$current,$guid){$calls[]=$op;if($op['method']==='GET')return str_starts_with($op['path'],'/api/persons/')?$current:[];return ['id'=>$op['method']==='PUT'?$current['id']:$guid(200+count($calls)),'person'=>['id'=>$current['id']],'applicant'=>['id'=>$current['id']],'student'=>['id'=>$current['id']],'subjectPerson'=>['id'=>$current['id']]];};
    $reject(fn()=>Import::execute($key,str_repeat('b',64),$transport));$check($calls===[],'Changed connection sent requests');
    $receipt=Import::execute($key,$revision,$transport);$check($receipt['state']==='submitted'&&count($receipt['steps'])===5,'Import receipt missing successful steps');
    $count=count($calls);Import::execute($key,$revision,$transport);$check(count($calls)===$count,'Completed import was repeated');
    $reject(fn()=>Import::savePackage($package));
    $record['id']='APP-UNCERTAIN';$key=Import::savePackage(Import::package($record,$mapping,$guid(100),$revision,'synthetic-admin'));$writes=0;
    $failing=static function($op)use($current,&$writes){if($op['method']==='GET')return str_starts_with($op['path'],'/api/persons/')?$current:[];$writes++;throw new RuntimeException('Synthetic timeout');};
    $reject(fn()=>Import::execute($key,$revision,$failing));$reject(fn()=>Import::execute($key,$revision,$failing));$check($writes===1,'Uncertain write was retried');
    $merged=Import::mergePerson($current,['gender'=>'male','names'=>[['type'=>['category'=>'legal'],'firstName'=>'Different']]],[]);
    $check($merged['gender']==='female'&&$merged['names'][0]['firstName']==='Example','Fill-blank policy overwrote existing identity');
    $reject(fn()=>Import::mergePerson($current,['gender'=>'male'],[['target'=>'person.sex','existing'=>'review']]));
    $record['id']='APP-DUPLICATE';$key=Import::savePackage(Import::package($record,$mapping,$guid(100),$revision,'synthetic-admin'));$writes=0;
    $duplicate=static function($op)use($current,&$writes,$review){if($op['method']!=='GET'){$writes++;throw new RuntimeException('Write was not expected');}if(str_starts_with($op['path'],'/api/persons/'))return $current;if(str_starts_with($op['path'],'/api/admission-applications?'))return [['applicant'=>['id'=>$current['id']],'academicPeriod'=>$review['payloads']['admission-applications-submissions']['academicPeriod']]];return [];};
    $reject(fn()=>Import::execute($key,$revision,$duplicate));$check($writes===0,'Existing term application was duplicated');
    echo "Application import passed: grouped payloads, multiple races, addresses, partial school dates, score validation, CRM coverage, identity guards, connection revisions, receipts and duplicate/uncertain-write protection.\n";
}finally {
    foreach(glob($dir.'/application-imports/*')?:[] as $file)unlink($file);
    if(is_dir($dir.'/application-imports'))rmdir($dir.'/application-imports');rmdir($dir);putenv('CRM_STAFF_STORE');
}
