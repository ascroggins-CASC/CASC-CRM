<?php
declare(strict_types=1);
namespace App\Modules\ApiConfig;

/** School-owned service preferences; provider URLs and response adapters are registered in postal-lookup.js. */
final class PostalLookup
{
    public const DEFAULTS=['revision'=>0,'enabled'=>false,'provider'=>'zippopotamus','countries'=>['US'],'behavior'=>'suggest'];
    public static function path(): string {return getenv('CRM_POSTAL_STORE')?:((getenv('CRM_STAFF_STORE')?dirname(getenv('CRM_STAFF_STORE')):dirname(__DIR__,2).'/storage').'/postal-lookup.json');}
    public static function settings(): array
    {
        if(!is_file(self::path()))return self::DEFAULTS;
        try{
            $data=json_decode((string)file_get_contents(self::path()),true,16,JSON_THROW_ON_ERROR);
            if(!is_array($data)||!is_int($data['revision']??null)||!is_bool($data['enabled']??null)||!is_string($data['provider']??null)||($data['provider']!=='zippopotamus'&&!isset($data['providers'][$data['provider']]))||($data['countries']??null)!==['US']||!in_array($data['behavior']??null,['suggest','fill_blank'],true)||!is_array($data['providers']??[]))throw new \RuntimeException();
            return $data;
        }catch(\Throwable){throw new \RuntimeException('Postal lookup settings are unavailable. Manual address entry remains available.',503);}
    }
    public static function publicSettings(): array
    {
        try{
            $data=self::settings();$selected=$data['providers'][$data['provider']]??null;
            return array_intersect_key($data,self::DEFAULTS)+['providerName'=>$selected['name']??'Zippopotam.us','custom'=>$selected!==null];
        }catch(\RuntimeException){return self::DEFAULTS;}
    }
    public static function save(array $input): void
    {
        if(!is_string($input['postal_revision']??null)||!ctype_digit($input['postal_revision'])||!is_string($input['provider']??null)||($input['country']??'')!=='US'||!in_array($input['behavior']??null,['suggest','fill_blank'],true))throw new \RuntimeException('Choose valid postal lookup settings.',422);
        self::mutate((int)$input['postal_revision'],static function($current)use($input){
            if($input['provider']!=='zippopotamus'&&!isset($current['providers'][$input['provider']]))throw new \RuntimeException('Choose a saved lookup provider.',422);
            return array_replace($current,['enabled'=>($input['enabled']??'')==='1','provider'=>$input['provider'],'behavior'=>$input['behavior']]);
        });
    }
    public static function mutate(int $revision,callable $change): array
    {
        $path=self::path();if(!is_dir(dirname($path))&&!mkdir(dirname($path),0700,true)&&!is_dir(dirname($path)))throw new \RuntimeException('Postal settings could not be saved.',503);
        $lock=fopen($path.'.lock','c');if(!$lock)throw new \RuntimeException('Postal settings could not be saved.',503);$tmp=false;
        try{
            if(!flock($lock,LOCK_EX))throw new \RuntimeException('Postal settings are busy.',409);
            $current=self::settings();if($current['revision']!==$revision)throw new \RuntimeException('Postal settings changed. Reload before saving.',409);
            $saved=$change($current);$saved['revision']=$current['revision']+1;$saved['updatedAt']=gmdate('c');
            $tmp=tempnam(dirname($path),'postal-');if(!$tmp||file_put_contents($tmp,json_encode($saved,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false||!rename($tmp,$path))throw new \RuntimeException('Postal settings could not be saved.',503);
            return $saved;
        }finally{if($tmp&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function validateBindings(array $fields): void
    {
        $byId=array_column($fields,null,'id');
        foreach($fields as $field){
            if(!isset($field['postalLookup']))continue;$binding=$field['postalLookup'];
            if($field['type']!=='text'||!is_array($binding)||array_diff(array_keys($binding),['city','state','country']))throw new \App\Modules\Applications\ApplicationValidation(['Postal lookup belongs on a short-text ZIP question.']);
            $used=[$field['id']];
            foreach(['city','state','country'] as $key){
                $id=$binding[$key]??'';
                if(!is_string($id)||($id===''&&$key!=='country')||($id!==''&&(!isset($byId[$id])||!in_array($byId[$id]['type'],['text','select'],true)||in_array($id,$used,true))))throw new \App\Modules\Applications\ApplicationValidation(['Choose distinct city and state questions for postal lookup, and an optional country question.']);
                if($id!=='')$used[]=$id;
            }
        }
    }
}
