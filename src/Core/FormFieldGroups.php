<?php
declare(strict_types=1);
namespace App\Core;
require_once __DIR__.'/FieldGroupLibrary.php';

/** Versioned templates expand to ordinary questions; bindings come from this allowlist. */
final class FormFieldGroups
{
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
                if($slot==='country')$slots[$slot]['reference']=['resource'=>'countries'];
            }
            $groups[$key]=['label'=>$label,'description'=>'Street, apartment, city, state, postal code and country.','slots'=>$slots];
        }
        $slots=[];
        foreach(['first_name'=>['First name','text'],'last_name'=>['Last name','text'],'phone'=>['Phone','tel']] as $slot=>[$label,$type])$slots[$slot]=['label'=>$label,'type'=>$type,'crm'=>'emergency.'.$slot,'target'=>'emergency.'.$slot,'legacyId'=>'emergency_'.$slot];
        $groups['emergency-contact']=['label'=>'Emergency contact','description'=>'Contact name and phone number, stored separately from the applicant.','slots'=>$slots];
        foreach(['high_school'=>'High school attendance','college'=>'Previous college attendance'] as $kind=>$label) {
            $slots=['institution'=>['label'=>$kind==='high_school'?'High school':'Previous college','type'=>'text','crm'=>'education.'.$kind.'.institution','target'=>'education.'.$kind.'.institution','legacyId'=>$kind==='high_school'?'high_school':'college_history','reference'=>['resource'=>'educational-institutions','activeValue'=>$kind==='high_school'?'secondarySchool':'postSecondarySchool']]];
            foreach(['start_month'=>['Attended from: month','number'],'start_year'=>['Attended from: year','number'],'end_month'=>['Attended through: month','number'],'end_year'=>['Attended through: year','number'],'gpa'=>['Unweighted GPA','number']] as $slot=>[$title,$type]) {
                $legacy=$kind==='high_school'?(['start_month'=>'high_school_from_month','start_year'=>'high_school_from_year','end_month'=>'high_school_graduation_month','end_year'=>'high_school_graduation_year','gpa'=>'high_school_gpa'][$slot]):'college_'.$slot;
                $slots[$slot]=['label'=>$title,'type'=>$type,'crm'=>'education.'.$kind.'.'.$slot,'target'=>'education.'.$kind.'.'.$slot,'legacyId'=>$legacy];
            }
            $groups[str_replace('_','-',$kind).'-attendance']=['label'=>$label,'description'=>'Institution, attendance month/year and GPA. Missing days are never invented.','slots'=>$slots];
        }
        return $groups;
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
            if($slot)$out[$template['group'].'@'.$template['version']][$template['slot']]=['allowedTypes'=>isset($slot['reference'])?['text','select']:[$slot['type']],'label'=>$slot['label']];
        }return $out;
    }
    public static function normalize(mixed $template,array $field): array
    {
        $bad=static function():never{throw new \App\Modules\Applications\ApplicationValidation(['Choose a valid field group and keep its original field type.']);};
        if(!is_array($template)||array_diff(array_keys($template),['group','slot','instance','version'])||!is_int($template['version']??null)||$template['version']<1||$template['version']>100||!is_string($template['group']??null)||!is_string($template['slot']??null)||!is_string($template['instance']??null)||!preg_match('/^group_[a-f0-9]{12,40}$/D',$template['instance']))$bad();
        $definition=self::definition($template['group'],$template['version'])['slots'][$template['slot']]??null;
        if(!$definition)$bad();
        $allowed=isset($definition['reference'])?['text','select']:[$definition['type']];
        if(!in_array($field['type'],$allowed,true))$bad();
        if(isset($field['listId'],$definition['reference'])) {
            $list=\App\Modules\ValidationLists\DemoValidationLists::get($field['listId']);
            if(($list['resource']??'')!==$definition['reference']['resource']||($list['source']??'')!=='api'||($list['connection']??'ethos-default')!=='ethos-default')$bad();
            if(isset($definition['reference']['activeValue'])&&($list['mapping']['activeValue']??'')!==$definition['reference']['activeValue'])$bad();
        }
        return ['group'=>$template['group'],'slot'=>$template['slot'],'instance'=>$template['instance'],'version'=>$template['version']];
    }
    public static function catalog(array $lists,bool $includeDisabled=false,bool $library=true): array
    {
        if(!$includeDisabled&&!self::enabled())return [];
        $result=[];
        $definitions = !$library || SampleData::includesExamples() ? self::definitions() : [];
        foreach ($definitions as $key => $definition) {
            $fields=[];
            foreach($definition['slots'] as $slot=>$item) {
                $field=['slot'=>$slot,'legacyId'=>$item['legacyId'],'crm'=>$item['crm'],'target'=>$item['target'],'allowedTypes'=>isset($item['reference'])?['text','select']:[$item['type']],'id'=>'','type'=>$item['type'],'label'=>$item['label'],'help'=>'','required'=>false,'options'=>[],'width'=>'half'];
                if(isset($item['reference'])) {
                    $matches=array_values(array_filter($lists,static fn($list)=>($list['source']??'')==='api'&&($list['connection']??'ethos-default')==='ethos-default'&&($list['resource']??'')===$item['reference']['resource']&&(!isset($item['reference']['activeValue'])||($list['mapping']['activeValue']??'')===$item['reference']['activeValue'])));
                    if(count($matches)===1 && (!empty($matches[0]['items'])||empty($matches[0]['syncedAt']))) {$field['type']='select';$field['listId']=$matches[0]['id'];}
                    else $field['help']='Choose the shared '.$item['reference']['resource'].' list to enable its Colleague reference mapping.';
                }
                if(str_ends_with($slot,'month'))$field['help']='Enter the month number, 1 through 12.';
                $fields[]=$field;
            }
            $result[$key]=['label'=>$definition['label'],'description'=>$definition['description'],'fields'=>$fields];
        }
        if($library)foreach(FieldGroupLibrary::catalog() as $id=>$group){if($group===null)unset($result[$id]);else $result[$id]=$group;}
        return $result;
    }
}
