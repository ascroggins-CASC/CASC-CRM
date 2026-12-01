<?php
declare(strict_types=1);
namespace App\Modules\Recruiting;
use App\Modules\Applications\ApplicationValidation;

/** Shared event definitions until SQL event storage is connected; no registrant data is created here. */
final class EventPlans
{
    public static function path(): string { return (getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__,2).'/storage').'/recruitment-events.json'; }
    public static function all(): array
    {
        if(!is_file(self::path()))return [];
        try{$data=json_decode((string)file_get_contents(self::path()),true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \RuntimeException('Event storage is unavailable.',503);}
        if(($data['format']??null)!==1 || !is_array($data['events']??null))throw new \RuntimeException('Event storage is unavailable.',503);
        foreach($data['events'] as $id=>$event) { if(!is_array($event)||($event['id']??null)!==$id||!is_string($event['name']??null)||!is_string($event['startAt']??null)||!is_int($event['revision']??null)||!is_array($event['registrations']??null))throw new \RuntimeException('Event storage is unavailable.',503); }
        return $data['events'];
    }
    public static function upcoming(array $events,?\DateTimeImmutable $now=null): array
    {
        $zone=new \DateTimeZone('America/Chicago');$now??=new \DateTimeImmutable('now',$zone);$result=[];
        foreach($events as $id=>$event) {
            $when=isset($event['startAt']) ? \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',($event['endAt']??'')?:$event['startAt'],$zone) : \DateTimeImmutable::createFromFormat('!M j, Y',$event['date']??'',$zone);
            if(!$when)continue;
            // Legacy date-only fixtures include the whole event day.
            if(!isset($event['startAt']))$when=$when->setTime(23,59);
            if($when>=$now){$event['_sort']=$event['startAt']??$when->format('Y-m-d\TH:i');$result[$id]=$event;}
        }
        uasort($result,static fn($a,$b)=>strcmp($a['_sort'],$b['_sort']));return $result;
    }
    public static function save(string $id,array $input): string
    {
        $text=static fn($key)=>is_string($input[$key]??null)?trim($input[$key]):'';
        $name=$text('name');$type=$text('type');$location=$text('location');$owner=$text('owner');$description=$text('description');
        $zone=new \DateTimeZone('America/Chicago');$parse=static fn($value)=>preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$value)?\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$zone):false;$start=$parse($text('startAt'));$end=$text('endAt')!==''?$parse($text('endAt')):null;
        $capacity=filter_var($input['capacity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($name===''||strlen($name)>160||$type===''||strlen($type)>80||$location===''||strlen($location)>200||strlen($owner)>120||strlen($description)>4000||!$capacity||!$start||$start->format('Y-m-d\TH:i')!==$text('startAt')||($end!==null&&(!$end||$end->format('Y-m-d\TH:i')!==$text('endAt')||$end<$start)))throw new ApplicationValidation(['Enter a name, event type, location, valid dates and a capacity of 1–100,000. End time must follow the start time.']);
        $lock=fopen(self::path().'.lock','c');if(!$lock)throw new \RuntimeException('Event storage is unavailable.',503);$temporary=false;
        try{
            if(!flock($lock,LOCK_EX))throw new \RuntimeException('Event storage is busy.',503);
            $events=self::all();$existing=$id!==''?($events[$id]??null):null;
            if($id!==''&&!$existing)throw new \RuntimeException('Event not found.',404);
            if(!is_string($input['revision']??null)||!ctype_digit($input['revision'])||(int)$input['revision']!==($existing['revision']??0))throw new \RuntimeException('This event changed. Reload before saving.',409);
            if(!$existing&&count($events)>=1000)throw new ApplicationValidation(['The event limit has been reached.']);
            $actor=\App\Core\StaffAuth::user();$actorId=$actor['id']??null;$stamp=gmdate('c');$id=$id?:'EVT-'.bin2hex(random_bytes(8));
            $events[$id]=['id'=>$id,'name'=>$name,'type'=>$type,'location'=>$location,'owner'=>$owner,'description'=>$description,'capacity'=>$capacity,'startAt'=>$text('startAt'),'endAt'=>$text('endAt'),'date'=>$start->format('M j, Y'),'month'=>strtoupper($start->format('M')),'day'=>$start->format('j'),'time'=>$start->format('g:i A').($end?' – '.$end->format('g:i A'):''),'registrations'=>$existing['registrations']??[],'checked'=>$existing['checked']??[],'revision'=>($existing['revision']??0)+1,'createdAt'=>$existing['createdAt']??$stamp,'createdBy'=>$existing['createdBy']??$actorId,'modifiedAt'=>$stamp,'modifiedBy'=>$actorId];
            $temporary=tempnam(dirname(self::path()),'event-plans-');
            if(!$temporary||file_put_contents($temporary,json_encode(['format'=>1,'events'=>$events],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n")===false||!rename($temporary,self::path()))throw new \RuntimeException('Event could not be saved.',503);
            return $id;
        }finally{if(is_string($temporary)&&is_file($temporary))unlink($temporary);flock($lock,LOCK_UN);fclose($lock);}
    }
}
