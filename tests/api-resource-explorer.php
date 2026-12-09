<?php
declare(strict_types=1);
namespace App\Modules\ApiConfig {
    // Synthetic transport; this standalone suite never loads private configuration or performs HTTP.
    final class ApiConnections {
        public const DEFAULT = 'ethos-default';
        public static array $calls = [];
        public static string $revision = 'fixture-v1';
        public static function revision(string $connection = self::DEFAULT): string { return self::$revision; }
        public static function run(string $action, string $resource = '', string $connection = self::DEFAULT): array {
            self::$calls[] = [$action, $resource, $connection];
            if ($action === 'resources') { return ['success' => true, 'message' => '', 'data' => [['name' => 'Colleague API Test', 'resources' => [
                ['name' => 'academic-periods', 'versions' => ['v16.1.0', 'v16']],
                ['name' => 'student-types', 'versions' => [['version' => 'v7', 'representation' => 'application/vnd.hedtech.integration.v7+json']]],
            ]]]]; }
            return ['success' => true, 'message' => '', 'data' => array_fill(0, 25, ['id' => 'synthetic', 'code' => 'FIRST', 'title' => '<script>literal</script>', 'password' => 'DO_NOT_SHOW',
                'details' => ['token' => 'DO_NOT_SHOW', 'safe' => true], 'longText' => str_repeat('é', 1000)]), 'total' => '100', 'mediaType' => 'application/json'];
        }
    }
}
namespace {
    require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
    require_once dirname(__DIR__) . '/modules/ValidationLists/EthosReferenceData.php';
    require dirname(__DIR__) . '/modules/ValidationLists/ApiResourceExplorer.php';
    use App\Modules\ValidationLists\ApiResourceExplorer as Explorer;
    use App\Modules\ApiConfig\ApiConnections as Transport;
    $_SESSION = [];
    $expect = static function ($ok, $message) { if (!$ok) { throw new \RuntimeException($message); } };
    \App\Modules\ValidationLists\DemoValidationLists::seed();
    $_SESSION['validation_lists']['locations']=['id'=>'locations','name'=>'Locations','source'=>'api','connection'=>'ethos-default','resource'=>'sites','mapping'=>['code'=>'/code','label'=>'/title'],'items'=>[]];
    $_SESSION['validation_lists']['other_locations']=['id'=>'other_locations','name'=>'Other campus sites','source'=>'api','connection'=>'api_other','resource'=>'other-sites','mapping'=>['code'=>'/code','label'=>'/title'],'items'=>[]];
    $configured=Explorer::configuredResources('ethos-default');
    $expect(in_array('sites',array_column($configured,'name'),true),'Configured resource missing from fallback');
    $expect(!in_array('other-sites',array_column($configured,'name'),true),'Another connection leaked into fallback');
    $expect(Transport::$calls===[],'Rendering configured options called the API');
    $catalog = Explorer::catalog();
    $expect(array_column($catalog['resources'], 'name') === ['academic-periods', 'student-types'], 'Discovery did not normalize resource names');
    $expect($catalog['resources'][0]['versions'] === ['16.1.0', '16'], 'Versions not extracted/sorted');
    Explorer::catalog(); $expect(count(Transport::$calls) === 1, 'Catalog cache missed');
    $filtered = Explorer::catalog(false, 'ethos-default', 'TyPe');
    $expect(array_column($filtered['resources'], 'name') === ['student-types'] && $filtered['totalResources'] === 2 && $filtered['matchedResources'] === 1, 'Case-insensitive contains search failed');
    $filtered = Explorer::catalog(false, 'ethos-default', '%CADEM%');
    $expect(array_column($filtered['resources'], 'name') === ['academic-periods'], 'Wildcard-wrapped search failed');
    $expect(Explorer::catalog(false, 'ethos-default', 'no-match')['resources'] === [], 'Empty matches were not reported');
    $expect(count(Explorer::catalog()['resources']) === 2 && count(Transport::$calls) === 1, 'Search altered the cached catalog or called the API');
    $preview = Explorer::preview('student-types', '7');
    $expect(Transport::$calls[1][2] === 'ethos-default', 'Preview did not use its connection');
    $expect(in_array('/code', $preview['fields'], true) && in_array('/details/safe', $preview['fields'], true), 'Mapping fields missing');
    $expect($preview['fieldRows'][0] === ['/details/safe' => 'true'], 'Nested scalar preview values were not preserved or were not redacted');
    $expect($preview['fieldValues']['/details/safe'] === ['true'], 'Distinct nested boolean values missing');
    $expect(count($preview['rows']) === 20 && $preview['total'] === '100', 'Preview cap/total incorrect');
    $expect(!in_array('password', $preview['columns'], true) && !str_contains(json_encode($preview), 'DO_NOT_SHOW'), 'Sensitive fields leaked');
    $expect($preview['rows'][0]['title'] === '<script>literal</script>', 'Preview changed literal text');
    $expect(preg_match('//u', $preview['rows'][0]['longText']) === 1 && strlen($preview['rows'][0]['longText']) < 1510, 'UTF-8 excerpt invalid');
    Explorer::preview('student-types', '7'); $expect(count(Transport::$calls) === 2, 'Preview cache missed');
    Explorer::preview('student-types', '999'); $expect(count(Transport::$calls) === 2, 'Explicit version was not ignored');
    foreach ([['../persons', ''], ['not-discovered', '']] as [$resource, $version]) {
        $rejected = false; try { Explorer::preview($resource, $version); } catch (\RuntimeException) { $rejected = true; }
        $expect($rejected, 'Unlisted resource or version accepted');
    }
    $expect(count(Transport::$calls) === 2, 'Invalid selection triggered HTTP');
    Explorer::catalog(true); $expect(count(Transport::$calls) === 3, 'Explicit resource reload ignored');
    Transport::$revision = 'fixture-v2'; Explorer::catalog();
    $expect(count(Transport::$calls) === 4, 'Configuration change did not invalidate discovery');
    $before = count(Transport::$calls);
    Explorer::catalog(false, 'api_other');
    Explorer::preview('student-types', '', 'api_other');
    $expect(count(Transport::$calls) === $before + 2 && Transport::$calls[$before][2] === 'api_other' && Transport::$calls[$before + 1][2] === 'api_other', 'Connection switch reused another connection cache or transport');
    Explorer::preview('student-types', '', 'api_other');
    $expect(count(Transport::$calls) === $before + 2, 'Named connection preview cache missed');
    $expect(Explorer::cachedPreview('student-types','api_other') !== null, 'Saved sample not available without transport');
    Explorer::preview('student-types', '', 'api_other', true);
    $expect(count(Transport::$calls) === $before + 3 && Transport::$calls[$before + 2][0] === 'preview', 'Selected resource refresh rediscovered the catalog');
    echo "API explorer checks passed: discovery, versions, bounded previews, caching, config invalidation, sensitive fields, UTF-8, and invalid selections.\n";
}
