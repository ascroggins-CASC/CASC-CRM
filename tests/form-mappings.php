<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require dirname(__DIR__).'/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\FormMappings as Maps;
use App\Modules\Recruiting\DemoRecruitmentForms as Recruitment;
$_SESSION=[]; Apps::seed(require dirname(__DIR__).'/src/Demo/data.php'); Recruitment::seed();
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$reject=static function(callable $fn):void{try{$fn();}catch(\RuntimeException){return;}throw new RuntimeException('Invalid mapping accepted');};
foreach(['terms'=>'academic-periods','academic_programs'=>'academic-programs'] as $id=>$resource){
    $_SESSION['validation_lists'][$id]['resource']=$resource;$_SESSION['validation_lists'][$id]['syncedAt']='2026-11-19T00:00:00Z';
    foreach($_SESSION['validation_lists'][$id]['items'] as $index=>&$item){$item['ethosId']=sprintf('10000000-0000-4000-8000-%012d',$index+1);}unset($item);
}
$schema=Apps::forms()['general'];
$bindings=Maps::crmFields($schema,'admissions');
$check($bindings['core_first_name']['fixed'] && $bindings['core_first_name']['key']==='applicant.first_name','Standard first name was not automatic');
$check(!$bindings['term']['fixed'] && isset($bindings['term']['choices']['application.term']),'Custom question has no friendly field choices');
$forged=['version'=>1,'rows'=>['core_first_name'=>['crm'=>'custom.forged','target'=>'','existing'=>'fill_blank']]];
$check(Maps::configure($schema,'admissions',$forged)['rows']['core_first_name']['crm']==='applicant.first_name','Forged core binding was accepted');
$forged['rows']=['term'=>['crm'=>'custom.not_registered','target'=>'','existing'=>'fill_blank']];
$reject(fn()=>Maps::configure($schema,'admissions',$forged));
$legacy=$schema;$legacy['fieldMapping']=['rows'=>['core_first_name'=>['crm'=>'custom.legacy_first'],'term'=>['crm'=>'custom.legacy_term']]];
$legacyBindings=Maps::crmFields($legacy,'admissions');
$check($legacyBindings['core_first_name']['key']==='custom.legacy_first' && isset($legacyBindings['term']['choices']['custom.legacy_term']),'Saved bindings were discarded');
$_SESSION['recruitment_forms']['catalog-test']=['name'=>'Campus visits','fields'=>[['id'=>'preferred','label'=>'Preferred name']], 'fieldMapping'=>['rows'=>['preferred'=>['crm'=>'custom.preferred']]]];
$check(isset(Maps::crmFields($schema,'admissions')['term']['choices']['custom.preferred']),'Saved CRM fields from other forms were not reusable');
unset($_SESSION['recruitment_forms']['catalog-test']);
$mapping=['version'=>1,'rows'=>[
    'core_first_name'=>['crm'=>'applicant.first_name','target'=>'person.first_name','existing'=>'fill_blank'],
    'core_last_name'=>['crm'=>'applicant.last_name','target'=>'person.last_name','existing'=>'review'],
    'core_email'=>['crm'=>'applicant.email','target'=>'person.email','existing'=>'fill_blank'],
    'term'=>['crm'=>'application.term','target'=>'application.term','existing'=>'fill_blank'],
    'program'=>['crm'=>'application.program','target'=>'application.program','existing'=>'fill_blank'],
]];
$check(Maps::validate($schema,'admissions',$mapping)['valid'],'Verified mapping failed validation');
$reassigned=$mapping;$reassigned['rows']['term']['crm']='applicant.email';
$reject(fn()=>Maps::configure($schema,'admissions',$reassigned));
$savedBinding=$schema;$savedBinding['fieldMapping']=$mapping;$savedBinding['fieldMapping']['rows']['term']['crm']='custom.legacy_term';
$check(Maps::configure($savedBinding,'admissions',$savedBinding['fieldMapping'])['rows']['term']['crm']==='custom.legacy_term','Read-only CRM fields changed an existing storage assignment');
$before=$_SESSION;
$preview=Maps::preview($schema,'admissions',$mapping,['core_first_name'=>'Example','core_last_name'=>'Student','core_email'=>'example@example.test','term'=>'2027FA','program'=>'NURS']);
$check($preview['valid'],'Preview conversion failed');
$check($preview['payloads']['persons']['names'][0]['fullName']==='Example Student','Name assembly failed');
$check($preview['payloads']['persons']['emails'][0]['type']['emailType']==='personal','Email type missing');
$check($preview['payloads']['admission-applications-submissions']['academicPeriod']['id']===$_SESSION['validation_lists']['terms']['items'][1]['ethosId'],'Term code was not resolved to its GUID');
$check($_SESSION===$before,'Preview changed records or configuration');
$check(!Maps::preview($schema,'admissions',$mapping,['term'=>'Forged code'])['valid'],'Unknown reference code accepted');
$duplicate=$mapping;$duplicate['rows']['core_last_name']['target']='person.first_name';
$check(!Maps::validate($schema,'admissions',$duplicate)['valid'],'Duplicate destination accepted');
$wrong=$mapping;$wrong['rows']['term']['target']='application.program';unset($wrong['rows']['program']);
$wrongPreview=Maps::preview($schema,'admissions',$wrong,['term'=>'2027FA']);
$check(!$wrongPreview['valid'] && empty($wrongPreview['payloads']['admission-applications-submissions']['applicationAcademicPrograms']),'Wrong resource GUID entered payload');
$linkedReference=false;
foreach($wrongPreview['errors'] as $message)if(str_contains($message,'validation list is available')) {
    $check(($wrongPreview['issueLocations'][$message]['field']??null)==='term','Reference issue did not identify its question');$linkedReference=true;
}
$check($linkedReference,'Missing reference issue fixture');
$check(count($wrongPreview['errors'])===1,'An unlinked list should produce one clear message, without a second sample-code error');
$groupPayload=['personal-relationship-initiation-process'=>['related'=>['phone'=>['number'=>'9185550100'],'address'=>['addressLines'=>[],'place'=>['country'=>[]]]]]];
$groupReport=['errors'=>[],'warnings'=>[]];
\App\Modules\Applications\ColleagueMappingValues::finalize($groupPayload,$groupReport);
$check($groupReport['issueLocations']['Parent / guardian: the last name is missing. Enter it to complete the guardian details.']['targets']===['guardian.last_name'],'Guardian issue did not identify last-name destination');
$check($groupReport['issueLocations']['Parent / guardian: choose the Phone type under Colleague defaults so Colleague knows how to classify it.']['constant']==='guardian.phone_type','Guardian type issue did not identify its default');
$check($groupReport['issueLocations']['Parent / guardian address: the city is missing. Enter it to complete the address.']['targets']===['guardian.address.city'],'Address issue did not identify city destination');
$reject(fn()=>Maps::normalize($mapping,true));
$malicious=$mapping;$malicious['rows']['term']['target']='../../persons';$reject(fn()=>Maps::normalize($malicious));
$recordId=Apps::saveApplication('',['revision'=>(string)$schema['revision'],'applicant_name'=>'Synthetic historical applicant','applicant_email'=>'','status'=>'Draft','answers'=>[]]);
$historical=Apps::record($recordId);
$schema['fieldMapping']=$mapping;$saved=Apps::saveSchema($schema,$schema['revision']);
$check(Apps::forms()['general']['fieldMapping']===$mapping,'Mapping did not persist with definition');
$check(Apps::record($recordId)===$historical,'Mapping save changed a historical application');
unset($saved['fieldMapping']);$saved=Apps::saveSchema($saved,$saved['revision']);
$check($saved['fieldMapping']===$mapping,'Ordinary form save lost mappings');
$reject(fn()=>Apps::saveSchema($saved,1));
$recruit=Recruitment::forms()['general'];$crm=Maps::suggestions($recruit,'recruitment');
foreach($crm['rows'] as $row){$check($row['target']==='','Recruitment suggestion exports to Colleague');}
$recruit['fieldMapping']=$crm;$rs=Recruitment::saveSchema($recruit,$recruit['revision']);
$check($rs['fieldMapping']===$crm,'Recruitment reporting mappings were not saved');
$recruit['fieldMapping']=$mapping;$reject(fn()=>Recruitment::saveSchema($recruit,$rs['revision']));
echo "Form mappings passed: reporting bindings, verified destination/GUID checks, local payloads, read-only previews, persistence, snapshots, stale saves and CRM-only Recruitment.\n";
