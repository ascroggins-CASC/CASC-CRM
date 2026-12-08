<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Core/SampleData.php';
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Core\SampleData;
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Recruiting\DemoRecruitment as Recruitment;
use App\Modules\Recruiting\DemoRecruitmentForms as Forms;
$directory = sys_get_temp_dir() . '/crm-sample-cleanup-' . bin2hex(random_bytes(8)); mkdir($directory);
$previousStore = getenv('CRM_STAFF_STORE'); putenv('CRM_STAFF_STORE=' . $directory . '/unused-accounts.json');
$assert=static function(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); };
try {
    $_SESSION=['staff_auth'=>['id'=>'preserved'], 'staff_csrf'=>'preserved'];
    Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php'); Recruitment::seed(); Forms::seed();
    $formId=Apps::createForm('Preserved form');
    $applicationId=Apps::saveApplication('', ['form_id'=>$formId,'revision'=>'1','applicant_name'=>'Manual Applicant','status'=>'Draft']);
    $inquiryId=Forms::record(['form_revision'=>'1','first_name'=>'Manual','last_name'=>'Visitor','email'=>'manual@example.test','subject'=>'Question','message'=>'Please send information.','contact_preference'=>'Email']);
    $manualApplication=Apps::record($applicationId);$manualInquiry=Recruitment::inquiry($inquiryId);
    $forms=Apps::forms();$lists=\App\Modules\ValidationLists\DemoValidationLists::all();
    $_SESSION['applicant_profile_demo']=['first_name'=>'Sam','last_name'=>'Taylor','email'=>'sam.taylor@example.com'];
    $linkedInquiry = Recruitment::record(['prospect_id'=>'PR-1001','subject'=>'Follow up','message'=>'Recorded by staff.','contact_preference'=>'Email']);
    SampleData::disable();
    $assert(count(Apps::records())===1 && Apps::record($applicationId)===$manualApplication,'Manual application changed');
    $assert(count(Recruitment::inquiries())===2 && Recruitment::inquiry($inquiryId)===$manualInquiry,'Manual inquiry changed');
    $assert(Recruitment::inquiry($linkedInquiry)['prospect_id']==='PR-1001' && Recruitment::prospect('PR-1001')!==null,'A prospect used by a manual inquiry was removed');
    $assert(count(Recruitment::prospects())===2,'Unreferenced seeded prospects remain');
    $assert(Apps::forms()===$forms && \App\Modules\ValidationLists\DemoValidationLists::all()===$lists,'Forms or lists changed');
    $assert($_SESSION['staff_auth']['id']==='preserved' && $_SESSION['staff_csrf']==='preserved','Authentication changed');
    $assert(\App\Modules\Applications\DemoApplicantProfile::current()===['first_name'=>'','last_name'=>'','email'=>''],'Fictional applicant prefill remains');
    $before=$_SESSION;SampleData::apply();$assert($_SESSION===$before,'Repeated cleanup changed manual data');
    $_SESSION=[];SampleData::apply();Apps::seed(SampleData::data());Recruitment::seed();
    $assert(Apps::records()===[] && Recruitment::prospects()===[] && Recruitment::inquiries()===[],'Fresh session recreated sample records');
    $assert(count(array_filter(SampleData::data()))===0,'Hard-coded workspace fixtures remain');
    echo "Sample cleanup passed: empty workspaces, disabled reseeding/prefill, manual record preservation, forms/lists/auth protection and repeated cleanup.\n";
} finally { unlink(SampleData::path());rmdir($directory);putenv($previousStore===false?'CRM_STAFF_STORE':'CRM_STAFF_STORE='.$previousStore); }
