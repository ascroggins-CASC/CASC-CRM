<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Core/WorkspaceAccess.php';
require dirname(__DIR__).'/src/Core/DemoAccess.php';
require dirname(__DIR__).'/modules/ApiConfig/CustomPostalProviders.php';
use App\Core\DemoAccess;
use App\Modules\ApiConfig\CustomPostalProviders;
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');throw new RuntimeException('Use a lookup request.',405);}
    DemoAccess::start();$user=\App\Core\StaffAuth::user();
    if((!DemoAccess::isLocalPreview()&&$user===null)||!DemoAccess::verifyToken($_POST['csrf']??null))throw new RuntimeException('Reload the form before using lookup.',403);
    $allowed=false;foreach(['admissions','recruitment','scholarships','employment'] as $module)if(\App\Core\WorkspaceAccess::can(DemoAccess::role(),'records.work',$module))$allowed=true;
    if(!$allowed&&!DemoAccess::isLocalPreview())throw new RuntimeException('Lookup is not available for this workspace.',403);
    $testing = ($_POST['test'] ?? '') === '1' && DemoAccess::isAdmin();
    echo json_encode(['places' => CustomPostalProviders::lookupRequest($_POST, $testing)], JSON_THROW_ON_ERROR);
}catch(Throwable $error){http_response_code(in_array($error->getCode(),[403,405,409,422,429,503],true)?$error->getCode():422);echo json_encode(['errors'=>[$error instanceof RuntimeException?$error->getMessage():'Postal lookup is unavailable. Enter the address manually.']],JSON_THROW_ON_ERROR);}
