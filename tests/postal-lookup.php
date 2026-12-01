<?php
declare(strict_types=1);
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require dirname(__DIR__).'/modules/ApiConfig/CustomPostalProviders.php';
use App\Modules\ApiConfig\PostalLookup as Postal;
use App\Modules\ApiConfig\CustomPostalProviders as Providers;
use App\Modules\Applications\DemoApplications as Apps;
$dir=sys_get_temp_dir().'/crm-postal-test-'.bin2hex(random_bytes(5));mkdir($dir);putenv('CRM_POSTAL_STORE='.$dir.'/postal.json');
$check=static function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$reject=static function(callable $fn){try{$fn();}catch(RuntimeException){return;}throw new LogicException('Invalid postal setup accepted.');};
try{
    $_SESSION=[];$check(!Postal::settings()['enabled'],'Lookup enabled without school configuration');
    $input=['postal_revision'=>'0','enabled'=>'1','provider'=>'zippopotamus','country'=>'US','behavior'=>'suggest'];Postal::save($input);
    $check(Postal::settings()['enabled']&&Postal::settings()['revision']===1,'Settings not saved');$reject(fn()=>Postal::save($input));
    $bad=$input;$bad['postal_revision']='1';$bad['provider']='https://internal/';$reject(fn()=>Postal::save($bad));
    $field=static fn($id,$type='text')=>['id'=>$id,'type'=>$type,'label'=>$id,'help'=>'','options'=>[],'required'=>false];
    $fields=[$field('zip'),$field('city'),$field('state'),$field('country')];$fields[0]['postalLookup']=['city'=>'city','state'=>'state','country'=>'country'];
    $schema=Apps::validateSchema(['name'=>'Address','description'=>'','fields'=>$fields]);$check($schema['fields'][0]['postalLookup']===$fields[0]['postalLookup'],'Binding lost during schema save');
    $bad=$fields;$bad[0]['postalLookup']['state']='missing';$reject(fn()=>Postal::validateBindings($bad));
    $bad=$fields;$bad[0]['postalLookup']['state']='city';$reject(fn()=>Postal::validateBindings($bad));
    $bad=$fields;$bad[0]['type']='number';$reject(fn()=>Postal::validateBindings($bad));
    $bad=$fields;$bad[0]['postalLookup']['endpoint']='http://internal';$reject(fn()=>Postal::validateBindings($bad));
    $answers=Apps::validateAnswers($schema,['zip'=>'00901','city'=>'Example','state'=>'PR','country'=>'USA'],true);$check($answers['zip']==='00901','Leading ZIP zero lost');
    $draft=['name'=>'Postal fixture','url'=>'https://postal.example.com/{country}?zip={zip}','auth'=>'header','header'=>'X-API-Key','secret'=>'fixture-private-token','results'=>'/places','city'=>'/address/city','state'=>'/code','stateName'=>'/name'];
    $provider=Providers::normalize($draft);
    $resolve=static fn($host)=>$host==='postal.example.com'?['8.8.8.8']:[];
    $transport=static function($url,$host,$ip,$settings)use($check){
        $check($url==='https://postal.example.com/US?zip=00901'&&$host==='postal.example.com'&&$ip==='8.8.8.8','Request did not use resolved address or ZIP/country substitutions');
        $check($settings['secret']==='fixture-private-token','Configured key did not reach the server transport');
        return ['status'=>200,'body'=>'{"places":[{"address":{"city":"Example"},"code":"pr","name":"Puerto Rico"}]}'];
    };
    $check(Providers::lookup($provider,'00901-1234',$transport,$resolve)===[['city'=>'Example','state'=>'PR','stateName'=>'Puerto Rico']],'Test did not map normalized places');
    $reject(fn()=>Providers::lookup(array_replace($provider,['city'=>'/missing']),'00901',$transport,$resolve));
    $reject(fn()=>Providers::lookup($provider,'00901',static fn()=>['status'=>200,'body'=>'{"places":[{"address":{"city":"fixture-private-token"},"code":"PR","name":"Puerto Rico"}]}'],$resolve));
    foreach(['127.0.0.1','10.0.0.1','100.127.0.1','169.254.169.254','224.0.0.1','::1'] as $address)$check(!Providers::publicIp($address),'Non-public IP accepted');
    foreach(['http://postal.example.com/{zip}','https://postal.example.com:444/{zip}','https://postal.example.com/{zip}#fragment','https://postal.example.com/{zip}/{other}','https://postal.example.com/path'] as $url){
        $reject(fn()=>Providers::normalize(array_replace($draft,['url'=>$url])));
    }
    $check(Providers::normalize(array_replace($draft,['secret'=>'']),$provider)===$provider,'Edit lost an existing credential');
    $reject(fn()=>Providers::normalize(array_replace($draft,['url'=>'https://different.example.com/{zip}','secret'=>'']),$provider));
    $id=Providers::save('',$provider,1);
    $check(!array_key_exists('secret',Providers::display(Postal::settings()['providers'][$id])),'Admin definition exposed its key');
    $check(Postal::settings()['provider']==='zippopotamus','Adding a provider switched the school before approval');
    Postal::save(array_replace($input,['postal_revision'=>'2','provider'=>$id]));
    $public=Postal::publicSettings();
    $check($public['provider']===$id&&$public['custom']&&!isset($public['providers'])&&!isset($public['secret']),'Public settings revealed a private provider definition');
    Providers::save($id,array_replace($provider,['name'=>'Edited postal fixture']),3);
    $check(Postal::settings()['provider']===$id&&Postal::publicSettings()['providerName']==='Edited postal fixture','Editing the provider broke the school selection');
    $check(Apps::validateSchema($schema)['fields'][0]['postalLookup']===$fields[0]['postalLookup'],'Switching providers changed existing form bindings');
    file_put_contents($dir.'/postal.json','invalid');$reject(fn()=>Postal::settings());$check(!Postal::publicSettings()['enabled'],'Broken settings blocked manual entry');
    echo "Postal settings passed: school persistence, custom mappings and credentials, provider switching, stale writes, form bindings, leading zeros and manual fallback.\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);putenv('CRM_POSTAL_STORE');}
