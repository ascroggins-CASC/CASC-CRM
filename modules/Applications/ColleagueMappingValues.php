<?php
declare(strict_types=1);
namespace App\Modules\Applications;
use App\Modules\ValidationLists\DemoValidationLists as Lists;

final class ColleagueMappingValues
{
    public static function convert(array $target,string $value,array $field,array $row): array
    {
        switch($target['conversion']) {
            case 'country':
                $list=Lists::get($row['referenceList']??$field['listId']??'');
                if(!$list || ($list['resource']??'')!=='countries' || ($list['connection']??'ethos-default')!=='ethos-default' || empty($list['syncedAt']))return [null,'link this question to an imported Countries validation list using the default Colleague connection. Choose it under Value translations > Reference choices.'];
                foreach($list['items'] as $choice)if($choice['code']===$value && $choice['active'] && Lists::eligible($choice) && preg_match('/^[A-Z]{3}$/D',$value))return [$value,''];
                return [null,'use an active, three-letter country code from the selected validation list, such as USA.'];
            case 'race':
                if(in_array(strtolower($value),['0','no','false'],true))return [null,''];
                if(!in_array(strtolower($value),['1','yes','true'],true))return [null,'use a checked or unchecked race checkbox.'];
                return [['reporting'=>[['country'=>['code'=>'USA','racialCategory'=>$target['category']]]]],''];
            case 'ethnicity':
                $category=['hispanic/latino'=>'hispanic','non-hispanic/latino'=>'nonHispanic','hispanic'=>'hispanic','nonhispanic'=>'nonHispanic'][strtolower($value)]??null;
                return $category ? [['code'=>'USA','ethnicCategory'=>$category],''] : [null,'translate the answer to hispanic or nonHispanic.'];
            case 'year': case 'month':
                $range=$target['conversion']==='year'?[1800,2200]:[1,12];
                if(!ctype_digit($value)||(int)$value<$range[0]||(int)$value>$range[1])return [null,'enter a valid '.$target['conversion'].'.'];
                return [(int)$value,''];
            case 'decimal':
                if(!preg_match('/^\d{1,5}(?:\.\d{1,4})?$/D',$value))return [null,'enter a nonnegative numeric value.'];
                $number=(float)$value;
                if(str_contains($target['label'],'GPA') && $number>5)return [null,'GPA must be between 0 and 5.'];
                if(str_starts_with($target['label'],'ACT') && ($number<1||$number>36))return [null,'ACT composite must be between 1 and 36.'];
                if(str_starts_with($target['label'],'SAT') && ($number<400||$number>1600))return [null,'SAT total must be between 400 and 1600.'];
                return [$number,''];
            case 'load': return in_array($value,['fullTime','partTime'],true)?[$value,'']:[null,'translate the answer to fullTime or partTime.'];
            case 'veteran': return in_array($value,['nonVeteran','activeDuty','protectedVeteran','nonProtectedVeteran'],true)?[$value,'']:[null,'translate to a reviewed veteran status; Yes alone cannot identify a status.'];
            default:return [$value,''];
        }
    }

    public static function finalize(array &$payloads,array &$report): void
    {
        if(isset($payloads['persons']['names'])) {
            foreach($payloads['persons']['names'] as $i=>&$name) {
                if($i===0 && array_filter($name,static fn($v)=>$v!=='' )!==[])$name['type']=['category'=>'legal'];
                if(empty($name['fullName']))$name['fullName']=trim(implode(' ',array_filter([$name['firstName']??'',$name['middleName']??'',$name['lastName']??'',$name['pedigree']??''])));
            }unset($name);
            $payloads['persons']['names']=array_values(array_filter($payloads['persons']['names'],static fn($n)=>!empty($n['fullName'])));
        }
        if(isset($payloads['persons']['addresses'])) {
            foreach($payloads['persons']['addresses'] as $i=>&$address) {
                $address['type']=['addressType'=>$i===0?'home':'mailing'];
                self::address($address['address'],$report,($i===0?'Permanent':'Mailing').' address','address.'.($i===0?'permanent':'mailing'));
            }unset($address);
            $payloads['persons']['addresses']=array_values($payloads['persons']['addresses']);
        }
        foreach($payloads as $resource=>&$payload) {
            if(str_starts_with($resource,'person-external-education:')) {
                $education='education.'.substr($resource,strpos($resource,':')+1).'.';
                $educationLabel=str_ends_with($resource,':high_school')?'High school':'Previous college';
                if(empty($payload['institution']['id']))self::problem($report,$educationLabel.': select a school from the imported institution list to complete these attendance details.',[$education.'institution']);
                foreach($payload['attendancePeriods'][0]??[] as $part=>$date)if(empty($date['year']))self::problem($report,$educationLabel.': the '.($part==='startOn'?'start':'end').' month was entered without a year. Enter the year as well.',[$education.($part==='startOn'?'start_year':'end_year')]);
                $start=$payload['attendancePeriods'][0]['startOn']??[];$end=$payload['attendancePeriods'][0]['endOn']??[];
                if(isset($start['year'],$end['year']) && [$start['year'],$start['month']??1]>[$end['year'],$end['month']??12])self::problem($report,$educationLabel.': the attendance end date is earlier than the start date. Check both dates.',[$education.'end_year',$education.'end_month']);
                if(isset($payload['graduationDetails']))$payload['graduationDetails']['source']='secondarySchool';
                if(isset($end['year']) && str_ends_with($resource,':high_school'))$report['warnings'][]='High-school graduation month/year is preserved as an attendance end month/year. No exact graduation day has been invented.';
                if(isset($payload['performanceMeasure']))$payload['performanceMeasure']=(string)$payload['performanceMeasure'];
            }
            if(str_starts_with($resource,'student-aptitude-assessments:')) {
                if(isset($payload['score']['value']))$payload['score']['type']='numeric';
                $assessment='assessment.'.substr($resource,strpos($resource,':')+1).'.';
                $testLabel=strtoupper(substr($resource,strpos($resource,':')+1));
                $missingMessages=['assessment'=>'select the test definition under Colleague defaults.','assessedOn'=>'enter the date the test was taken.','score'=>'enter a test score.'];
                foreach(['assessment'=>'type','assessedOn'=>'date','score'=>'score'] as $required=>$part)if(empty($payload[$required]))self::problem($report,$testLabel.': '.$missingMessages[$required],[$assessment.$part],$part==='type'?$assessment.$part:null);
            }
        }unset($payload);
        if(isset($payloads['person-emergency-contacts'])) {
            $contact=&$payloads['person-emergency-contacts']['contact'];
            $contact['name']['fullName']=trim(($contact['name']['firstName']??'').' '.($contact['name']['lastName']??''));
            unset($contact['name']['firstName'],$contact['name']['lastName']);
            if($contact['name']['fullName']==='')self::problem($report,'Emergency contact: a phone number or other detail was entered, but the name is missing. Enter the contact name to complete these details.',['emergency.first_name','emergency.last_name']);
            if(empty($contact['types'][0]['id']))self::problem($report,'Emergency contact: choose a Contact type under Colleague defaults so Colleague knows how to classify this contact.',[],'emergency.type');
            unset($contact);
        }
        if(isset($payloads['personal-relationship-initiation-process'])) {
            $related=&$payloads['personal-relationship-initiation-process'];
            foreach(['firstName'=>'first_name','lastName'=>'last_name'] as $part=>$key)if(empty($related['related'][$part]))self::problem($report,'Parent / guardian: the '.($part==='firstName'?'first':'last').' name is missing. Enter it to complete the guardian details.',['guardian.'.$key]);
            if(empty($related['relationshipType']['id']))self::problem($report,'Parent / guardian: the relationship to the student is missing or could not be matched to a Colleague code. Check the answer and its selected reference list.',['guardian.relationship']);
            foreach(['phone','email','address'] as $part)if(isset($related['related'][$part]) && empty($related['related'][$part]['type']['id']))self::problem($report,'Parent / guardian: choose the '.ucfirst($part).' type under Colleague defaults so Colleague knows how to classify it.',[],'guardian.'.$part.'_type');
            if(isset($related['related']['address']))self::address($related['related']['address'],$report,'Parent / guardian address','guardian.address');
            unset($related);
        }
    }

    private static function problem(array &$report,string $message,array $targets=[],?string $constant=null): void
    {
        $report['errors'][]=$message;
        $report['issueLocations'][$message]=['targets'=>$targets,'control'=>'sample'];
        if($constant!==null)$report['issueLocations'][$message]['constant']=$constant;
    }

    private static function address(array &$address,array &$report,string $label,string $targetPrefix): void
    {
        $address['addressLines']=array_values(array_filter($address['addressLines']??[],static fn($v)=>trim($v)!==''));
        $country=&$address['place']['country'];
        foreach(['code'=>'country','locality'=>'city'] as $part=>$target)if(empty($country[$part]))self::problem($report,$label.': the '.$target.' is missing. Enter it to complete the address.',[$targetPrefix.'.'.$target]);
        if($address['addressLines']===[])self::problem($report,$label.': the street address is missing. Enter it to complete the address.',[$targetPrefix.'.street']);
        if(in_array($country['code']??'',['USA','CAN','AUS'],true) && !empty($country['region']['code'])) {
            $state=strtoupper($country['region']['code']);
            $prefix=['USA'=>'US','CAN'=>'CA','AUS'=>'AU'][$country['code']];
            if(preg_match('/^[A-Z]{2,3}$/D',$state))$state=$prefix.'-'.$state;
            if(!preg_match('/^'.$prefix.'-[A-Z]{2,3}$/D',$state))self::problem($report,$label.': use a state/province abbreviation, for example OK or US-OK.',[$targetPrefix.'.state']);
            $country['region']['code']=$state;
        }
    }
}
