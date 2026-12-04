<?php
declare(strict_types=1);
namespace App\Modules\Recruiting;
use App\Core\Database;
use App\Core\StaffAuth;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Theme\ThemeSettings;

require_once dirname(__DIR__, 2) . '/src/Core/Database.php';
require_once __DIR__ . '/EventPlanDatabase.php';

/** Shared event definitions; no registrant data is created here. */
final class EventPlans
{
    public static function path(): string { return (getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__,2).'/storage').'/recruitment-events.json'; }
    public static function all(): array
    {
        return self::database()?->all() ?? self::fileRecords();
    }

    public static function forVisitorPreview(): array
    {
        if (!\App\Core\DemoAccess::isLocalPreview()) {
            throw new \RuntimeException('Page not found.', 404);
        }
        return Database::configured() ? (new EventPlanDatabase(Database::connect()))->all() : self::fileRecords();
    }

    private static function database(): ?EventPlanDatabase
    {
        if (!Database::configured()) { return null; }
        if (PHP_SAPI !== 'cli' && StaffAuth::user() === null) {
            throw new \RuntimeException('Staff sign-in is required for database event storage.', 403);
        }
        return new EventPlanDatabase(Database::connect());
    }

    public static function importFileRecords(): int
    {
        if (PHP_SAPI !== 'cli') { throw new \RuntimeException('Run the event migration from the CLI.', 403); }
        $database = self::database();
        if ($database === null) { throw new \RuntimeException('Configure the database before importing events.', 503); }
        if (!is_file(self::path())) { throw new \RuntimeException('The event plans file was not found.', 404); }
        return $database->import(self::fileRecords());
    }

    public static function validRecord(string $id, mixed $event): bool
    {
        return is_array($event) && ($event['id'] ?? null) === $id && is_string($event['name'] ?? null)
            && is_string($event['startAt'] ?? null) && is_int($event['revision'] ?? null) && is_array($event['registrations'] ?? null);
    }

    private static function fileRecords(): array
    {
        if(!is_file(self::path()))return [];
        try{$data=json_decode((string)@file_get_contents(self::path()),true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \RuntimeException('Event storage is unavailable.',503);}
        if(($data['format']??null)!==1 || !is_array($data['events']??null))throw new \RuntimeException('Event storage is unavailable.',503);
        foreach($data['events'] as $id=>$event) { if(!is_string($id)||!self::validRecord($id,$event))throw new \RuntimeException('Event storage is unavailable.',503); }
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
    public static function flyerSource(array $event): string
    {
        $source = $event['flyer'] ?? '';
        return is_string($source) && strlen($source) <= 350000
            && preg_match('~\Adata:image/(?:png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}\z~', $source) === 1 ? $source : '';
    }

    private static function uploadedFlyer(array $upload): ?string
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
        require_once dirname(__DIR__) . '/Theme/ThemeSettings.php';
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
            || !is_uploaded_file($upload['tmp_name']) || ($upload['size'] ?? 0) > ThemeSettings::ICON_MAX_BYTES) {
            throw new ApplicationValidation(['Choose a PNG, JPG or WebP flyer that can be resized, or upload one up to 256 KB.']);
        }
        $bytes = file_get_contents($upload['tmp_name']);
        try {
            if ($bytes !== false) { return ThemeSettings::imageData($bytes); }
        } catch (\RuntimeException $error) {
            if ($error->getCode() !== 422) { throw $error; }
        }
        throw new ApplicationValidation(['Choose a valid PNG, JPG or WebP flyer up to 256 KB and 1024 × 1024 pixels.']);
    }

    public static function save(string $id, array $input, array $uploads = []): string
    {
        $text=static fn($key)=>is_string($input[$key]??null)?trim($input[$key]):'';
        $name=$text('name');$type=$text('type');$location=$text('location');$owner=$text('owner');$description=$text('description');
        $zone=new \DateTimeZone('America/Chicago');$parse=static fn($value)=>preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$value)?\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$zone):false;$start=$parse($text('startAt'));$end=$text('endAt')!==''?$parse($text('endAt')):null;
        $capacity=filter_var($input['capacity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($name===''||strlen($name)>160||$type===''||strlen($type)>80||$location===''||strlen($location)>200||strlen($owner)>120||strlen($description)>4000||!$capacity||!$start||$start->format('Y-m-d\TH:i')!==$text('startAt')||($end!==null&&(!$end||$end->format('Y-m-d\TH:i')!==$text('endAt')||$end<$start)))throw new ApplicationValidation(['Enter a name, event type, location, valid dates and a capacity of 1–100,000. End time must follow the start time.']);
        $email = $text('contactEmail');
        $phone = $text('contactPhone');
        if (array_key_exists('contactEmail', $input) && (!is_string($input['contactEmail'])
            || ($email !== '' && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))))) {
            throw new ApplicationValidation(['Enter a valid contact email address.']);
        }
        if (array_key_exists('contactPhone', $input) && (!is_string($input['contactPhone']) || ($phone !== ''
            && (strlen($phone) > 40 || !preg_match('/\A\+?[0-9(). -]+(?: *x[0-9]{1,8})?\z/i', $phone)
                || !preg_match('/\A[0-9]{7,15}(?:x[0-9]{1,8})?\z/i', preg_replace('/[+(). -]/', '', $phone)))))) {
            throw new ApplicationValidation(['Enter a valid contact phone number, including the country code if needed.']);
        }
        $newFlyer = self::uploadedFlyer($uploads['flyer'] ?? []);
        $prepare = static function (?array $existing, int $count) use ($id, $input, $text, $name, $type, $location, $owner, $description, $capacity, $start, $end, $email, $phone, $newFlyer): array {
            if ($id !== '' && !$existing) { throw new \RuntimeException('Event not found.', 404); }
            if (!is_string($input['revision'] ?? null) || !ctype_digit($input['revision']) || (int) $input['revision'] !== ($existing['revision'] ?? 0)) {
                throw new \RuntimeException('This event changed. Reload before saving.', 409);
            }
            if (!$existing && $count >= 1000) { throw new ApplicationValidation(['The event limit has been reached.']); }
            $actorId = StaffAuth::user()['id'] ?? null;
            $stamp = gmdate('c');
            return [
                'id' => $id ?: 'EVT-' . bin2hex(random_bytes(8)), 'name' => $name, 'type' => $type,
                'location' => $location, 'owner' => $owner, 'description' => $description, 'capacity' => $capacity,
                'contactEmail' => array_key_exists('contactEmail', $input) ? $email : ($existing['contactEmail'] ?? ''),
                'contactPhone' => array_key_exists('contactPhone', $input) ? $phone : ($existing['contactPhone'] ?? ''),
                'flyer' => $newFlyer ?? (($input['remove_flyer'] ?? '') === '1' ? '' : self::flyerSource($existing ?? [])),
                'startAt' => $text('startAt'), 'endAt' => $text('endAt'), 'date' => $start->format('M j, Y'),
                'month' => strtoupper($start->format('M')), 'day' => $start->format('j'),
                'time' => $start->format('g:i A') . ($end ? ' – ' . $end->format('g:i A') : ''),
                'registrations' => $existing['registrations'] ?? [], 'checked' => $existing['checked'] ?? [],
                'revision' => ($existing['revision'] ?? 0) + 1, 'createdAt' => $existing['createdAt'] ?? $stamp,
                'createdBy' => $existing['createdBy'] ?? $actorId, 'modifiedAt' => $stamp, 'modifiedBy' => $actorId,
            ];
        };
        $database = self::database();
        if ($database !== null) { return $database->save($id, $prepare); }
        $lock=@fopen(self::path().'.lock','c');if(!$lock)throw new \RuntimeException('Event storage is unavailable.',503);$temporary=false;
        try{
            if(!flock($lock,LOCK_EX))throw new \RuntimeException('Event storage is busy.',503);
            $events=self::fileRecords();
            $event=$prepare($id!==''?($events[$id]??null):null,count($events));
            $id=$event['id'];
            $events[$id]=$event;
            $temporary=tempnam(dirname(self::path()),'event-plans-');
            if(!$temporary||file_put_contents($temporary,json_encode(['format'=>1,'events'=>$events],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n")===false||!rename($temporary,self::path()))throw new \RuntimeException('Event could not be saved.',503);
            return $id;
        }finally{if(is_string($temporary)&&is_file($temporary))unlink($temporary);flock($lock,LOCK_UN);fclose($lock);}
    }
}
