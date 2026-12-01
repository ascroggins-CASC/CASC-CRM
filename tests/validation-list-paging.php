<?php
declare(strict_types=1);
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
use App\Modules\Applications\DemoApplications as Apps;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$_SESSION = [];
Apps::seed(require dirname(__DIR__) . '/src/Demo/data.php');
$check = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$reject = static function(callable $action): void { try { $action(); } catch (RuntimeException) { return; } throw new RuntimeException('Invalid page/edit accepted'); };
$list = ['id'=>'test_schools','name'=>'Synthetic schools','description'=>'','source'=>'api','resource'=>'educational-institutions','connection'=>'ethos-default','revision'=>1,'syncedAt'=>'2026-11-18T00:00:00Z',
    'mapping'=>['code'=>'/id','label'=>'/title','description'=>'','active'=>'','activeValue'=>''],'items'=>[]];
for ($i=0;$i<44140;$i++) { $list['items'][] = ['code'=>sprintf('10000000-0000-4000-8000-%012d',$i),'label'=>sprintf('Synthetic school %05d',$i),'description'=>'Original help','active'=>true,'eligible'=>true]; }
$_SESSION['validation_lists'][$list['id']] = $list;
$editor = Lists::listEditorData($list);
$check(count($editor['items']) === 50 && $editor['pagination']['total'] === 44140, 'Initial editor payload was unbounded');
$check(strlen(json_encode($editor)) < 20000, 'Initial editor payload too large');
$page = Lists::choicePage($list, ['page'=>'2','revision'=>'1']);
$check(count($page['items']) === 50 && $page['items'][0]['code'] !== $editor['items'][0]['code'], 'Page navigation repeated rows');
$matches = Lists::choicePage($list, ['query'=>'school 00042']);
$check($matches['matches'] === 1 && $matches['items'][0]['label'] === 'Synthetic school 00042', 'Search failed');
$check(Lists::choicePage($list, ['query'=>'missing'])['items'] === [], 'No-match search returned choices');
$reject(fn()=>Lists::choicePage($list, ['revision'=>'0']));
$reject(fn()=>Lists::choicePage($list, ['page'=>'-1']));
$input = $editor; unset($input['items']);
$input['itemEdits'] = [['code'=>$list['items'][42]['code'],'description'=>'Edited help <literal>','active'=>false]];
$expanded = Lists::expandItemEdits($list['id'], $input, 1);
$check(count($expanded['items']) === 44140 && $expanded['items'][43] === $list['items'][43], 'Unseen choices were lost');
$saved = Lists::save($list['id'], $expanded, 1);
$check(count($saved['items']) === 44140 && !$saved['items'][42]['active'] && $saved['items'][42]['description'] === 'Edited help <literal>', 'Page edits were not saved');
$check($saved['items'][42]['label'] === $list['items'][42]['label'] && $saved['items'][42]['eligible'], 'Source metadata changed');
$reject(fn()=>Lists::expandItemEdits($list['id'], $input, 1));
$input['itemEdits'][0]['label'] = 'Forged source label';
$reject(fn()=>Lists::expandItemEdits($list['id'], $input, 2));
echo "List paging passed: 44,140 rows, bounded initial/search pages, revision checks, patch saves and source ownership. Peak memory: " . round(memory_get_peak_usage(true)/1048576) . " MB.\n";
