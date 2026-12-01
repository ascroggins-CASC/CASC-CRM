<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Core/WorkspaceAccess.php';
require dirname(__DIR__).'/src/Core/DemoAccess.php';
require dirname(__DIR__).'/modules/ApiConfig/CustomPostalProviders.php';
use App\Core\DemoAccess;
use App\Modules\ApiConfig\PostalLookup;
use App\Modules\ApiConfig\CustomPostalProviders;
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');throw new RuntimeException('Use a lookup request.',405);}
    DemoAccess::start();$user=\App\Core\StaffAuth::user();
    if((!DemoAccess::isLocalPreview()&&$user===null)||!DemoAccess::verifyToken($_POST['csrf']??null))throw new RuntimeException('Reload the form before using lookup.',403);
    $allowed=false;foreach(['admissions','recruitment','scholarships','employment'] as $module)if(\App\Core\WorkspaceAccess::can(DemoAccess::role(),'records.work',$module))$allowed=true;
    if(!$allowed&&!DemoAccess::isLocalPreview())throw new RuntimeException('Lookup is not available for this workspace.',403);
    $settings=PostalLookup::settings();$testing=($_POST['test']??'')==='1'&&DemoAccess::isAdmin();
    if(!$settings['enabled']&&!$testing)throw new RuntimeException('Postal lookup is disabled. Enter the address manually.',422);
    if(!is_string($_POST['revision']??null)||(string)$settings['revision']!==$_POST['revision'])throw new RuntimeException('Postal settings changed. Refresh this page.',409);
    $providerId=$testing?($_POST['provider']??$settings['provider']):$settings['provider'];
    if(!is_string($providerId)||!isset($settings['providers'][$providerId]))throw new RuntimeException('Choose a saved custom provider.',422);
    if(($_POST['country']??'')!=='US'||!is_string($_POST['zip']??null))throw new RuntimeException('Use a U.S. ZIP code.',422);
    $now=time();$rate=$_SESSION['postal_lookup_rate']??['at'=>$now,'count'=>0];if($now-$rate['at']>=60)$rate=['at'=>$now,'count'=>0];if($rate['count']>=30)throw new RuntimeException('Wait a minute or enter the address manually.',429);$rate['count']++;$_SESSION['postal_lookup_rate']=$rate;
    $provider=$settings['providers'][$providerId];session_write_close();
    echo json_encode(['places'=>CustomPostalProviders::lookup($provider,$_POST['zip'])],JSON_THROW_ON_ERROR);
}catch(Throwable $error){http_response_code(in_array($error->getCode(),[403,405,409,422,429,503],true)?$error->getCode():422);echo json_encode(['errors'=>[$error instanceof RuntimeException?$error->getMessage():'Postal lookup is unavailable. Enter the address manually.']],JSON_THROW_ON_ERROR);}
