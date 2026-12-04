<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require_once dirname(__DIR__).'/src/Core/DemoAccess.php';
require dirname(__DIR__).'/modules/Recruiting/EventPlans.php';
use App\Modules\Recruiting\EventPlans as Events;
use App\Core\Database;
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
    putenv('CRM_DATABASE_CONFIG='.$directory.'/missing.json');
    $reject(fn()=>Events::all(),503);
    $reject(fn()=>Events::save('',['name'=>'Test event'] + array_replace($input,['revision'=>'0','endAt'=>'2030-04-01T12:00'])),503);
    putenv('CRM_DATABASE_CONFIG');
    $check(Events::all()[$id]===$saved,'Invalid database configuration changed the original file');

    $databaseConfig=getenv('CRM_TEST_EVENT_DATABASE_CONFIG');
    if ($databaseConfig) {
        $source=file_get_contents(Events::path());
        putenv('CRM_DATABASE_CONFIG='.$databaseConfig);
        $database=Database::connect();
        $check(Events::all()===[],'The event integration test requires an empty test database');
        $newId=null;
        try {
            $check(Events::importFileRecords()===1,'File import did not copy the event');
            $check(Events::importFileRecords()===0,'Identical import was repeated');
            $check(Events::all()[$id]===$saved,'Import changed the event snapshot');
            $input['endAt']='2030-04-01T12:00';
            $input['capacity']='50';
            Events::save($id,$input);
            $reject(fn()=>Events::save($id,$input),409);
            $reject(fn()=>Events::importFileRecords(),409);
            $newId=Events::save('',array_replace($input,['revision'=>'0']));
            $_SESSION=[];
            $rows=Events::all();
            $check($rows[$id]['revision']===3 && $rows[$id]['capacity']===50 && $rows[$id]['createdAt']===$saved['createdAt'],'Database edit lost event metadata');
            $check($rows[$newId]['revision']===1,'New event was not available on a fresh database connection');
            $check(file_get_contents(Events::path())===$source,'Database writes changed the original file');
            echo "MariaDB event plans passed: import, restart-safe reads, creates, edits and conflict protection.\n";
        } finally {
            $remove=$database->prepare('DELETE FROM recruitment_event_plans WHERE id = ?');
            $remove->execute([$id]);
            if ($newId!==null) { $remove->execute([$newId]); }
        }
    }
    echo "Event plans passed: persistence, dates, revisions, immutable creation time, invalid-save preservation and upcoming/ongoing filtering.\n";
}finally{foreach(glob($directory.'/*')?:[] as $file)unlink($file);rmdir($directory);putenv('CRM_STAFF_STORE');putenv('CRM_DATABASE_CONFIG');}
