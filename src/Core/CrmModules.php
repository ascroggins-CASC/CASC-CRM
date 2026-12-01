<?php
declare(strict_types=1);
namespace App\Core;

/** Global module availability supplements role permissions; it never grants them. */
final class CrmModules
{
    public const CATALOG = [
        'admissions'=>['label'=>'Admissions','default'=>true,'description'=>'Applications, form configuration and Admissions records.'],
        'recruitment'=>['label'=>'Recruitment','default'=>true,'description'=>'Prospects, inquiries, events and recruitment forms.'],
        'scholarships'=>['label'=>'Scholarships','default'=>true,'description'=>'Scholarship workspace and award review.'],
        'employment'=>['label'=>'Employment Outcomes','default'=>false,'description'=>'Employment outcomes and career services foundation. Workflows and database connections are not active yet.'],
    ];
    public static function path(): string { return (getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__,2).'/storage').'/crm-modules.json'; }
    public static function current(): array
    {
        $defaults=array_map(static fn($module)=>$module['default'],self::CATALOG);
        if (!is_file(self::path())) { return $defaults; }
        try { $data=json_decode((string)file_get_contents(self::path()),true,16,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('CRM module configuration is unavailable.',503); }
        if (!is_array($data['enabled'] ?? null)) { throw new \RuntimeException('CRM module configuration is unavailable.',503); }
        foreach ($defaults as $key=>$value) {
            if (!is_bool($data['enabled'][$key] ?? null)) { throw new \RuntimeException('CRM module configuration is unavailable.',503); }
        }
        return array_intersect_key($data['enabled'],$defaults);
    }
    public static function enabled(string $module): bool { return self::current()[$module] ?? false; }
    public static function revision(): string { return is_file(self::path()) ? (string)hash_file('sha256',self::path()) : 'new'; }
    public static function forPage(string $page): ?string
    {
        return match ($page) {
            'admissions-workflows','admissions-workflow','admissions','applications','application-edit','application-start','application-form','application-forms','application-form-preview','application-import'=>'admissions',
            'recruiting','recruiting-events','event','event-edit','prospects','prospect','inquiry','inquiry-start','inquiry-new','recruitment-form','recruitment-forms','recruitment-form-preview','prospect-link-preview'=>'recruitment',
            'scholarships','scholarship-forms','scholarship-form','scholarship-form-preview'=>'scholarships',
            'employment','employment-students','employment-records','employment-surveys','employment-reporting','employment-config','employment-forms','employment-form','employment-form-preview'=>'employment',
            default=>null,
        };
    }
    public static function save(array $input): void
    {
        $selected=$input['enabled'] ?? [];
        if (!is_array($selected) || !array_is_list($selected) || count($selected)>count(self::CATALOG)) { throw new \RuntimeException('Choose registered CRM modules.',422); }
        foreach($selected as $module) { if(!is_string($module) || !isset(self::CATALOG[$module])) { throw new \RuntimeException('Choose registered CRM modules.',422); } }
        $lock=fopen(self::path().'.lock','c');
        if (!$lock) { throw new \RuntimeException('CRM configuration could not be saved.',503); }
        $temporary=false;
        try {
            if (!flock($lock,LOCK_EX)) { throw new \RuntimeException('CRM configuration is busy.',503); }
            if (!is_string($input['module_revision'] ?? null) || !hash_equals(self::revision(),$input['module_revision'])) { throw new \RuntimeException('CRM configuration changed. Reload before saving.',409); }
            $enabled=[]; foreach (self::CATALOG as $key=>$module) { $enabled[$key]=in_array($key,$selected,true); }
            $actor=StaffAuth::user();
            $data=['enabled'=>$enabled,'modifiedAt'=>gmdate('c'),'modifiedBy'=>$actor['id'] ?? null];
            $temporary=tempnam(dirname(self::path()),'crm-modules-');
            if (!$temporary || file_put_contents($temporary,json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n")===false || !rename($temporary,self::path())) { throw new \RuntimeException('CRM configuration could not be saved.',503); }
        } finally { if (is_string($temporary) && is_file($temporary)) { unlink($temporary); } flock($lock,LOCK_UN); fclose($lock); }
    }
}
