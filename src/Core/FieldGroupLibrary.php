<?php
declare(strict_types=1);
namespace App\Core;
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\ValidationLists\DemoValidationLists as Lists;

require_once __DIR__ . '/SampleData.php';

/** Immutable group versions; updating a library entry never rewrites a consuming form. */
final class FieldGroupLibrary
{
    public const MAX_FIELDS=50;
    private static ?array $cache=null;
    private static string $cachePath='';
    private static function actor(): string { return class_exists(StaffAuth::class)?(StaffAuth::user()['id']??'local-preview'):'local-preview'; }
    public static function path(): string { return (getenv('CRM_STAFF_STORE')?dirname(getenv('CRM_STAFF_STORE')):dirname(__DIR__,2).'/storage').'/field-groups.json'; }
    public static function all(): array
    {
        $path=self::path();if(self::$cache!==null && self::$cachePath===$path)return self::$cache;
        if(!is_file($path))$groups=[];
        else {
            try {if(filesize($path)>20000000)throw new \RuntimeException();$data=json_decode((string)file_get_contents($path),true,40,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \RuntimeException('Field group library is unavailable.',503);}
            if(($data['format']??null)!==1 || !is_array($data['groups']??null))throw new \RuntimeException('Field group library is invalid.',503);
            $groups=$data['groups'];
            foreach ($groups as $id => &$group) {
                if (($group['id'] ?? null) !== $id || !is_int($group['revision'] ?? null) || !is_array($group['versions'] ?? null)
                    || !is_bool($group['archived'] ?? null) || !isset($group['versions'][$group['revision']])) {
                    throw new \RuntimeException('Field group library is invalid.', 503);
                }
                // Earlier versions could include a resolved copy of every linked list.
                foreach ($group['versions'] as &$version) {
                    if (!is_array($version['fields'] ?? null)) {
                        throw new \RuntimeException('Field group library is invalid.', 503);
                    }
                    $version = Lists::definitionSchema($version);
                }
                unset($version);
            }
            unset($group);
        }
        self::$cachePath=$path;return self::$cache=$groups;
    }
    public static function reset(): void { self::$cache=null; }
    private static function starter(string $id): array
    {
        $group=FormFieldGroups::definitions()[$id]??throw new \RuntimeException('Field group not found.',404);
        $catalog=FormFieldGroups::catalog(Lists::all(),true,false)[$id];$fields=[];
        foreach($catalog['fields'] as $item){$field=$item;$field['id']=$item['slot'];foreach(['slot','legacyId','crm','target','allowedTypes'] as $extra)unset($field[$extra]);$fields[]=$field;}
        return ['name'=>$group['label'],'description'=>$group['description'],'firstStep'=>'Group questions','fields'=>$fields,'bindings'=>$group['slots'],'revision'=>1];
    }
    public static function get(string $id): array
    {
        $saved = self::all()[$id] ?? null;
        if ($saved !== null) { return $saved; }
        return ['id'=>$id,'revision'=>1,'archived'=>false,'versions'=>[1=>self::starter($id)]];
    }
    public static function schema(string $id): array { $group=self::get($id);return $group['versions'][$group['revision']]; }
    public static function definition(string $id,int $version): ?array
    {
        $group=self::all()[$id]??null;$snapshot=$group['versions'][$version]??null;
        return $snapshot ? ['label'=>$snapshot['name'],'description'=>$snapshot['description'],'slots'=>$snapshot['bindings'],'version'=>$version] : null;
    }
    public static function listing(): array
    {
        $result=[];
        $starters = array_keys(FormFieldGroups::definitions());
        foreach (array_unique(array_merge($starters, array_keys(self::all()))) as $id) { $result[$id] = self::get($id); }
        return $result;
    }
    private static function mutate(callable $operation): mixed
    {
        $path=self::path();$lock=fopen($path.'.lock','c');if(!$lock)throw new \RuntimeException('Field group library cannot be saved.',503);
        $tmp=false;
        try {
            if(!flock($lock,LOCK_EX))throw new \RuntimeException('Field group library is busy.',503);
            self::reset();$groups=self::all();$result=$operation($groups);
            $encoded=json_encode(['format'=>1,'groups'=>$groups],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
            if(strlen($encoded)>20000000)throw new ApplicationValidation(['The field group library has reached its storage limit. Existing versions were preserved.']);
            $tmp=tempnam(dirname($path),'field-groups-');
            if(!$tmp||file_put_contents($tmp,$encoded,LOCK_EX)===false||!rename($tmp,$path))throw new \RuntimeException('Field group library could not be saved.',503);
            self::reset();return $result;
        }finally {if(is_string($tmp)&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function create(string $name,string $duplicate=''): string
    {
        $name=trim($name);if($name===''||strlen($name)>120)throw new ApplicationValidation(['Give the group a name of 120 characters or fewer.']);
        return self::mutate(static function(array &$groups)use($name,$duplicate):string {
            if(count($groups)>=100)throw new ApplicationValidation(['The library is limited to 100 managed groups.']);
            $snapshot=$duplicate!==''?self::schema($duplicate):['name'=>$name,'description'=>'','firstStep'=>'Group questions','fields'=>[],'bindings'=>[]];
            $snapshot['name']=$name;$snapshot['revision']=1;
            $id='library_'.bin2hex(random_bytes(10));
            foreach($snapshot['bindings'] as $slot=>&$binding)if(empty($binding['target'])&&str_starts_with($binding['crm'],'custom.'))$binding['crm']='custom.'.$id.'_'.$slot;unset($binding);
            // A duplicate gets its own custom bindings, except for deliberately reused standard slots.
            $groups[$id]=['id'=>$id,'revision'=>1,'archived'=>false,'versions'=>[1=>$snapshot],'createdAt'=>gmdate('c'),'createdBy'=>self::actor()];return $id;
        });
    }
    public static function save(string $id,mixed $input,int $revision): array
    {
        if(!is_array($input)||isset($input['fieldMapping'])||!is_array($input['fields']??null)||!array_is_list($input['fields'])||count($input['fields'])>self::MAX_FIELDS)throw new ApplicationValidation(['A field group supports at most 50 questions and headings.']);
        foreach($input['fields']??[] as $field)if(($field['type']??'')==='step')throw new ApplicationValidation(['Use headings within field groups. Form steps belong to the containing form.']);
        $schema=Apps::validateSchema($input);
        return self::mutate(static function(array &$groups)use($id,$schema,$revision):array {
            $group=self::get($id);if($group['revision']!==$revision)throw new \RuntimeException('This field group changed. Reload before saving.',409);
            if($revision>=100)throw new ApplicationValidation(['This group has reached 100 versions. Duplicate it to continue.']);
            $previous=$group['versions'][$revision];$bindings=[];
            Lists::assertNewReferencesAllowed($schema,$previous);
            foreach($schema['fields'] as &$field) {
                $slot=$field['id'];$old=$previous['bindings'][$slot]??null;$inherited=FormFieldGroups::slot($field);
                $binding=$old??$inherited??['crm'=>'custom.'.$id.'_'.$slot,'target'=>'','legacyId'=>'','type'=>$field['type']];
                if (!empty($binding['target']) && !in_array($field['type'], FormFieldGroups::allowedTypes($binding), true)) {
                    throw new ApplicationValidation(['Keep a supported question type for ' . $field['label'] . ', or add a custom question.']);
                }
                if(isset($binding['reference'],$field['listId'])) {
                    if (!FormFieldGroups::acceptsList($binding['reference'], Lists::get($field['listId']))) {
                        throw new ApplicationValidation(['Choose a custom list or an API list matching this standard field.']);
                    }
                }
                $binding['label']=$field['label'];$binding['type']=$field['type'];$bindings[$slot]=$binding;unset($field['fieldTemplate']);
            }unset($field);
            $schema = Lists::definitionSchema($schema);
            $schema['bindings']=$bindings;$schema['revision']=$revision+1;
            $group['versions'][$revision+1]=$schema;$group['revision']=$revision+1;$group['modifiedAt']=gmdate('c');$group['modifiedBy']=self::actor();$groups[$id]=$group;return $schema;
        });
    }
    public static function archive(string $id,int $revision,bool $archived): void
    {
        self::mutate(static function(array &$groups)use($id,$revision,$archived):void {
            $group=self::get($id);if($group['revision']!==$revision)throw new \RuntimeException('The field group changed. Reload before archiving.',409);
            // Archive changes library availability, not the immutable content version.
            $group['archived']=$archived;$groups[$id]=$group;
        });
    }
    public static function catalog(): array
    {
        $out=[];
        foreach(self::all() as $id=>$group) {
            if($group['archived']||$group['versions'][$group['revision']]['fields']===[]){$out[$id]=null;continue;}
            $schema=$group['versions'][$group['revision']];$fields=[];
            foreach($schema['fields'] as $field) {
                $slot=$schema['bindings'][$field['id']];
                $field+=['slot'=>$field['id'],'crm'=>$slot['crm'],'target'=>$slot['target'],'legacyId'=>$slot['legacyId']??'','allowedTypes'=>FormFieldGroups::allowedTypes($slot)];
                $fields[]=$field;
            }
            $out[$id]=['label'=>$schema['name'],'description'=>$schema['description'],'version'=>$group['revision'],'fields'=>$fields];
        }
        return $out;
    }
}
