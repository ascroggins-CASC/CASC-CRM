<?php
declare(strict_types=1);
namespace App\Modules\Workflows;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\Applications\FormMappings;
use App\Modules\Applications\DemoApplicantProfile;

/** Bounded declarative rules. No PHP, SQL, API transport or mail execution. */
final class WorkflowEngine
{
    public const EVENTS=['application_ready'=>'Application becomes ready for review','before_import'=>'Before Colleague import'];
    public const OPERATORS=['eq'=>'is','neq'=>'is not','in'=>'is one of','not_in'=>'is not one of','filled'=>'has an answer','empty'=>'has no answer','contains'=>'contains text','gt'=>'is greater than','gte'=>'is at least','lt'=>'is less than','lte'=>'is at most'];
    public const PROTECTED=['person.first_name','person.last_name','person.birth_date','person.email'];
    public static function fields(array $schema): array
    {
        $core=DemoApplicantProfile::coreFields(false,$schema);$schema=DemoApplicantProfile::withoutOptionalNameFields($schema);$fields=[];
        foreach(array_merge($core['head'],$schema['fields'],$core['tail']) as $field)if(!in_array($field['type'],['section','step'],true))$fields[$field['id']]=$field;
        return $fields;
    }
    public static function answers(array $record): array
    {
        return ['core_first_name'=>$record['first_name']??'','core_last_name'=>$record['last_name']??'','core_middle_name'=>$record['middle_name']??'','core_suffix'=>$record['suffix']??'','core_email'=>$record['email']??'']+($record['values']??[]);
    }
    public static function mapping(array $schema): array {return $schema['fieldMapping']??FormMappings::suggestions($schema,'admissions');}
    public static function targets(array $mapping): array
    {
        $available=FormMappings::destinations();$result=[];
        foreach($mapping['rows']??[] as $row)if(!empty($row['target']) && !in_array($row['target'],self::PROTECTED,true) && isset($available[$row['target']]))$result[$row['target']]=$available[$row['target']];
        return $result;
    }
    private static function text(mixed $value,int $limit,string $message,bool $required=true): string
    {
        if(!is_string($value)||strlen($value)>$limit||str_contains($value,"\0")||($required&&trim($value)===''))throw new ApplicationValidation([$message]);
        return trim($value);
    }
    public static function normalize(mixed $input,array $schema,?array $mapping=null,bool $publishing=false): array
    {
        if(!is_array($input))throw new ApplicationValidation(['Use a valid workflow definition.']);
        $name=self::text($input['name']??null,120,'Give the workflow a name.');
        $events=$input['events']??[];
        if(!is_array($events)||!array_is_list($events)||count($events)<1||count($events)>2||count(array_unique($events,SORT_REGULAR))!==count($events))throw new ApplicationValidation(['Choose when this workflow should run.']);
        foreach($events as $event)if(!is_string($event)||!isset(self::EVENTS[$event]))throw new ApplicationValidation(['Choose a supported workflow event.']);
        $fields=self::fields($schema);$targets=self::targets($mapping??self::mapping($schema));$nodes=0;$actions=0;
        $branches=$input['branches']??[];
        if(!is_array($branches)||!array_is_list($branches)||count($branches)>10)throw new ApplicationValidation(['Use at most 10 If / Else if branches.']);
        $normalized=[];
        foreach($branches as $branch){
            if(!is_array($branch))throw new ApplicationValidation(['Use a valid branch.']);
            $normalized[]=['name'=>self::text($branch['name']??'Condition',120,'Name each branch.'),'when'=>self::group($branch['when']??null,$fields,0,$nodes),'actions'=>self::actions($branch['actions']??[],$fields,$targets,$events,$actions)];
        }
        $otherwise=self::actions($input['otherwise']??[],$fields,$targets,$events,$actions);
        if($publishing && ($normalized===[]&&$otherwise===[] || $actions===0))throw new ApplicationValidation(['Add a condition and an action, or an Otherwise action, before publishing.']);
        return ['name'=>$name,'events'=>$events,'branches'=>$normalized,'otherwise'=>$otherwise];
    }
    private static function group(mixed $group,array $fields,int $depth,int &$nodes): array
    {
        if(!is_array($group)||$depth>3||!in_array($group['mode']??null,['all','any'],true)||!is_array($group['items']??null)||!array_is_list($group['items'])||count($group['items'])<1||count($group['items'])>10)throw new ApplicationValidation(['Use All / Any groups with 1–10 conditions, nested no more than three levels.']);
        $items=[];
        foreach($group['items'] as $condition){
            if(++$nodes>50)throw new ApplicationValidation(['Use at most 50 conditions per workflow.']);
            if(is_array($condition)&&isset($condition['mode'])){$items[]=self::group($condition,$fields,$depth+1,$nodes);continue;}
            if(!is_array($condition)||!is_string($condition['field']??null)||!isset($fields[$condition['field']])||!is_string($condition['operator']??null)||!isset(self::OPERATORS[$condition['operator']]))throw new ApplicationValidation(['A condition references a question or comparison that is no longer available.']);
            $field=$fields[$condition['field']];$operator=$condition['operator'];$value='';
            if(!in_array($operator,['filled','empty'],true)){
                $value=self::text($condition['value']??null,4000,'Enter a value for each condition.');
                $values=in_array($operator,['in','not_in'],true)?array_map('trim',explode(',',$value)):[$value];
                if(count($values)>100||in_array('', $values,true))throw new ApplicationValidation(['Use up to 100 nonempty choice codes separated by commas.']);
                if(in_array($field['type'],['select','radio','checkbox'],true)){
                    if(!in_array($operator,['eq','neq','in','not_in'],true))throw new ApplicationValidation(['Use choice comparisons for "'.$field['label'].'".']);
                    foreach($values as $code)if(!in_array($code,$field['type']==='checkbox'?['1','0']:($field['options']??[]),true))throw new ApplicationValidation(['"'.$field['label'].'": choose a valid answer code offered by this form.']);
                }
                if(in_array($operator,['gt','gte','lt','lte'],true) && !in_array($field['type'],['number','date'],true))throw new ApplicationValidation(['Greater/less comparisons require a Number or Date question.']);
                if($field['type']==='number'&&in_array($operator,['gt','gte','lt','lte'],true)&&(!is_numeric($value)||!is_finite((float)$value)))throw new ApplicationValidation(['Enter a valid number for the comparison.']);
                if($field['type']==='date'&&in_array($operator,['gt','gte','lt','lte','eq','neq'],true)&&((\DateTimeImmutable::createFromFormat('!Y-m-d',$value)?:null)?->format('Y-m-d')!==$value))throw new ApplicationValidation(['Use a real date in YYYY-MM-DD format.']);
            }
            $items[]=['field'=>$condition['field'],'operator'=>$operator,'value'=>$value];
        }
        return ['mode'=>$group['mode'],'items'=>$items];
    }
    private static function actions(mixed $input,array $fields,array $targets,array $events,int &$count): array
    {
        if(!is_array($input)||!array_is_list($input))throw new ApplicationValidation(['Use a valid action list.']);$actions=[];
        foreach($input as $action){
            if(++$count>30||!is_array($action))throw new ApplicationValidation(['Use at most 30 actions per workflow.']);
            $type=$action['type']??'';
            if($type==='set_colleague'){
                if(!in_array('before_import',$events,true)||!is_string($action['target']??null)||!isset($targets[$action['target']]))throw new ApplicationValidation(['For ERP mapping, select Before Colleague import and an available destination. Workflows protect applicant identity fields.']);
                $source=$action['source']??'constant';if(!in_array($source,['constant','answer'],true))throw new ApplicationValidation(['Choose a fixed value or a question answer.']);
                $value=self::text($action['value']??null,4000,'Enter the value or source question for the Colleague action.');
                if($source==='answer'&&!isset($fields[$value]))throw new ApplicationValidation(['Choose an existing source question.']);
                $actions[]=['type'=>$type,'target'=>$action['target'],'source'=>$source,'value'=>$value];
            }elseif($type==='require_item'){
                if(!in_array('application_ready',$events,true))throw new ApplicationValidation(['Select Application becomes ready for review so supplemental items can be tracked on the application.']);
                $actions[]=['type'=>$type,'title'=>self::text($action['title']??null,160,'Name the supplemental item.'),'instructions'=>self::text($action['instructions']??'',1000,'Keep supplemental instructions within 1,000 characters.',false)];
            }elseif($type==='email'){
                if(!in_array('application_ready',$events,true)||!in_array($action['recipient']??null,['applicant','staff'],true))throw new ApplicationValidation(['Select the application-ready event and an email recipient.']);
                $address=$action['recipient']==='staff'?self::text($action['address']??null,254,'Enter the staff email address.'):'';
                if($address!==''&&!filter_var($address,FILTER_VALIDATE_EMAIL))throw new ApplicationValidation(['Enter a valid staff email address.']);
                $subject=self::text($action['subject']??null,160,'Give the email a subject.');if(preg_match('/[\r\n]/',$subject))throw new ApplicationValidation(['Use a single-line email subject.']);
                $body=self::text($action['body']??null,4000,'Enter the email message.');
                preg_match_all('/\{\{([^{}]+)\}\}/',$subject."\n".$body,$matches);
                foreach($matches[1] as $key)if(!isset($fields[$key]))throw new ApplicationValidation(['Email placeholder "'.$key.'" is not a question in this form.']);
                $actions[]=['type'=>$type,'recipient'=>$action['recipient'],'address'=>$address,'subject'=>$subject,'body'=>$body];
            }else throw new ApplicationValidation(['Choose a supported workflow action.']);
        }
        return $actions;
    }
    public static function evaluate(array $definition,array $record,string $event,array $mapping,string $id='test',int $version=0): array
    {
        $definition=self::normalize($definition,$record['schema'],$mapping,true);
        $result=['valid'=>true,'errors'=>[],'trace'=>[],'colleagueValues'=>[],'requirements'=>[],'emails'=>[]];
        if(!in_array($event,$definition['events'],true))return $result;
        $values=self::answers($record);$fields=self::fields($record['schema']);
        $visibility=\App\Core\FormBranching::visibility($record['schema']['fields'],$values);
        $matched='Otherwise';$chosen=$definition['otherwise'];$branchKey='otherwise';
        foreach($definition['branches'] as $index=>$branch){
            $checks=[];$pass=self::matches($branch['when'],$values,$fields,$visibility,$checks);
            $result['trace'][]=['branch'=>$branch['name'],'matched'=>$pass,'conditions'=>$checks];
            if($pass){$matched=$branch['name'];$chosen=$branch['actions'];$branchKey=(string)$index;break;}
        }
        $result['matchedBranch']=$matched;
        foreach($chosen as $index=>$action){
            $key=hash('sha256',$id.':'.$version.':'.$branchKey.':'.$index);
            if($action['type']==='set_colleague' && $event==='before_import'){
                if($action['source']==='answer' && isset($visibility[$action['value']])&&!$visibility[$action['value']])throw new ApplicationValidation(['A workflow tried to use an answer from a hidden follow-up question.']);
                $value=$action['source']==='answer'?($values[$action['value']]??''):$action['value'];
                if($value==='')throw new ApplicationValidation(['A workflow produced an empty value for '.$action['target'].'.']);
                if(isset($result['colleagueValues'][$action['target']])&&$result['colleagueValues'][$action['target']]!==$value)throw new ApplicationValidation(['This workflow sets different values for the same Colleague field.']);
                $result['colleagueValues'][$action['target']]=$value;
            }elseif($action['type']==='require_item')$result['requirements'][$key]=['title'=>$action['title'],'instructions'=>$action['instructions'],'received'=>false,'workflow'=>$definition['name']];
            elseif($action['type']==='email' && $event==='application_ready'){
                $to=$action['recipient']==='applicant'?($record['email']??''):$action['address'];
                if(!filter_var($to,FILTER_VALIDATE_EMAIL))throw new ApplicationValidation(['The workflow email recipient is missing or invalid.']);
                $render=static fn($text)=>preg_replace_callback('/\{\{([^{}]+)\}\}/',static fn($match)=>$values[$match[1]]??'',$text);
                $result['emails'][$key]=['to'=>$to,'subject'=>str_replace(["\r","\n"],' ',$render($action['subject'])),'body'=>$render($action['body']),'status'=>'Draft — delivery not connected','workflow'=>$definition['name']];
            }
        }
        return $result;
    }
    private static function matches(array $group,array $values,array $fields,array $visibility,array &$trace): bool
    {
        $results=[];
        foreach($group['items'] as $condition){
            if(isset($condition['mode'])){$results[]=self::matches($condition,$values,$fields,$visibility,$trace);continue;}
            $id=$condition['field'];$value=$values[$id]??'';
            if(!is_string($value))throw new ApplicationValidation(['Workflow answers must be text values.']);
            if($fields[$id]['type']==='checkbox'&&$value==='')$value='0';
            $expected=$condition['value'];$operator=$condition['operator'];
            $visible=$visibility[$id]??true;
            if($visible&&$value!==''&&in_array($operator,['gt','gte','lt','lte'],true)){
                if($fields[$id]['type']==='number'&&(!is_numeric($value)||!is_finite((float)$value)))throw new ApplicationValidation(['"'.$fields[$id]['label'].'": enter a valid number before testing this rule.']);
                if($fields[$id]['type']==='date'&&((\DateTimeImmutable::createFromFormat('!Y-m-d',$value)?:null)?->format('Y-m-d')!==$value))throw new ApplicationValidation(['"'.$fields[$id]['label'].'": enter a real date in YYYY-MM-DD format.']);
            }
            $comparison=$fields[$id]['type']==='number'&&is_numeric($value)&&is_numeric($expected)?((float)$value<=>(float)$expected):strcmp($value,$expected);
            $match=$visible && match($operator){
                'eq'=>$value!==''&&$value===$expected,'neq'=>$value!==''&&$value!==$expected,
                'in'=>$value!==''&&in_array($value,array_map('trim',explode(',',$expected)),true),'not_in'=>$value!==''&&!in_array($value,array_map('trim',explode(',',$expected)),true),
                'filled'=>$value!=='','empty'=>$value==='', 'contains'=>$value!==''&&stripos($value,$expected)!==false,
                'gt'=>$value!==''&&$comparison>0,'gte'=>$value!==''&&$comparison>=0,'lt'=>$value!==''&&$comparison<0,'lte'=>$value!==''&&$comparison<=0,default=>false};
            $trace[]=['question'=>$fields[$id]['label'],'operator'=>self::OPERATORS[$operator],'matched'=>$match,'visible'=>$visible];$results[]=$match;
        }
        return $group['mode']==='all'?!in_array(false,$results,true):in_array(true,$results,true);
    }
}
