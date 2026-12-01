<?php
require_once __DIR__.'/CustomPostalProviders.php';
use App\Modules\ApiConfig\PostalLookup as PostalSettings;
use App\Modules\ApiConfig\CustomPostalProviders as PostalProviders;
header('Content-Type: application/json; charset=utf-8');
try{
    if(!$isAdmin||!$localPreview||!\App\Core\DemoAccess::verifyToken($_POST['csrf']??null))throw new \RuntimeException('Open API connections on the CRM host as an Administrator and reload before continuing.',403);
    $current=PostalSettings::settings();
    if(!is_string($_POST['postal_revision']??null)||!ctype_digit($_POST['postal_revision'])||(int)$_POST['postal_revision']!==$current['revision'])throw new \RuntimeException('Postal settings changed. Reload before continuing.',409);
    $providerId=$_POST['provider_id']??'';if(!is_string($providerId)||($providerId!==''&&!isset($current['providers'][$providerId])))throw new \RuntimeException('Provider not found.',404);
    $raw=$_POST['definition']??'';if(!is_string($raw)||strlen($raw)>16000)throw new \RuntimeException('Use a smaller provider definition.',422);
    try{$input=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \RuntimeException('The provider settings could not be read.',422);}
    if(!is_array($input))throw new \RuntimeException('Enter valid provider settings.',422);
    $definition=PostalProviders::normalize($input,$current['providers'][$providerId]??null);
    $fingerprint=hash('sha256',json_encode([$providerId,$current['revision'],$definition],JSON_THROW_ON_ERROR));
    if($_POST['action']==='test-postal-provider'){
        $zip=$_POST['zip']??'';if(!is_string($zip))throw new \RuntimeException('Enter a test ZIP.',422);
        $now=time();$rate=$_SESSION['postal_admin_rate']??['at'=>$now,'count'=>0];if($now-$rate['at']>=60)$rate=['at'=>$now,'count'=>0];if($rate['count']>=10)throw new \RuntimeException('Wait a minute before testing again.',429);$rate['count']++;$_SESSION['postal_admin_rate']=$rate;
        unset($_SESSION['postal_provider_test']);
        $places=PostalProviders::lookup($definition,$zip);
        if(!$places)throw new \RuntimeException('No places found. Test a known ZIP successfully before saving.',422);
        $_SESSION['postal_provider_test']=['hash'=>$fingerprint,'expires'=>time()+600];
        echo json_encode(['places'=>$places,'message'=>'Test passed. You can save this provider.'],JSON_THROW_ON_ERROR);exit;
    }
    $proof=$_SESSION['postal_provider_test']??null;
    if(!$proof||$proof['expires']<time()||!hash_equals($proof['hash'],$fingerprint))throw new \RuntimeException('Test these exact settings successfully before saving. A test expires after ten minutes.',422);
    $savedId=PostalProviders::save($providerId,$definition,$current['revision']);unset($_SESSION['postal_provider_test']);
    echo json_encode(['id'=>$savedId,'url'=>page_url('api-config').'&postal-provider-saved=1#postal-settings'],JSON_THROW_ON_ERROR);
}catch(\Throwable $error){http_response_code(in_array($error->getCode(),[403,404,409,422,429,503],true)?$error->getCode():422);echo json_encode(['errors'=>[$error instanceof \RuntimeException?$error->getMessage():'Provider setup could not be completed.']],JSON_THROW_ON_ERROR);}
exit;
