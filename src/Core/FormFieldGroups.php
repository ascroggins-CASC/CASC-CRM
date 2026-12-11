<?php
declare(strict_types=1);
namespace App\Core;
require_once __DIR__.'/FieldGroupLibrary.php';

/** Versioned templates expand to ordinary questions; bindings come from this allowlist. */
final class FormFieldGroups
{
    public const TERMS_LIST_ID = 'delivered_terms';
    public const MONTHS_LIST_ID = 'delivered_months';
    public const ADDRESS_GROUPS = ['permanent-address'=>'Permanent address', 'mailing-address'=>'Mailing address', 'guardian-address'=>'Parent / guardian address'];

    public static function enabled(): bool { return (require dirname(__DIR__,2).'/config/field-groups.php')===true; }
    public static function definitions(): array
    {
        $groups=[];
        foreach(self::ADDRESS_GROUPS as $key=>$label) {
            $kind=explode('-',$key,2)[0];
            $slots=[];
            foreach(['street'=>['Street address','text'],'line2'=>['Apartment / suite / PO box','text'],'city'=>['City','text'],'state'=>['State / province','text'],'postal'=>['ZIP / postal code','text'],'country'=>['Country','text']] as $slot=>[$title,$type]) {
                $binding=$kind==='guardian'?'guardian.address.'.$slot:'address.'.$kind.'.'.$slot;
                $slots[$slot]=['label'=>$title,'type'=>$type,'crm'=>$binding,'target'=>$binding,'legacyId'=>$kind.'_'.$slot];
                if($slot==='country')$slots[$slot]['reference']=['resource'=>'countries','starterList'=>'delivered_countries'];
            }
            $groups[$key]=['label'=>$label,'description'=>'Street, apartment, city, state, postal code and country.','slots'=>$slots];
        }
        $slots=[];
        foreach(['first_name'=>['First name','text'],'last_name'=>['Last name','text'],'phone'=>['Phone','tel']] as $slot=>[$label,$type])$slots[$slot]=['label'=>$label,'type'=>$type,'crm'=>'emergency.'.$slot,'target'=>'emergency.'.$slot,'legacyId'=>'emergency_'.$slot];
        $groups['emergency-contact']=['label'=>'Emergency contact','description'=>'Contact name and phone number, stored separately from the applicant.','slots'=>$slots];
        foreach(['high_school'=>'High school attendance','college'=>'Previous college attendance'] as $kind=>$label) {
            $slots=['institution'=>['label'=>$kind==='high_school'?'High school':'Previous college','type'=>'text','crm'=>'education.'.$kind.'.institution','target'=>'education.'.$kind.'.institution','legacyId'=>$kind==='high_school'?'high_school':'college_history','width'=>'full','reference'=>['resource'=>'educational-institutions','starterList'=>'delivered_'.$kind.'s','activeValue'=>$kind==='high_school'?'secondarySchool':'postSecondarySchool']]];
            foreach(['start_month'=>['Attended from: month','number'],'start_year'=>['Attended from: year','number'],'end_month'=>['Attended through: month','number'],'end_year'=>['Attended through: year','number'],'gpa'=>['Unweighted GPA','number']] as $slot=>[$title,$type]) {
                $legacy=$kind==='high_school'?(['start_month'=>'high_school_from_month','start_year'=>'high_school_from_year','end_month'=>'high_school_graduation_month','end_year'=>'high_school_graduation_year','gpa'=>'high_school_gpa'][$slot]):'college_'.$slot;
                $slots[$slot]=['label'=>$title,'type'=>$type,'crm'=>'education.'.$kind.'.'.$slot,'target'=>'education.'.$kind.'.'.$slot,'legacyId'=>$legacy];
            }
            $groups[str_replace('_','-',$kind).'-attendance']=['label'=>$label,'description'=>'Institution, attendance month/year and GPA. Missing days are never invented.','slots'=>$slots];
        }
        return $groups;
    }
    public static function starterLists(): array
    {
        $lists = [];
        foreach ([
            'delivered_countries' => 'Countries',
            'delivered_high_schools' => 'High schools',
            'delivered_colleges' => 'Colleges',
        ] as $id => $name) {
            $lists[$id] = ['id' => $id, 'name' => $name, 'description' => '', 'source' => 'local',
                'resource' => '', 'revision' => 1, 'items' => []];
        }
        $lists[self::TERMS_LIST_ID] = [
            'id' => self::TERMS_LIST_ID, 'name' => 'Terms', 'description' => '', 'source' => 'local',
            'resource' => '', 'revision' => 1, 'items' => [], 'kind' => 'academic_terms',
        ];
        return $lists;
    }

    public static function monthsList(): array
    {
        $months = ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'];
        $items = [];
        foreach ($months as $index => $label) {
            $items[] = ['code' => sprintf('%02d', $index + 1), 'label' => $label, 'description' => '', 'active' => true];
        }
        return ['id' => self::MONTHS_LIST_ID, 'name' => 'Months', 'builtIn' => true,
            'description' => '', 'source' => 'local', 'resource' => '', 'revision' => 1, 'items' => $items];
    }

    public static function acceptsList(array $reference, ?array $list): bool
    {
        if (($list['source'] ?? '') === 'local') { return true; }
        return ($list['source'] ?? '') === 'api' && ($list['resource'] ?? '') === $reference['resource']
            && (!isset($reference['activeValue']) || ($list['mapping']['activeValue'] ?? '') === $reference['activeValue']);
    }

    public static function allowedTypes(array $slot): array
    {
        if (isset($slot['reference'])) { return ['text', 'select']; }
        // Use the stable target so previously saved month bindings get the same choices.
        return match ($slot['target'] ?? '') {
            'education.high_school.start_month', 'education.high_school.end_month',
            'education.college.start_month', 'education.college.end_month' => ['number', 'select'],
            default => [$slot['type']],
        };
    }

    public static function slot(array $field): ?array
    {
        $template=$field['fieldTemplate']??null;
        if(!is_array($template))return null;
        $definition=self::definition($template['group']??'',(int)($template['version']??1));
        return $definition['slots'][$template['slot']??'']??null;
    }
    private static function definition(string $id,int $version): ?array { return $version===1 && isset(self::definitions()[$id])?self::definitions()[$id]:FieldGroupLibrary::definition($id,$version); }
    public static function fieldDefinitions(array $fields): array
    {
        $out=[];foreach($fields as $field)if(isset($field['fieldTemplate'])) {
            $template=$field['fieldTemplate'];$slot=self::slot($field);
            if($slot)$out[$template['group'].'@'.$template['version']][$template['slot']]=['allowedTypes'=>self::allowedTypes($slot),'label'=>$slot['label']];
        }return $out;
    }
    public static function normalize(mixed $template,array $field): array
    {
        $bad=static function():never{throw new \App\Modules\Applications\ApplicationValidation(['Choose a valid field group and keep its original field type.']);};
        if(!is_array($template)||array_diff(array_keys($template),['group','slot','instance','version'])||!is_int($template['version']??null)||$template['version']<1||$template['version']>100||!is_string($template['group']??null)||!is_string($template['slot']??null)||!is_string($template['instance']??null)||!preg_match('/^group_[a-f0-9]{12,40}$/D',$template['instance']))$bad();
        $definition=self::definition($template['group'],$template['version'])['slots'][$template['slot']]??null;
        if(!$definition)$bad();
        if (!in_array($field['type'], self::allowedTypes($definition), true)) { $bad(); }
        if(isset($field['listId'],$definition['reference'])) {
            $list=\App\Modules\ValidationLists\DemoValidationLists::get($field['listId']);
            if (!self::acceptsList($definition['reference'], $list)) { $bad(); }
        }
        return ['group'=>$template['group'],'slot'=>$template['slot'],'instance'=>$template['instance'],'version'=>$template['version']];
    }
    public static function catalog(array $lists,bool $includeDisabled=false,bool $library=true): array
    {
        if(!$includeDisabled&&!self::enabled())return [];
        $result=[];
        $listsById = array_column($lists, null, 'id');
        foreach (self::definitions() as $key => $definition) {
            $fields=[];
            foreach($definition['slots'] as $slot=>$item) {
                $field=['slot'=>$slot,'legacyId'=>$item['legacyId'],'crm'=>$item['crm'],'target'=>$item['target'],'allowedTypes'=>self::allowedTypes($item),'id'=>'','type'=>$item['type'],'label'=>$item['label'],'help'=>'','required'=>false,'options'=>[],'width'=>$item['width']??'half'];
                if(isset($item['reference'])) {
                    $reference = $item['reference'];
                    $usable = static fn (array $list): bool => empty($list['disabled'])
                        && self::acceptsList($reference, $list)
                        && \App\Modules\ValidationLists\DemoValidationLists::choicesForField($list, []) !== [];
                    $preferred = $listsById[$reference['starterList']] ?? [];
                    if ($usable($preferred)) {
                        $matched = $preferred;
                    } else {
                        $matches = array_values(array_filter($lists, static fn (array $list): bool => ($list['source'] ?? '') === 'api' && $usable($list)));
                        $matched = count($matches) === 1 ? $matches[0] : null;
                    }
                    if ($matched !== null) {
                        $field['type'] = 'select';
                        $field['listId'] = $matched['id'];
                    }
                }
                if (str_ends_with($slot, '_month')) {
                    $field['type'] = 'select';
                    $field['listId'] = self::MONTHS_LIST_ID;
                    $field['choiceOrder'] = 'code';
                }
                $fields[]=$field;
            }
            $result[$key]=['label'=>$definition['label'],'description'=>$definition['description'],'fields'=>$fields];
        }
        if($library)foreach(FieldGroupLibrary::catalog() as $id=>$group){if($group===null)unset($result[$id]);else $result[$id]=$group;}
        return $result;
    }
}
