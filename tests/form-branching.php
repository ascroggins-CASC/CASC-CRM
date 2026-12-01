<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Recruiting\DemoRecruitmentForms as Recruitment;
use App\Core\FormBranching as Branch;
$_SESSION = [];
$assert=static function(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); };
$reject=static function(callable $action) use($assert): void { try { $action(); } catch(ApplicationValidation) { return; } throw new RuntimeException('Invalid branching accepted'); };
$field=static fn(string $id,string $type,array $extra=[]):array=>array_replace(['id'=>$id,'type'=>$type,'label'=>$id,'help'=>'','required'=>false,'options'=>[]],$extra);
$rule=static fn(string $source,string $value,string $operator='equals'):array=>['field'=>$source,'operator'=>$operator,'value'=>$value];
$schema=['name'=>'Branch test','description'=>'','fields'=>[
    $field('prior','radio',['required'=>true,'options'=>['Yes','No'],'branching'=>true]),
    $field('college','section',['showWhen'=>$rule('prior','Yes')]),
    $field('college_name','text',['required'=>true]),
    $field('graduated','select',['options'=>['Yes','No']]),
    $field('graduation_date','date',['required'=>true,'showWhen'=>$rule('graduated','Yes')]),
    $field('other','section'),
    $field('other_details','email',['showWhen'=>$rule('prior','No')]),
    $field('permission','checkbox'),
    $field('no_permission','text',['showWhen'=>$rule('permission','0')]),
    $field('follow_up','text',['showWhen'=>$rule('prior','No','notEquals')]),
]];
$normalized=Apps::validateSchema($schema);
$assert($normalized['fields'][0]['branching'] === true, 'Branching checkbox setting was not retained');
$invalidToggle=$schema;$invalidToggle['fields'][0]['branching']='yes';$reject(fn()=>Apps::validateSchema($invalidToggle));
$assert($normalized['fields'][1]['showWhen']===$rule('prior','Yes'),'Rule lost while saving schema');
$values=Apps::validateAnswers($normalized,['prior'=>'No','college_name'=>['forged'],'graduated'=>'Yes','graduation_date'=>'not-a-date'],true);
$assert($values['college_name']==='' && $values['graduation_date']==='','Hidden forged answers were retained');
$visible=Branch::visibility($normalized['fields'],['prior'=>'No','graduated'=>'Yes']);
$assert(!$visible['graduated'] && !$visible['graduation_date'] && $visible['other_details'] && $visible['no_permission'],'Hidden source or section inheritance failed');
$assert(!Branch::visibility($normalized['fields'],[])['follow_up'],'Unanswered not-equal controller revealed questions');
$assert(!Branch::visibility($normalized['fields'],['prior'=>'FORGED'])['follow_up'],'Invalid controller revealed questions');
$reject(fn()=>Apps::validateAnswers($normalized,['prior'=>'Yes'],true));
Apps::validateAnswers($normalized,['prior'=>'Yes','college_name'=>'Synthetic college','graduated'=>'No'],true);
$reject(fn()=>Apps::validateAnswers($normalized,['prior'=>'Yes','college_name'=>'Synthetic college','graduated'=>'Yes'],true));
Apps::validateAnswers($normalized,['prior'=>'Yes','college_name'=>'Synthetic college','graduated'=>'Yes','graduation_date'=>'2025-05-01'],true);
Apps::validateAnswers($normalized,['prior'=>'Yes'],false);
foreach ([$rule('college_name','Yes'),$rule('missing','Yes'),$rule('prior','forged'),$rule('prior','Yes','execute')] as $bad) {
    $invalid=$schema;$invalid['fields'][1]['showWhen']=$bad;$reject(fn()=>Apps::validateSchema($invalid));
}
$invalid=$schema;$invalid['fields'][0]['showWhen']=$rule('graduated','Yes');$reject(fn()=>Apps::validateSchema($invalid));
$invalid=$schema;$invalid['fields'][]=$field('next','step',['showWhen'=>$rule('prior','Yes')]);$reject(fn()=>Apps::validateSchema($invalid));
$steps=$schema;$steps['fields'][5]=$field('next','step');
$assert(Branch::visibility(Apps::validateSchema($steps)['fields'],['prior'=>'No'])['permission'],'Section rule leaked across a step');
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$id=Apps::createForm('Conditional application');$saved=Apps::saveSchema($schema,1,$id);
$recordId=Apps::saveApplication('',['form_id'=>$id,'revision'=>'2','status'=>'Ready for review','applicant_first_name'=>'Synthetic','applicant_last_name'=>'Applicant','applicant_email'=>'applicant@example.test','answers'=>['prior'=>'No']]);
$record=Apps::record($recordId);
$schema['fields'][1]['showWhen']=$rule('prior','No');Apps::saveSchema($schema,2,$id);
$assert(Apps::record($recordId)===$record,'Changing rules altered historical application');
$recruitId=Recruitment::createForm('Conditional inquiry');Recruitment::saveSchema($normalized,1,$recruitId);
$inquiry=Recruitment::record(['form_id'=>$recruitId,'form_revision'=>'2','first_name'=>'Synthetic','last_name'=>'Visitor','email'=>'visitor@example.test','subject'=>'Branching','message'=>'Please send information.','contact_preference'=>'Email','answers'=>['prior'=>'No']]);
$assert(\App\Modules\Recruiting\DemoRecruitment::inquiry($inquiry)['values']['college_name']==='','Recruitment branching did not apply');
echo "Branching passed: schema validation, sections, individual rules, hidden dependencies, checkbox/no-answer cases, server filtering, drafts, both modules and historical snapshots.\n";
