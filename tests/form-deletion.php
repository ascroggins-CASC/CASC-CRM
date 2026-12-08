<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitment.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Recruiting\DemoRecruitmentForms as Forms;
$_SESSION = [];
$assert = static function(bool $ok): void { if (!$ok) { throw new RuntimeException('Form deletion assertion failed.'); } };
$reject = static function(callable $action, int $code) use ($assert): void {
    try { $action(); } catch (RuntimeException $error) { $assert($error->getCode() === $code); return; }
    throw new RuntimeException('Unsafe form deletion accepted');
};
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php'); Forms::seed();
foreach ([Apps::class, Forms::class] as $store) {
    $id = $store::createForm('Unused form');
    $reject(fn()=> $store::deleteForm($id, 0), 409);
    $assert(isset($store::forms()[$id]));
    $store::deleteForm($id, 1); $assert(!isset($store::forms()[$id]));
    $reject(fn()=> $store::deleteForm($id, 1), 404);
    $assert($store::isStarterForm($store::forms()['general']));
}
$admissions = Apps::createForm('Draft form');
$recordId = Apps::saveApplication('', ['form_id'=>$admissions,'revision'=>'1','applicant_name'=>'Synthetic Applicant','status'=>'Draft']);
$snapshot = Apps::record($recordId);
$reject(fn()=> Apps::deleteForm($admissions,1),422); $assert(Apps::record($recordId) === $snapshot);
$recruitment = Forms::createForm('Inquiry form');
Forms::record(['form_id'=>$recruitment,'form_revision'=>'1','first_name'=>'Synthetic','last_name'=>'Visitor','email'=>'visitor@example.test','subject'=>'Visit','message'=>'Please arrange a visit.','contact_preference'=>'Email']);
$reject(fn()=> Forms::deleteForm($recruitment,1),422);
// Usage remains after session records go away, and legacy records are backfilled.
unset($_SESSION['application_demo']['records'], $_SESSION['recruitment_demo']);
$reject(fn()=> Apps::deleteForm($admissions,1),422); $reject(fn()=> Forms::deleteForm($recruitment,1),422);
$legacy = Apps::createForm('Legacy used form'); $_SESSION['application_demo']['records']['old']=['form_id'=>$legacy];
$reject(fn()=> Apps::deleteForm($legacy,1),422);
$starter = Apps::forms()['general'];
$starter['description'] = 'Edited by the campus';
Apps::saveSchema($starter, $starter['revision']);
$reject(fn()=> Apps::deleteForm('general', Apps::forms()['general']['revision']),422);
\App\Core\FormUsage::remember('recruitment', 'general');
$reject(fn()=> Forms::deleteForm('general', Forms::forms()['general']['revision']),422);

$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php'); Forms::seed();
$record = Apps::record('APP-1001');
foreach ([Apps::class, Forms::class] as $store) {
    $revision = $store::forms()['general']['revision'];
    $reject(fn()=> $store::deleteForm('general', $revision - 1),409);
    $store::deleteForm('general', $revision);
    $assert(!isset($store::forms()['general']));
}
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php'); Forms::seed();
$assert($record !== null && Apps::record('APP-1001') === $record);
$assert(!isset(Apps::forms()['general'], Forms::forms()['general']));
echo "Form deletion passed for unused, edited, stale and used forms, and retained record snapshots.\n";
