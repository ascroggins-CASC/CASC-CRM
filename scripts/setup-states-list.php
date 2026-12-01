<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/modules/Applications/DemoApplications.php';
require dirname(__DIR__).'/src/Core/WorkspaceConfiguration.php';
use App\Core\WorkspaceConfiguration as Config;
use App\Modules\ValidationLists\DemoValidationLists as Lists;

// USPS Publication 28, Appendix B: https://pe.usps.com/text/pub28/28apb.htm
// 50 states, District of Columbia and five U.S. territories. Postal codes are saved, names displayed.
$states=[
    'AL'=>'Alabama','AK'=>'Alaska','AS'=>'American Samoa','AZ'=>'Arizona','AR'=>'Arkansas',
    'CA'=>'California','CO'=>'Colorado','CT'=>'Connecticut','DE'=>'Delaware','DC'=>'District of Columbia',
    'FL'=>'Florida','GA'=>'Georgia','GU'=>'Guam','HI'=>'Hawaii','ID'=>'Idaho','IL'=>'Illinois',
    'IN'=>'Indiana','IA'=>'Iowa','KS'=>'Kansas','KY'=>'Kentucky','LA'=>'Louisiana','ME'=>'Maine',
    'MD'=>'Maryland','MA'=>'Massachusetts','MI'=>'Michigan','MN'=>'Minnesota','MS'=>'Mississippi',
    'MO'=>'Missouri','MT'=>'Montana','NE'=>'Nebraska','NV'=>'Nevada','NH'=>'New Hampshire',
    'NJ'=>'New Jersey','NM'=>'New Mexico','NY'=>'New York','NC'=>'North Carolina','ND'=>'North Dakota',
    'MP'=>'Northern Mariana Islands','OH'=>'Ohio','OK'=>'Oklahoma','OR'=>'Oregon','PA'=>'Pennsylvania',
    'PR'=>'Puerto Rico','RI'=>'Rhode Island','SC'=>'South Carolina','SD'=>'South Dakota',
    'TN'=>'Tennessee','TX'=>'Texas','UT'=>'Utah','VT'=>'Vermont','VI'=>'U.S. Virgin Islands',
    'VA'=>'Virginia','WA'=>'Washington','WV'=>'West Virginia','WI'=>'Wisconsin','WY'=>'Wyoming',
];
try{
    if(!Config::available())throw new RuntimeException('Initialize shared workspace configuration before adding the States list.');
    $_SESSION=[];Config::load();
    foreach(Lists::all() as $list)if(strcasecmp(trim($list['name']),'States')===0){
        echo 'States list already exists ('.count($list['items'])." choices). No changes made.\n";exit;
    }
    asort($states,SORT_NATURAL|SORT_FLAG_CASE);$items=[];
    foreach($states as $code=>$label)$items[]=['code'=>$code,'label'=>$label,'description'=>'','active'=>true];
    $saved=Lists::save('',['name'=>'States','description'=>'U.S. states, District of Columbia and U.S. territories. Saves the two-letter postal abbreviation, such as OK for Oklahoma.','source'=>'local','resource'=>'','moduleScope'=>'shared','items'=>$items],0);
    Config::commit();
    echo 'States list added: '.count($saved['items'])." choices, using two-letter postal codes. Existing forms were not changed.\n";
}catch(RuntimeException $error){fwrite(STDERR,'States list setup stopped: '.$error->getMessage()."\n");exit(1);}
