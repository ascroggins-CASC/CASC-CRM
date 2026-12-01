<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require_once dirname(__DIR__).'/src/Core/DemoAccess.php';
require dirname(__DIR__).'/modules/Recruiting/EventPlans.php';
use App\Modules\Recruiting\EventPlans as Events;
$directory=sys_get_temp_dir().'/crm-event-test-'.bin2hex(random_bytes(8));mkdir($directory);putenv('CRM_STAFF_STORE='.$directory.'/users.json');$_SESSION=[];
$check=static function($condition,$message){if(!$condition)throw new RuntimeException($message);};
$reject=static function($action,$code){try{$action();}catch(RuntimeException $e){if($e->getCode()===$code||($code===422&&$e instanceof \App\Modules\Applications\ApplicationValidation))return;throw $e;}throw new RuntimeException('Expected rejection');};
try{
    $input=['name'=>'Campus visit','type'=>'Tour','location'=>'Main campus','owner'=>'Recruitment office','description'=>'Meet us','startAt'=>'2030-04-01T10:00','endAt'=>'2030-04-01T12:00','capacity'=>'30','revision'=>'0'];
    $id=Events::save('',$input);$event=Events::all()[$id];$check($event['revision']===1&&$event['registrations']===[],'New event invalid');
    $reject(fn()=>Events::save($id,$input),409);$input['revision']='1';$input['capacity']='40';Events::save($id,$input);
    $saved=Events::all()[$id];$check($saved['capacity']===40&&$saved['revision']===2&&$saved['createdAt']===$event['createdAt'],'Event update lost metadata');
    $input['revision']='2';$input['endAt']='2030-03-01T10:00';$reject(fn()=>Events::save($id,$input),422);$check(Events::all()[$id]===$saved,'Invalid save changed event');
    $now=new DateTimeImmutable('2030-04-01T11:00',new DateTimeZone('America/Chicago'));
    $check(count(Events::upcoming(Events::all(),$now))===1,'Ongoing event hidden');
    $check(Events::upcoming(Events::all(),$now->modify('+2 hours'))===[],'Ended event shown as upcoming');
    echo "Event plans passed: persistence, dates, revisions, immutable creation time, invalid-save preservation and upcoming/ongoing filtering.\n";
}finally{foreach(glob($directory.'/*')?:[] as $file)unlink($file);rmdir($directory);putenv('CRM_STAFF_STORE');}
