<?php
declare(strict_types=1);
namespace App\Modules\ApiConfig;
require_once __DIR__.'/PostalLookup.php';

/** Declarative HTTPS GET adapters. No code, shell expressions or arbitrary response execution. */
final class CustomPostalProviders
{
    public static function normalize(array $input,?array $previous=null): array
    {
        $text=static function($value,int $limit,bool $required=true):string{
            if(!is_string($value)||strlen($value)>$limit||preg_match('/[\x00-\x1f\x7f]/',$value)||($required&&trim($value)===''))throw new \RuntimeException('Use valid single-line provider settings within the field limits.',422);
            return trim($value);
        };
        $name=$text($input['name']??'',120);$url=$text($input['url']??'',2000);
        if(!preg_match('~\Ahttps://((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63})(?::443)?([/?][^#]*)\z~i',$url,$urlParts)
            ||preg_match('/[\x00-\x20\x7f]/',$url)||str_contains($url,'\\')||!str_contains($urlParts[2],'{zip}')
            ||strpbrk(str_replace(['{zip}','{country}'],'',$urlParts[2]),'{}')!==false){
            throw new \RuntimeException('Use a public HTTPS URL with {zip} in its path or query. Optional {country} is supported. Use the authentication fields for credentials.',422);
        }
        $host=$urlParts[1];
        if(strlen($host)>253||preg_match('/\.(?:localhost|local|internal|test|invalid|example)$/iD',$host))throw new \RuntimeException('Use a public provider hostname.',422);
        $auth=$input['auth']??'none';if(!in_array($auth,['none','bearer','header'],true))throw new \RuntimeException('Choose no authentication, Bearer token, or API-key header.',422);
        $header=$auth==='header'?$text($input['header']??'',80):'';
        if($auth==='header'&&(!preg_match('/^[A-Za-z][A-Za-z0-9-]{0,79}$/D',$header)||in_array(strtolower($header),['host','cookie','authorization','connection','content-length','transfer-encoding','proxy-authorization','accept-encoding'],true)))throw new \RuntimeException('Choose a dedicated API-key header, such as X-API-Key.',422);
        $secret=$input['secret']??'';if(!is_string($secret)||strlen($secret)>4000||preg_match('/[\x00-\x20\x7f]/',$secret))throw new \RuntimeException('Use a token without spaces or control characters.',422);
        if($secret===''&&$previous&&$previous['auth']===$auth&&($previous['header']??'')===$header)$secret=$previous['secret']??'';
        if($auth==='none')$secret='';elseif($secret==='')throw new \RuntimeException('Enter the provider token or key.',422);
        // Do not carry a retained secret to a different origin without explicitly re-entering it.
        if($secret!==''&&($input['secret']??'')===''&&$previous&&strcasecmp((string)parse_url($previous['url'],PHP_URL_HOST),$host)!==0)throw new \RuntimeException('Re-enter the key when changing the provider hostname.',422);
        $mapping=[];
        foreach(['results','city','state','stateName'] as $key){
            $pointer=$text($input[$key]??'',240,in_array($key,['city','state'],true));
            if($pointer!==''&&($pointer[0]!=='/'||preg_match('/~(?![01])/',$pointer)||substr_count($pointer,'/')>10))throw new \RuntimeException('Response mappings use JSON pointers, such as /places or /address/city.',422);
            $mapping[$key]=$pointer;
        }
        return ['name'=>$name,'url'=>$url,'auth'=>$auth,'header'=>$header,'secret'=>$secret]+$mapping;
    }
    public static function display(array $provider): array
    {
        $result=$provider;unset($result['secret']);$result['keyConfigured']=($provider['secret']??'')!=='';return $result;
    }
    public static function save(string $id,array $provider,int $revision): string
    {
        if($id!==''&&!preg_match('/^postal_[a-f0-9]{16}$/D',$id))throw new \RuntimeException('Choose a saved provider.',422);
        $savedId=$id?:'postal_'.bin2hex(random_bytes(8));
        PostalLookup::mutate($revision,static function($settings)use($id,$savedId,$provider){
            if($id!==''&&!isset($settings['providers'][$id]))throw new \RuntimeException('Provider not found.',404);
            if($id===''&&count($settings['providers']??[])>=20)throw new \RuntimeException('Use at most 20 custom providers.',422);
            $settings['providers'][$savedId]=$provider;return $settings;
        });return $savedId;
    }
    public static function publicIp(string $ip): bool
    {
        $flags=FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE;
        if(defined('FILTER_FLAG_GLOBAL_RANGE'))$flags|=FILTER_FLAG_GLOBAL_RANGE;
        return filter_var($ip,FILTER_VALIDATE_IP,$flags)!==false&&(int)explode('.',$ip)[0]<224&&!self::inSharedRange($ip);
    }
    private static function inSharedRange(string $ip): bool {$parts=explode('.',$ip);return $parts[0]==='100'&&(int)$parts[1]>=64&&(int)$parts[1]<=127;}
    private static function pointer(mixed $data,string $pointer): mixed
    {
        if($pointer==='')return $data;
        foreach(explode('/',substr($pointer,1)) as $part){$part=str_replace(['~1','~0'],['/','~'],$part);if(!is_array($data)||!array_key_exists($part,$data))return null;$data=$data[$part];}return $data;
    }
    public static function parse(array $provider,mixed $data): array
    {
        $rows=self::pointer($data,$provider['results']);if(!is_array($rows))throw new \RuntimeException('The results mapping did not find a JSON object or array.',422);
        if(!array_is_list($rows))$rows=[$rows];if(count($rows)>100)throw new \RuntimeException('The provider returned too many places. Refine its URL.',422);
        $places=[];$seen=[];
        foreach($rows as $row){
            $city=self::pointer($row,$provider['city']);$state=self::pointer($row,$provider['state']);$name=$provider['stateName']!==''?self::pointer($row,$provider['stateName']):$state;
            if(!is_string($city)||trim($city)===''||strlen($city)>160||!is_string($state)||!preg_match('/^[A-Za-z]{2}$/D',$state)||!is_string($name)||trim($name)===''||strlen($name)>160||preg_match('/[\x00-\x1f]/',$city.$name))throw new \RuntimeException('Check the city, two-letter state code and optional state-name mappings.',422);
            $key=trim($city).'|'.strtoupper($state);if(isset($seen[$key]))continue;$seen[$key]=true;$places[]=['city'=>trim($city),'state'=>strtoupper($state),'stateName'=>trim($name)];
        }return $places;
    }
    public static function lookupRequest(array $input, bool $testing = false): array
    {
        $settings = PostalLookup::settings();
        if (!$settings['enabled'] && !$testing) {
            throw new \RuntimeException('Postal lookup is disabled. Enter the address manually.', 422);
        }
        if (!is_string($input['revision'] ?? null) || (string) $settings['revision'] !== $input['revision']) {
            throw new \RuntimeException('Postal settings changed. Refresh this page.', 409);
        }
        $providerId = $testing ? ($input['provider'] ?? $settings['provider']) : $settings['provider'];
        if (!is_string($providerId) || !isset($settings['providers'][$providerId])) {
            throw new \RuntimeException('Choose a saved custom provider.', 422);
        }
        if (($input['country'] ?? '') !== 'US' || !is_string($input['zip'] ?? null)
            || !preg_match('/\A[0-9]{5}(?:-[0-9]{4})?\z/', $input['zip'])) {
            throw new \RuntimeException('Use a U.S. ZIP code.', 422);
        }
        $now = time();
        $rate = $_SESSION['postal_lookup_rate'] ?? ['at' => $now, 'count' => 0];
        if ($now - $rate['at'] >= 60) { $rate = ['at' => $now, 'count' => 0]; }
        if ($rate['count'] >= 30) { throw new \RuntimeException('Wait a minute or enter the address manually.', 429); }
        $rate['count']++;
        $_SESSION['postal_lookup_rate'] = $rate;
        session_write_close();
        return self::lookup($settings['providers'][$providerId], $input['zip']);
    }

    public static function lookup(array $provider,string $zip,?callable $transport=null,?callable $resolve=null): array
    {
        if(!preg_match('/^\d{5}(?:-\d{4})?$/D',$zip))throw new \RuntimeException('Enter a five-digit U.S. ZIP or ZIP+4.',422);
        $url=str_replace(['{zip}','{country}'],[substr($zip,0,5),'US'],$provider['url']);$host=(string)parse_url($url,PHP_URL_HOST);
        $ips=$resolve?$resolve($host):gethostbynamel($host);
        if(!is_array($ips)||!$ips)throw new \RuntimeException('The provider hostname could not be resolved.',422);
        foreach($ips as $ip)if(!is_string($ip)||!self::publicIp($ip))throw new \RuntimeException('The provider must resolve only to public IPv4 addresses.',422);
        $response=$transport?$transport($url,$host,$ips[0],$provider):self::fetch($url,$host,$ips[0],$provider);
        if(!is_array($response)||!is_int($response['status']??null)||!is_string($response['body']??null)||strlen($response['body'])>65536)throw new \RuntimeException('The provider returned an invalid or oversized response.',422);
        if($response['status']===404)return [];
        if($response['status']!==200)throw new \RuntimeException('Provider request failed (HTTP '.$response['status'].'). Check its credentials and URL.',422);
        try{$data=json_decode($response['body'],true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \RuntimeException('The provider did not return valid JSON.',422);}
        $places=self::parse($provider,$data);
        $secret=$provider['secret'];
        if($secret!==''){
            foreach($places as $place){
                foreach($place as $value){
                    if(str_contains($value,$secret))throw new \RuntimeException('The provider returned its credential in a mapped result. Check the response mappings.',422);
                }
            }
        }
        return $places;
    }
    private static function fetch(string $url,string $host,string $ip,array $provider): array
    {
        $binary=PHP_OS_FAMILY==='Windows'?(getenv('SystemRoot')?:'C:\\Windows').'\\System32\\curl.exe':'/usr/bin/curl';
        if(!is_file($binary)||!function_exists('proc_open'))throw new \RuntimeException('The server needs native curl to use custom postal providers.',503);
        $quote=static fn($value)=>'"'.str_replace(['\\','"'],['\\\\','\\"'],$value).'"';
        $config="silent\nshow-error\nrequest = \"GET\"\nproto = \"=https\"\nconnect-timeout = 3\nmax-time = 6\nmax-filesize = 65536\nmax-redirs = 0\nnoproxy = \"*\"\n";
        $config.='url = '.$quote($url)."\nresolve = ".$quote($host.':443:'.$ip)."\nheader = \"Accept: application/json\"\nheader = \"Accept-Encoding: identity\"\nwrite-out = \"\\n%{http_code}\"\n";
        if($provider['auth']!=='none')$config.='header = '.$quote(($provider['auth']==='bearer'?'Authorization: Bearer ':$provider['header'].': ').$provider['secret'])."\n";
        $pipes=[];$process=proc_open([$binary,'--disable','--globoff','--config','-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new \RuntimeException('The provider request could not start.',503);
        fwrite($pipes[0],$config);fclose($pipes[0]);$output=stream_get_contents($pipes[1],66000);stream_get_contents($pipes[2],8192);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        // Never expose curl diagnostics: upstream URLs or errors can contain credentials.
        if($exit!==0||!is_string($output)||!preg_match('/\n(\d{3})$/D',$output,$matches))throw new \RuntimeException('The provider request could not complete securely. Check the URL, TLS certificate and server connectivity.',422);
        return ['status'=>(int)$matches[1],'body'=>substr($output,0,-4)];
    }
}
