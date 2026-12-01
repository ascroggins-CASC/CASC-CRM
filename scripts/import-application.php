<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
require $root.'/modules/Applications/DemoApplications.php';
require $root.'/modules/Admissions/ApplicationImport.php';
require $root.'/modules/ApiConfig/ApiConnections.php';
use App\Modules\Admissions\ApplicationImport as Import;
use App\Modules\ApiConfig\ApiConnections as Connections;
$options=getopt('',['package:','submit','status']);
try {
    $key=$options['package']??'';
    if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||isset($options['submit'])===isset($options['status']))throw new RuntimeException('Supply --package=<reviewed package key> and either --status or --submit.');
    if(isset($options['status'])) {
        $path=Import::directory().'/'.$key.'.receipt.json';
        if(!is_file($path)){echo "Prepared package; no submission receipt.\n";exit;}
        $receipt=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        echo 'Import state: '.$receipt['state'].'; completed steps: '.count($receipt['steps']).". Record identifiers are stored privately.\n";exit;
    }
    Connections::requireImportSupport(Connections::DEFAULT);$revision=Connections::revision();
    $transport=static function(array $operation)use($root,$revision):array {
        if(Connections::revision()!==$revision)throw new RuntimeException('The connection changed.');
        $request=tempnam(Import::directory(),'request-');$response=tempnam(Import::directory(),'response-');
        if(!$request||!$response)throw new RuntimeException('Private transport files are unavailable.');
        try {
            file_put_contents($request,json_encode(['connection'=>'ethos-default','connectionRevision'=>$revision,'operation'=>$operation],JSON_THROW_ON_ERROR));
            $command=['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',$root.'/scripts/colleague-import-http.ps1','-RequestPath',$request,'-ResponsePath',$response];
            $process=proc_open($command,[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException('Native TEST transport is unavailable.');
            fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$deadline=microtime(true)+80;
            do {stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);$state=proc_get_status($process);if(!$state['running'])break;if(microtime(true)>$deadline){proc_terminate($process);break;}usleep(100000);}while(true);
            fclose($pipes[1]);fclose($pipes[2]);proc_close($process);
            $result=json_decode((string)file_get_contents($response),true,40,JSON_THROW_ON_ERROR);
            if(empty($result['success'])||!is_array($result['data']??null))throw new RuntimeException('The TEST API request failed.');
            return $result['data'];
        }finally{if(is_file($request))unlink($request);if(is_file($response))unlink($response);}
    };
    $receipt=Import::execute($key,$revision,$transport);
    echo 'TEST import '.$receipt['state'].': '.count($receipt['steps'])." API steps recorded. Review the private receipt and Colleague. No automatic retries were performed.\n";
}catch(Throwable $error){fwrite(STDERR,'Import stopped: '.$error->getMessage()."\n");exit(1);}
