<?php
declare(strict_types=1);
namespace App\Modules\Applications;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
require_once __DIR__.'/ColleagueApplicationFields.php';
require_once __DIR__.'/ColleagueMappingValues.php';
require_once dirname(__DIR__,2).'/src/Core/FormFieldGroups.php';

/** Configuration and local draft payloads only. No transport or account matching. */
final class FormMappings
{
    public static function destinations(): array
    {
        $targets = [];
        $add = static function(string $key, string $label, string $resource, array $path, string $conversion = 'text', string $reference = '') use (&$targets): void {
            $targets[$key] = compact('label','resource','path','conversion','reference');
        };
        foreach (['first_name'=>['First name','firstName'], 'middle_name'=>['Middle name','middleName'], 'last_name'=>['Last name','lastName'], 'suffix'=>['Suffix','pedigree']] as $key=>$pair) {
            $add('person.'.$key, 'Person · '.$pair[0], 'persons', ['names',0,$pair[1]]);
        }
        $add('person.email','Person · Personal email','persons',['emails',0,'address'],'email');
        $add('person.phone','Person · Mobile phone','persons',['phones',0,'number']);
        $add('person.birth_date','Person · Date of birth','persons',['dateOfBirth'],'date');
        $add('person.sex','Person · Sex (gender)','persons',['gender'],'gender');
        $add('person.marital_status','Person · Marital status','persons',['maritalStatus','maritalCategory'],'marital');
        $add('person.citizenship_status','Person · Citizenship status','persons',['citizenshipStatus','detail','id'],'guid','citizenship-statuses');
        $add('person.denomination','Person · Religion / DENOMINATIONS','persons',['religion','id'],'guid','religions');
        foreach (['term'=>['Entry term','academicPeriod','academic-periods'], 'program'=>['Academic program','applicationAcademicPrograms','academic-programs'],
            'admit_type'=>['Admit population','admissionPopulation','admission-populations'], 'campus'=>['Campus / site','site','sites'],
            'residency'=>['Residency type','residencyType','residency-types'], 'student_type'=>['Student type','studentType','student-types'],
            'type'=>['Application type','type','admission-application-types']] as $key=>[$label,$property,$reference]) {
            $path = $key === 'program' ? [$property,0,'program','id'] : [$property,'id'];
            $add('application.'.$key,'Application · '.$label,'admission-applications-submissions',$path,'guid',$reference);
        }
        $add('application.applied_on','Application · Applied date','admission-applications-submissions',['appliedOn'],'date');
        $add('application.comment','Application · Comment','admission-applications-submissions',['comment']);
        return $targets + ColleagueApplicationFields::destinations();
    }

    public static function fields(array $schema, string $module): array
    {
        $core = $module === 'admissions' ? DemoApplicantProfile::coreFields(false, $schema) : \App\Modules\Recruiting\DemoRecruitmentForms::coreFields();
        if ($module === 'admissions') { $schema = DemoApplicantProfile::withoutOptionalNameFields($schema); }
        $result = [];
        foreach (array_merge($core['head'],$schema['fields'],$core['tail']) as $field) {
            if (in_array($field['type'],['step','section'],true)) { continue; }
            $list = !empty($field['listId']) ? Lists::get($field['listId']) : null;
            unset($field['options'],$field['optionDetails']);
            $field['reference'] = $list['resource'] ?? '';
            $field['listName'] = $list['name'] ?? '';
            $result[$field['id']] = $field;
        }
        return $result;
    }

    /** Friendly choices backed by stable keys, never user-entered database identifiers. */
    public static function crmFields(array $schema, string $module): array
    {
        $standard = ['applicant.first_name'=>'First name','applicant.last_name'=>'Last name','applicant.middle_name'=>'Middle name','applicant.suffix'=>'Suffix',
            'applicant.email'=>'Email','applicant.phone'=>'Phone','applicant.birth_date'=>'Date of birth','applicant.preferred_name'=>'Preferred name','applicant.school'=>'School',
            'applicant.sex'=>'Sex','applicant.marital_status'=>'Marital status','applicant.citizenship_status'=>'Citizenship status','applicant.denomination'=>'Religion / tribal affiliation',
            'application.term'=>'Entry term','application.program'=>'Academic program','application.admit_type'=>'Admit population','application.campus'=>'Campus / site',
            'application.residency'=>'Residency type','application.student_type'=>'Student type','application.type'=>'Application type','application.applied_on'=>'Applied date','application.comment'=>'Application comment',
            'inquiry.contact_preference'=>'Preferred contact method','inquiry.subject'=>'Inquiry subject','inquiry.message'=>'Inquiry message'];
        $fixed = ['core_first_name'=>'applicant.first_name','core_first'=>'applicant.first_name','core_last_name'=>'applicant.last_name','core_last'=>'applicant.last_name',
            'core_middle_name'=>'applicant.middle_name','core_suffix'=>'applicant.suffix','core_email'=>'applicant.email','core_phone'=>'applicant.phone',
            'core_dob'=>'applicant.birth_date','core_school'=>'applicant.school','core_preference'=>'inquiry.contact_preference','core_subject'=>'inquiry.subject','core_message'=>'inquiry.message'];
        foreach(self::destinations() as $key=>$target) { $standard[str_replace('person.','applicant.',$key)] ??= $target['label']; }
        $catalog = $standard;
        $forms = array_merge(array_values($_SESSION['application_demo']['forms'] ?? []), array_values($_SESSION['recruitment_forms'] ?? []), [$schema]);
        foreach ($forms as $form) {
            $labels = array_column($form['fields'] ?? [], 'label', 'id');
            foreach ($form['fieldMapping']['rows'] ?? [] as $id=>$row) {
                $key = $row['crm'] ?? '';
                if ($key !== '' && !isset($catalog[$key])) { $catalog[$key] = ($labels[$id] ?? 'Existing CRM field') . ' (' . ($form['name'] ?? 'Saved form') . ')'; }
            }
        }
        $result = []; $suggested = self::suggestions($schema,$module);
        foreach (self::fields($schema,$module) as $id=>$field) {
            $templateSlot=\App\Core\FormFieldGroups::slot($field);
            $saved = $schema['fieldMapping']['rows'][$id]['crm'] ?? '';
            $key = $templateSlot['crm'] ?? ($saved !== '' ? $saved : ($fixed[$id] ?? $suggested['rows'][$id]['crm']));
            $choices = $catalog;
            $own = 'custom.'.$id;
            $choices[$own] = 'Separate answer for this question';
            if (!isset($choices[$key])) { $choices[$key] = $templateSlot['label'] ?? 'Current CRM field'; }
            $result[$id] = ['fixed'=>isset($fixed[$id]) || $templateSlot!==null, 'key'=>$key, 'label'=>$standard[$fixed[$id] ?? ''] ?? $field['label'], 'choices'=>$choices];
        }
        return $result;
    }

    public static function configure(array $schema, string $module, mixed $input): array
    {
        $mapping = self::normalize($input, $module !== 'admissions');
        foreach (self::crmFields($schema,$module) as $id=>$binding) {
            if (!isset($mapping['rows'][$id])) { continue; }
            $key = $mapping['rows'][$id]['crm'];
            if ($binding['fixed']) { $mapping['rows'][$id]['crm'] = $binding['key']; }
            elseif ($key !== $binding['key']) { throw new ApplicationValidation(['CRM fields are assigned automatically and cannot be changed on the mapping page.']); }
        }
        return $mapping;
    }

    public static function normalize(mixed $input, bool $crmOnly = false): array
    {
        if (!is_array($input) || ($input['version'] ?? null) !== 1 || !is_array($input['rows'] ?? null) || count($input['rows']) > 230) { throw new ApplicationValidation(['Choose a valid field mapping.']); }
        $rows = []; $targets = self::destinations();
        foreach ($input['rows'] as $id=>$row) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$id) || !is_array($row)) { throw new ApplicationValidation(['Choose a valid source question.']); }
            $crm = $row['crm'] ?? ''; $target = $row['target'] ?? ''; $existing = $row['existing'] ?? 'fill_blank';
            if (!is_string($crm) || strlen($crm)>100 || ($crm !== '' && !preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$/D',$crm))
                || !is_string($target) || ($target !== '' && !isset($targets[$target])) || ($crmOnly && $target !== '')
                || !in_array($existing,['fill_blank','review'],true)) { throw new ApplicationValidation(['Use valid CRM field keys and supported destinations. Recruitment mappings are CRM-only.']); }
            $rows[$id] = ['crm'=>$crm,'target'=>$target,'existing'=>$existing];
            if(isset($row['referenceList'])) {
                if(!is_string($row['referenceList']) || strlen($row['referenceList'])>80)throw new ApplicationValidation(['Choose a valid reference list.']);
                if($row['referenceList']!=='')$rows[$id]['referenceList']=$row['referenceList'];
            }
            if(isset($row['crosswalk']) && $row['crosswalk']!==[]) {
                if(!is_array($row['crosswalk']) || count($row['crosswalk'])>100)throw new ApplicationValidation(['Use at most 100 value translations per question.']);
                foreach($row['crosswalk'] as $from=>$to)if(!is_string($to)||strlen((string)$from)>160||strlen($to)>160||preg_match('/[\x00-\x1f]/',(string)$from.$to))throw new ApplicationValidation(['Use valid value translations.']);
                $rows[$id]['crosswalk']=$row['crosswalk'];
            }
        }
        $result=['version'=>1,'rows'=>$rows];
        if(!empty($input['constants'])) {
            if($crmOnly || !is_array($input['constants']) || count($input['constants'])>count(ColleagueApplicationFields::CONSTANTS))throw new ApplicationValidation(['Use valid Colleague default choices.']);
            foreach($input['constants'] as $key=>$constant) {
                if(!in_array($key,ColleagueApplicationFields::CONSTANTS,true)||!is_array($constant)||!is_string($constant['list']??null)||!is_string($constant['code']??null)||strlen($constant['list'])>80||strlen($constant['code'])>160)throw new ApplicationValidation(['Use a saved reference choice for each default.']);
                $result['constants'][$key]=['list'=>$constant['list'],'code'=>$constant['code']];
            }
        }
        return $result;
    }

    public static function suggestions(array $schema, string $module): array
    {
        $core = ['core_first_name'=>'person.first_name','core_last_name'=>'person.last_name','core_middle_name'=>'person.middle_name','core_suffix'=>'person.suffix','core_email'=>'person.email',
            'core_first'=>'person.first_name','core_last'=>'person.last_name','core_phone'=>'person.phone','core_dob'=>'person.birth_date'];
        $known = ['phone'=>'person.phone','cell_phone'=>'person.phone','dob'=>'person.birth_date','birth_date'=>'person.birth_date','sex'=>'person.sex','marital_status'=>'person.marital_status'];
        $used = []; $rows = []; $targets = self::destinations();
        foreach (self::fields($schema,$module) as $id=>$field) {
            $templateSlot=\App\Core\FormFieldGroups::slot($field);
            $target = $templateSlot['target'] ?? $core[$id] ?? $known[$id] ?? ColleagueApplicationFields::known()[$id] ?? '';
            if ($target === '' && $field['reference'] !== '') {
                foreach ($targets as $key=>$candidate) { if ($candidate['reference'] === $field['reference'] && !isset($used[$key]) && !isset($candidate['group'])) { $target=$key; break; } }
            }
            if (isset($used[$target])) { $target=''; }
            if ($target !== '') { $used[$target]=true; }
            $crm = ['core_school'=>'applicant.school','core_preference'=>'inquiry.contact_preference','core_subject'=>'inquiry.subject','core_message'=>'inquiry.message'][$id] ?? ($target !== '' ? str_replace('person.','applicant.',$target) : 'custom.'.$id);
            $rows[$id] = ['crm'=>$crm,'target'=>$module === 'admissions' ? $target : '', 'existing'=>'fill_blank'];
            if($templateSlot!==null)$rows[$id]['crm']=$templateSlot['crm'];
        }
        return ['version'=>1,'rows'=>$rows];
    }

    public static function validate(array $schema, string $module, array $mapping): array
    {
        $mapping = self::normalize($mapping,$module !== 'admissions');
        $fields = self::fields($schema,$module); $targets=self::destinations(); $errors=[]; $warnings=[]; $seenCrm=[]; $seenTargets=[]; $count=0;
        $availableLists=Lists::all();
        $issueLocations=[];
        $locate=static function(string $id,int $errorStart,int $warningStart) use (&$errors,&$warnings,&$issueLocations):void {
            foreach(array_merge(array_slice($errors,$errorStart),array_slice($warnings,$warningStart)) as $message) {
                $issueLocations[$message]=['field'=>$id];
            }
        };
        foreach ($mapping['rows'] as $id=>$row) {
            if (!isset($fields[$id])) { $warnings[]='Question '.$id.' no longer exists. Remove its old mapping.'; continue; }
            $errorStart=count($errors);$warningStart=count($warnings);
            $field=$fields[$id];
            if ($row['crm'] !== '') { if(isset($seenCrm[$row['crm']])) { $errors[]=$field['label'].': another question already uses this CRM field. Review the two questions so their answers are stored separately.'; } $seenCrm[$row['crm']]=true; }
            else { $warnings[]=$field['label'].': this question has no CRM field assigned. Review its field setup before collecting answers.'; }
            if ($row['target'] === '') { $locate($id,$errorStart,$warningStart);continue; }
            $count++; $target=$targets[$row['target']];
            if(isset($seenTargets[$row['target']])) { $errors[]=$field['label'].': another question already sends its answer to this Colleague field. Choose a different destination for one of them.'; } $seenTargets[$row['target']]=true;
            if($target['conversion']==='guid') {
                $list = Lists::get($row['referenceList'] ?? $field['listId'] ?? '');
                if(!$list || $list['source']!=='api' || ($list['resource'] ?? '')!==$target['reference']) {
                    $matches=array_values(array_filter($availableLists,static fn($candidate)=>empty($candidate['disabled']) && $candidate['source']==='api' && ($candidate['resource']??'')===$target['reference'] && ($candidate['connection']??'ethos-default')==='ethos-default'));
                    $listName=$matches[0]['name']??ucwords(str_replace('-',' ',$target['reference']));
                    $errors[]=$field['label'].': '.($matches
                        ? 'The "'.$listName.'" validation list is available, but this question is not linked to it. Under Value translations, choose that list in Reference choices.'
                        : 'A matching Colleague code list has not been set up. Add and import a "'.$listName.'" list in Validation lists, then select it under Value translations > Reference choices.');
                }
                elseif(empty($list['syncedAt'])) { $errors[]=$field['label'].': the "'.$list['name'].'" list is selected, but its Colleague choices have not been imported. Import them in Validation lists, then try again.'; }
                elseif(($list['connection'] ?? 'ethos-default')!=='ethos-default') { $errors[]=$field['label'].': the selected code list belongs to a different API connection. Choose a list imported through the default Colleague connection.'; }
            }
            if($row['target']==='person.citizenship_status' && empty($row['crosswalk'])) { $warnings[]=$field['label'].': under Value translations, match each form choice to citizen or nonCitizen so Colleague receives the correct citizenship status.'; }
            if($row['target']==='person.previous_last_name') { $warnings[]=$field['label'].': enter each previous last name on its own line. These are added as previous names; the current legal name stays unchanged.'; }
            $locate($id,$errorStart,$warningStart);
        }
        if($module==='admissions' && $count>0) {
            foreach (['person.first_name','person.last_name','application.program'] as $key) { if(!isset($seenTargets[$key])) { $warnings[]='Recommended destination not mapped: '.$targets[$key]['label'].'.'; } }
            $warnings[]='This preview does not look up an existing person or send updates to Colleague. Those checks happen during the separate import review.';
        }
        return ['valid'=>$errors===[], 'errors'=>$errors,'warnings'=>$warnings,'issueLocations'=>$issueLocations,'mappedDestinations'=>$count,'crmFields'=>count($seenCrm)];
    }

    private static function put(array &$payload, array $path, mixed $value): void
    {
        $node=&$payload;
        foreach($path as $key) { if(!isset($node[$key])) { $node[$key]=[]; } $node=&$node[$key]; }
        $node=$value;
    }

    public static function preview(array $schema, string $module, array $mapping, mixed $samples, array $exportValues=[]): array
    {
        $mapping=self::normalize($mapping,$module!=='admissions');
        if(!is_array($samples) || count($samples)>230) { throw new ApplicationValidation(['Use valid fictional sample values.']); }
        foreach($samples as $sample) { if(!is_string($sample) || strlen($sample)>4000 || str_contains($sample,"\0")) { throw new ApplicationValidation(['Values must be text of 4,000 characters or fewer.']); } }
        foreach($exportValues as $value)if(!is_string($value)||strlen($value)>4000||str_contains($value,"\0"))throw new ApplicationValidation(['Workflow export values must be text within 4,000 characters.']);
        $result=self::validate($schema,$module,$mapping); $fields=self::fields($schema,$module); $targets=self::destinations(); $payloads=[]; $crm=[];
        $result['coverage']=[];
        $visibilityFields=$schema['fields'];
        foreach($visibilityFields as &$field) {
            if(empty($field['listId'])) { continue; }
            $field['options']=[];
            $choiceList=Lists::get($field['listId']);
            foreach($choiceList?Lists::choicesForField($choiceList,$field):[] as $choice) { if($choice['code']===($samples[$field['id']] ?? '')) { $field['options'][]=$choice['code']; break; } }
        } unset($field);
        $visible=\App\Core\FormBranching::visibility($visibilityFields,$samples);
        foreach($mapping['rows'] as $id=>$row) {
            if(!isset($fields[$id]) || (array_key_exists($id,$visible) && !$visible[$id])) { continue; }
            $value=trim($samples[$id] ?? '');
            if($value!==''&&$row['crm']!=='') { $crm[$row['crm']]=$value; }
            if($row['target']==='') { continue; }
            $value=trim($exportValues[$id]??$value);if($value==='')continue;
            $target=$targets[$row['target']]; $originalValue=$value;
            if($row['target']!=='person.citizenship_status')$value=$row['crosswalk'][$value] ?? $value;
            $converted=$value; $error='';
            switch($target['conversion']) {
                case 'guid':
                    $converted=null;
                    $list=Lists::get($row['referenceList'] ?? $fields[$id]['listId'] ?? '');
                    // The mapping check already explains a missing or unsuitable list.
                    if(($list['source']??'')!=='api' || ($list['resource']??'')!==$target['reference'] || empty($list['syncedAt']) || ($list['connection']??'ethos-default')!=='ethos-default')continue 2;
                    if(($list['source'] ?? '')==='api' && ($list['resource'] ?? '')===$target['reference'] && !empty($list['syncedAt']) && ($list['connection'] ?? 'ethos-default')==='ethos-default') {
                        foreach($list['items'] as $choice) { if($choice['code']===$value && $choice['active'] && Lists::eligible($choice)) { $converted=$choice['ethosId'] ?? null; break; } }
                    }
                    if(!is_string($converted) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$converted)) { $error='the value does not match an active, imported choice in "'.$list['name'].'". Use a code from that validation list, or add a matching entry under Value translations.'; } break;
                case 'email': if(!filter_var($value,FILTER_VALIDATE_EMAIL)) { $error='enter a valid sample email.'; } break;
                case 'date': $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value); if(!$d || $d->format('Y-m-d')!==$value) { $error='use an actual date in YYYY-MM-DD format.'; } break;
                case 'gender': $converted=['m'=>'male','male'=>'male','f'=>'female','female'=>'female','unknown'=>'unknown'][strtolower($value)] ?? null; if(!$converted) { $error='use Male, Female, M, F or Unknown.'; } break;
                case 'marital': $converted=['m'=>'married','s'=>'single'][strtolower($value)] ?? strtolower($value); if(!in_array($converted,['single','married','divorced','widowed','separated','other'],true)) { $error='use a recognized marital status.'; } break;
                default:
                    [$converted,$error]=ColleagueMappingValues::convert($target,$value,$fields[$id],$row);
            }
            if($target['conversion']==='race' && $converted===null && $error==='')continue;
            if($row['target']==='person.citizenship_status' && $error==='') {
                $category=$row['crosswalk'][$originalValue] ?? '';
                if(!in_array($category,['citizen','nonCitizen'],true)) { $error='translate this citizenship code to citizen or nonCitizen.'; }
                else { $payloads['persons'] ??= []; self::put($payloads['persons'],['citizenshipStatus','category'],$category); }
            }
            if($error!=='') { $message=$fields[$id]['label'].': '.$error;$result['errors'][]=$message;$result['issueLocations'][$message]=['field'=>$id,'control'=>'sample'];continue; }
            $resource=$target['resource']; $payloads[$resource] ??= [];
            if($target['conversion']==='race')$payloads[$resource]['races'][]=$converted;
            elseif($row['target']==='person.previous_last_name') {
                $payloads['persons']['names'][0] ??= [];
                foreach(explode("\n",$value) as $previous)if(trim($previous)!=='')$payloads['persons']['names'][]=['type'=>['category'=>'personal'],'lastName'=>trim($previous)];
            } else self::put($payloads[$resource],$target['path'],$converted);
        }
        if(isset($payloads['persons']['names'][0])) {
            $name=&$payloads['persons']['names'][0]; $name['fullName']=implode(' ',array_filter([$name['firstName'] ?? '',$name['middleName'] ?? '',$name['lastName'] ?? '',$name['pedigree'] ?? ''],static fn($v)=>$v!=='')); unset($name);
        }
        if(isset($payloads['persons']['emails'][0])) { $payloads['persons']['emails'][0]['type']=['emailType'=>'personal']; }
        if(isset($payloads['persons']['phones'][0])) { $payloads['persons']['phones'][0]['type']=['phoneType'=>'mobile']; }
        if(isset($payloads['personal-relationship-initiation-process']) && ($samples['guardian_address_different']??'')==='No'
            && ($mapping['rows']['guardian_street']['target']??'')==='guardian.address.street' && isset($payloads['persons']['addresses'][0]['address'])) {
            $payloads['personal-relationship-initiation-process']['related']['address']=$payloads['persons']['addresses'][0]['address'];
        }
        foreach($mapping['constants']??[] as $key=>$constant) {
            $target=$targets[$key];
            // A default is only applied if that group has submitted values.
            if(empty($payloads[$target['resource']]))continue;
            $list=Lists::get($constant['list']);$guid=null;
            if(($list['source']??'')==='api' && ($list['resource']??'')===$target['reference'] && !empty($list['syncedAt']) && ($list['connection']??'ethos-default')==='ethos-default')foreach($list['items'] as $choice)if($choice['code']===$constant['code']&&$choice['active']&&Lists::eligible($choice))$guid=$choice['ethosId']??null;
            if(!is_string($guid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$guid)) {
                $message=$target['label'].': the selected default is not an active, imported choice. Under Colleague defaults, choose a value from the correct validation list.';$result['errors'][]=$message;$result['issueLocations'][$message]=['constant'=>$key];
            }
            else self::put($payloads[$target['resource']],$target['path'],$guid);
        }
        foreach($fields as $id=>$field) {
            $target=$mapping['rows'][$id]['target']??'';
            $result['coverage'][]=['question'=>$field['label'],'field'=>$id,'destination'=>$target,'reason'=>$target===''?ColleagueApplicationFields::crmOnlyReason($id):'Mapped to '.$targets[$target]['label'],'visible'=>$visible[$id]??true,'hasValue'=>trim($samples[$id]??'')!==''];
        }
        ColleagueMappingValues::finalize($payloads,$result);
        $result['valid']=$result['errors']===[];
        $result['crm']=$crm; $result['payloads']=$payloads;
        $result['notice']='Local draft preview only. No API requests are made. Payloads omit unresolved record IDs and are not ready for submission.';
        return $result;
    }
}
