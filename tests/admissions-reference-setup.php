<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/modules/ValidationLists/AdmissionsReferenceSetup.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
use App\Modules\ValidationLists\AdmissionsReferenceSetup as Setup;
$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$_SESSION = []; Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$custom = Lists::save('', ['name'=>'Local choices','description'=>'Keep this list','source'=>'local','resource'=>'','items'=>[['code'=>'KEEP','label'=>'Keep','description'=>'Local help','active'=>true]]],0);
$snapshot = Apps::record('APP-1001');
$ids = Setup::configure('ethos-default');
$assert(count($ids)===6 && count(Lists::all())===8, 'Six references were not configured');
$assert($ids['academic-periods']==='terms' && $ids['academic-programs']==='academic_programs', 'Default identities changed');
$assert(Lists::get($custom['id'])===$custom && Lists::get('student_type')['source']==='local', 'Local lists changed');
$before = $_SESSION; $assert(Setup::configure('ethos-default')===$ids && $_SESSION===$before, 'Setup is not idempotent');
foreach ($ids as $resource=>$id) {
    $list = Lists::get($id);
    $assert($list['mapping']['code']==='/code' && $list['mapping']['label']==='/title' && $list['connection']==='ethos-default', 'Wrong explicit reference mapping');
    $row = ['id'=>'12345678-1234-4234-8234-123456789012','code'=>$resource==='academic-programs'?'CS':'REF','title'=>'Synthetic choice','description'=>'Source help'];
    if ($resource==='academic-periods') { $row+=['startOn'=>'2030-01-01','endOn'=>'2030-05-31','category'=>['type'=>'term']]; }
    if ($resource==='academic-programs') { $row['status']='active'; }
    Lists::refresh($id,$list['revision'],static fn()=>['connection'=>'ethos-default','fetchedAt'=>gmdate('c'),'resources'=>[$resource=>[$row]]]);
    $assert(count(Lists::active(Lists::get($id)))>=1, 'Explicit mapping did not import '.$resource);
}
$assert(Apps::record('APP-1001')===$snapshot, 'Import changed historical application');
$list=Lists::get($ids['sites']); $list['items'][0]['active']=false; $list['items'][0]['description']='Campus-defined help'; Lists::save($list['id'],$list,$list['revision']);
$before=$_SESSION; Setup::configure('ethos-default'); $assert($_SESSION===$before,'Setup replaced imported choices or local visibility/help');
// Multiple deliberate lists for one resource must be resolved explicitly, with no partial setup.
Lists::save('', ['name'=>'Second site list','description'=>'','source'=>'api','connection'=>'ethos-default','resource'=>'sites','mapping'=>\App\Modules\ValidationLists\ReferenceMapping::defaults(),'items'=>[]],0);
$before=$_SESSION;
try { Setup::configure('ethos-default'); throw new LogicException('Ambiguous list accepted'); } catch (RuntimeException $error) { $assert($error->getCode()===409 && $_SESSION===$before,'Ambiguity did not roll back'); }
echo "Admissions reference setup passed: six explicit API mappings, identity preservation, idempotency, imports, snapshots, local choices/help/visibility and ambiguous-source refusal.\n";
