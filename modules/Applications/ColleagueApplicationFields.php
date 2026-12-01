<?php
declare(strict_types=1);
namespace App\Modules\Applications;

/** Explicit destinations verified against the supplied Colleague EEDM catalog. */
final class ColleagueApplicationFields
{
    public static function destinations(): array
    {
        $out = [];
        $add = static function(string $key, string $label, string $resource, array $path, string $conversion='text', string $reference='', array $extra=[]) use (&$out): void {
            $out[$key]=compact('label','resource','path','conversion','reference')+$extra;
        };
        $add('person.citizenship_country','Person · Citizenship country','persons',['citizenshipCountry'],'country','countries');
        $add('person.ethnicity','Person · Hispanic / Latino ethnicity','persons',['ethnicity','reporting',0,'country'],'ethnicity');
        $add('person.previous_last_name','Person · Previous last name','persons',['names',1,'lastName']);
        $add('person.veteran_status','Person · Reviewed veteran status','persons',['veteranStatus','category'],'veteran');
        foreach(['native'=>'americanIndianOrAlaskaNative','asian'=>'asian','black'=>'blackOrAfricanAmerican','pacific'=>'hawaiianOrPacificIslander','white'=>'white'] as $key=>$category) {
            $add('person.race_'.$key,'Person · Race: '.$category,'persons',['races'],'race','',['category'=>$category]);
        }
        foreach(['permanent'=>0,'mailing'=>1] as $group=>$index) {
            foreach(['street'=>['Street',['addressLines',0]],'line2'=>['Apartment / suite',['addressLines',1]],'city'=>['City',['place','country','locality']], 'state'=>['State / province',['place','country','region','code']], 'postal'=>['ZIP / postal code',['place','country','postalCode']], 'country'=>['Country',['place','country','code']]] as $part=>[$label,$path]) {
                $add('address.'.$group.'.'.$part,ucfirst($group).' address · '.$label,'persons',array_merge(['addresses',$index,'address'],$path),$part==='country'?'country':'text',$part==='country'?'countries':'',['group'=>'address.'.$group]);
            }
        }
        foreach(['high_school','college'] as $group) {
            $resource='person-external-education:'.$group;
            $label=$group==='high_school'?'High school':'Previous college';
            $add('education.'.$group.'.institution',$label.' · Institution',$resource,['institution','id'],'guid','educational-institutions',['group'=>$group]);
            foreach(['start_year'=>['Start year',['attendancePeriods',0,'startOn','year'],'year'], 'start_month'=>['Start month',['attendancePeriods',0,'startOn','month'],'month'], 'end_year'=>['End year',['attendancePeriods',0,'endOn','year'],'year'], 'end_month'=>['End month',['attendancePeriods',0,'endOn','month'],'month'], 'gpa'=>['GPA',['performanceMeasure'],'decimal']] as $part=>[$title,$path,$conversion]) {
                $add('education.'.$group.'.'.$part,$label.' · '.$title,$resource,$path,$conversion,'',['group'=>$group]);
            }
            if($group==='high_school') $add('education.high_school.graduated_on','High school · Actual graduation date','person-external-education:high_school',['graduationDetails','graduatedOn'],'date');
            if($group==='high_school') $add('education.high_school.graduation_type','High school · Completion type','person-external-education:high_school',['graduationDetails','type','id'],'guid','graduation-types');
        }
        foreach(['first_name'=>['First name',['contact','name','firstName']], 'last_name'=>['Last name',['contact','name','lastName']], 'phone'=>['Phone',['contact','phones',0,'number']]] as $key=>[$label,$path]) {
            $add('emergency.'.$key,'Emergency contact · '.$label,'person-emergency-contacts',$path);
        }
        $add('emergency.type','Emergency contact · Contact type','person-emergency-contacts',['contact','types',0,'id'],'guid','emergency-contact-types');
        foreach(['first_name'=>['First name',['related','firstName']], 'last_name'=>['Last name',['related','lastName']], 'phone'=>['Phone',['related','phone','number']], 'email'=>['Email',['related','email','address']], 'relationship'=>['Relationship type',['relationshipType','id']]] as $key=>[$label,$path]) {
            $add('guardian.'.$key,'Parent / guardian · '.$label,'personal-relationship-initiation-process',$path,$key==='email'?'email':($key==='relationship'?'guid':'text'),$key==='relationship'?'personal-relationship-types':'');
        }
        // Relationships require an explicit campus address type GUID; it is not inferred from a label.
        foreach(['street'=>['addressLines',0], 'line2'=>['addressLines',1], 'city'=>['place','country','locality'], 'state'=>['place','country','region','code'], 'postal'=>['place','country','postalCode'], 'country'=>['place','country','code']] as $part=>$path) {
            $add('guardian.address.'.$part,'Parent / guardian address · '.$part,'personal-relationship-initiation-process',array_merge(['related','address'],$path),$part==='country'?'country':'text',$part==='country'?'countries':'');
        }
        foreach(['phone'=>'phone-types','email'=>'email-types','address'=>'address-types'] as $part=>$reference)$add('guardian.'.$part.'_type','Parent / guardian · '.ucfirst($part).' type','personal-relationship-initiation-process',['related',$part,'type','id'],'guid',$reference);
        foreach(['act','sat'] as $test) {
            $add('assessment.'.$test.'.score',strtoupper($test).' · Score','student-aptitude-assessments:'.$test,['score','value'],'decimal');
            $add('assessment.'.$test.'.date',strtoupper($test).' · Test date','student-aptitude-assessments:'.$test,['assessedOn'],'date');
            $add('assessment.'.$test.'.type',strtoupper($test).' · Assessment definition','student-aptitude-assessments:'.$test,['assessment','id'],'guid','aptitude-assessments');
        }
        $add('application.academic_load','Application · Full time / part time','admission-applications-submissions',['academicLoad'],'load');
        $add('application.influence','Application · Application influence','admission-applications-submissions',['influences',0,'id'],'guid','admission-application-influences');
        return $out;
    }

    public static function known(): array
    {
        $map=['citizenship_country'=>'person.citizenship_country','citizenship_status'=>'person.citizenship_status','hispanic_latino'=>'person.ethnicity',
            'previous_names'=>'person.previous_last_name','tribal_affiliation'=>'person.denomination','high_school'=>'education.high_school.institution','college_history'=>'education.college.institution',
            'high_school_from_year'=>'education.high_school.start_year','high_school_from_month'=>'education.high_school.start_month',
            'high_school_graduation_year'=>'education.high_school.end_year','high_school_graduation_month'=>'education.high_school.end_month','high_school_gpa'=>'education.high_school.gpa',
            'act_composite'=>'assessment.act.score','act_date'=>'assessment.act.date','sat_score'=>'assessment.sat.score','sat_date'=>'assessment.sat.date'];
        foreach(['native','asian','black','pacific','white'] as $race)$map['race_'.$race]='person.race_'.$race;
        foreach(['permanent','mailing'] as $group)foreach(['street','line2','city','state','postal','country'] as $part)$map[$group.'_'.$part]='address.'.$group.'.'.$part;
        foreach(['first_name','last_name','phone'] as $part)$map['emergency_'.$part]='emergency.'.$part;
        foreach(['first_name','last_name','phone','email','relationship'] as $part)$map['guardian_'.$part]='guardian.'.$part;
        foreach(['street','line2','city','state','postal','country'] as $part)$map['guardian_'.$part]='guardian.address.'.$part;
        return $map;
    }

    public static function crmOnlyReason(string $id): string
    {
        return match($id) {
            'mailing_different','guardian_address_different','other_college','act_taken','sat_taken'=>'Controls which follow-up questions appear; no separate Colleague value is needed.',
            'military_member','veteran_dependent'=>'The answer does not identify a specific Colleague veteran status. A reviewed status crosswalk is required.',
            'high_school_equivalency'=>'Completion answers must be translated to campus graduation-type codes; currently retained in CRM.',
            'certify_accuracy','signature','signature_date'=>'Application certification is retained with the original CRM submission.',
            'scholarships','scholars_program','parent_degree','felony_history','felony_explanation','discipline_history','discipline_explanation'=>'No verified destination for this question in the configured Colleague application contract; retained in CRM.',
            default=>'Retained in CRM unless an administrator selects a verified destination.',
        };
    }

    public const CONSTANTS=['guardian.relationship','guardian.phone_type','guardian.email_type','guardian.address_type','assessment.act.type','assessment.sat.type','emergency.type'];
}
