<?php
require_once __DIR__.'/WorkflowLibrary.php';
use App\Modules\Workflows\WorkflowLibrary as Workflows;
use App\Modules\Workflows\WorkflowEngine as Rules;
use App\Modules\Applications\DemoApplications;
use App\Modules\Applications\ApplicationValidation;
try {
    $workflowItems=Workflows::all();
    if($page==='admissions-workflow')$workflowItem=Workflows::get($id);
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        header('Content-Type: application/json; charset=utf-8');
        if(!\App\Core\DemoAccess::verifyToken($_POST['csrf']??null))throw new \RuntimeException('Your session changed. Reload before saving.',403);
        $action=$_POST['action']??'';
        if($page==='admissions-workflows'&&$action==='create-workflow'){
            $formId=is_string($_POST['form_id']??null)?$_POST['form_id']:'';
            if(!isset(DemoApplications::forms()[$formId]))throw new ApplicationValidation(['Choose an Admissions form.']);
            $newId=Workflows::create(is_string($_POST['name']??null)?$_POST['name']:'',$formId);
            echo json_encode(['url'=>page_url('admissions-workflow',$newId)]);exit;
        }
        if($page!=='admissions-workflow')throw new \RuntimeException('This action is not available.',403);
        if(!is_string($_POST['revision']??null)||!ctype_digit($_POST['revision'])||(int)$_POST['revision']!==$workflowItem['revision'])throw new \RuntimeException('This workflow changed. Reload before continuing.',409);
        if($action==='workflow-status'){
            $version=filter_var($_POST['version']??null,FILTER_VALIDATE_INT);
            if($version===false)throw new ApplicationValidation(['Choose a published version.']);
            Workflows::activate($id,$workflowItem['revision'],($_POST['enabled']??'')==='1',$version);
            echo json_encode(['reload'=>true]);exit;
        }
        $schema=DemoApplications::forms()[$workflowItem['formId']]??throw new ApplicationValidation(['The source form is unavailable. Pause this workflow or restore its form.']);
        if((string)$schema['revision']!==($_POST['form_revision']??null))throw new \RuntimeException('This form or its choices changed. Reload the workflow editor.',409);
        $schema=DemoApplications::schema($workflowItem['formId']);
        if(!in_array($action,['save-workflow','publish-workflow','test-workflow'],true))throw new \RuntimeException('This action is not available.',403);
        $raw=$_POST['definition']??null;
        if(!is_string($raw)||strlen($raw)>100000)throw new ApplicationValidation(['The workflow is too large.']);
        try{$definition=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new ApplicationValidation(['The workflow could not be read.']);}
        if(!is_array($definition))throw new ApplicationValidation(['Use a valid workflow.']);
        if($action==='test-workflow'){
            $event=$_POST['event']??'';if(!is_string($event)||!isset(Rules::EVENTS[$event]))throw new ApplicationValidation(['Choose a test event.']);
            $recordId=is_string($_POST['record_id']??null)?$_POST['record_id']:'';
            if($recordId!==''){
                $record=DemoApplications::record($recordId);
                if(!$record||($record['form_id']??'general')!==$workflowItem['formId'])throw new ApplicationValidation(['Choose an application for this form.']);
            }else{
                $rawAnswers=$_POST['answers']??'';if(!is_string($rawAnswers)||strlen($rawAnswers)>100000)throw new ApplicationValidation(['Use smaller test answers.']);
                try{$answers=json_decode($rawAnswers,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new ApplicationValidation(['Test answers could not be read.']);}
                if(!is_array($answers))throw new ApplicationValidation(['Enter test answers.']);
                foreach($answers as $key=>$value)if(!isset(Rules::fields($schema)[$key])||!is_string($value)||strlen($value)>4000)throw new ApplicationValidation(['Use valid question answers within 4,000 characters.']);
                $record=['schema'=>$schema,'form_id'=>$workflowItem['formId'],'values'=>$answers,'first_name'=>$answers['core_first_name']??'Example','last_name'=>$answers['core_last_name']??'Student','email'=>$answers['core_email']??'applicant@example.test'];
            }
            $out=Rules::evaluate($definition,$record,$event,Rules::mapping($schema));
            echo json_encode(['test'=>$out],JSON_THROW_ON_ERROR);exit;
        }
        $saved=Workflows::save($id,$definition,$workflowItem['revision'],$schema,$action==='publish-workflow');
        echo json_encode(['revision'=>$saved['revision'],'published'=>$saved['published'],'enabled'=>$saved['enabled']],JSON_THROW_ON_ERROR);exit;
    }
}catch(\Throwable $error){
    $code=$error->getCode();http_response_code(in_array($code,[403,404,409,422,503],true)?$code:422);
    $messages=$error instanceof ApplicationValidation?$error->errors:[$error instanceof \RuntimeException?$error->getMessage():'The workflow could not be processed.'];
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){header('Content-Type: application/json; charset=utf-8');echo json_encode(['errors'=>$messages]);exit;}
    $applicationErrors=$messages;$workflowItems=[];$workflowItem=null;
}
