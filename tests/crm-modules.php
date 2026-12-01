<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Core/DemoAccess.php';
require_once dirname(__DIR__).'/src/Core/WorkspaceAccess.php';
use App\Core\CrmModules as Modules;
use App\Core\WorkspaceAccess as Access;
$directory=sys_get_temp_dir().'/crm-module-test-'.bin2hex(random_bytes(8));mkdir($directory);
putenv('CRM_STAFF_STORE='.$directory.'/users.json'); $_SESSION=[];
$check=static function($value,$message){if(!$value)throw new RuntimeException($message);};
$reject=static function($action,$code)use($check){try{$action();}catch(RuntimeException $e){$check($e->getCode()===$code,'Incorrect rejection');return;}throw new RuntimeException('Expected rejection');};
try {
    $check(Modules::enabled('admissions')&&!Modules::enabled('employment'),'Defaults changed');
    $original=Modules::revision();
    Modules::save(['enabled'=>[],'module_revision'=>$original]);
    foreach(['admissions','application-form','recruiting','inquiry','scholarships','employment'] as $page){$check(!Access::allows('admin',$page),'Disabled route allowed');}
    $check(Access::allows('admin','crm-config')&&Access::allows('admissions','work'),'Admin recovery/work unavailable');
    $data=Access::scope(require dirname(__DIR__).'/src/Demo/data.php','admin');
    foreach(['admissions','scholarships','events','tasks','activity'] as $key){$check($data[$key]===[],'Disabled module data leaked');}
    $reject(fn()=>Modules::save(['enabled'=>['employment'],'module_revision'=>$original]),409);
    $reject(fn()=>Modules::save(['enabled'=>[['forged']],'module_revision'=>Modules::revision()]),422);
    Modules::save(['enabled'=>['admissions','recruitment','scholarships','employment'],'module_revision'=>Modules::revision()]);
    foreach(['employment','employment_admin','admin'] as $role){$check(Access::allows($role,'employment'),'Employment role denied');}
    $check(!Access::allows('employment','employment-config')&&Access::allows('employment_admin','employment-config'),'Module admin boundary wrong');
    foreach(['admissions','recruitment','scholarships',null] as $role){$check(!Access::allows($role,'employment'),'Employment information exposed to another department');}
    $check(Access::scope(require dirname(__DIR__).'/src/Demo/data.php','employment')['people']===[],'Employment role received an unscoped person roster');
    $check(\App\Modules\Users\DemoUsers::normalizeRoles(['employment','employment_admin'])===['employment_admin'],'Redundant employment role not normalized');
    require_once dirname(__DIR__).'/modules/Applications/DemoApplications.php';
    require_once dirname(__DIR__).'/modules/EmploymentOutcomes/Foundation.php';
    $list=\App\Modules\ValidationLists\DemoValidationLists::save('', ['name'=>'Employment test statuses','description'=>'','source'=>'local','resource'=>'','items'=>[],'moduleScope'=>'employment'],0);
    $check(isset(\App\Modules\EmploymentOutcomes\Foundation::validationLists()[$list['id']]),'Employment list grouping missing');
    unset($list['moduleScope']);
    $list=\App\Modules\ValidationLists\DemoValidationLists::save($list['id'],$list,1);
    $check($list['moduleScope']==='employment','Ordinary save lost module grouping');
    $check(\App\Modules\EmploymentOutcomes\Foundation::surveyContract()['repeatSubmissions'],'Survey contract lost repeated responses');
    file_put_contents(Modules::path(),'invalid');$reject(fn()=>Modules::current(),503);
    echo "CRM modules passed: defaults, toggles, role boundaries, scoped dashboards, stale saves, forged input, recovery and fail-closed settings.\n";
} finally {foreach(glob($directory.'/*')?:[] as $file){unlink($file);}rmdir($directory);putenv('CRM_STAFF_STORE');}
