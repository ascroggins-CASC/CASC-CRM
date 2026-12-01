<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/modules/Applications/DemoApplications.php';
require dirname(__DIR__) . '/modules/Recruiting/DemoRecruitmentForms.php';
require dirname(__DIR__) . '/modules/ApiConfig/ApiConnections.php';
require dirname(__DIR__) . '/modules/ValidationLists/AdmissionsReferenceSetup.php';
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
use App\Core\WorkspaceConfiguration as Config;
use App\Modules\ApiConfig\ApiConnections as Connections;
use App\Modules\ValidationLists\AdmissionsReferenceSetup as Setup;
use App\Modules\ValidationLists\DemoValidationLists as Lists;
$options = getopt('', ['configure-only', 'connection:']);
$connection = $options['connection'] ?? 'ethos-default';
$failed = false;
try {
    if (!is_string($connection)) { throw new RuntimeException('Choose a valid API connection.'); }
    Connections::requireImportSupport($connection);
    if (!Connections::get($connection)['configured']) { throw new RuntimeException('Save the Ethos connection key before setting up reference lists.'); }
    if (!Config::available()) { throw new RuntimeException('Initialize shared workspace configuration before running this command.'); }
    $_SESSION = []; Config::load();
    $ids = Setup::configure($connection); Config::commit();
    echo "Six Admissions reference lists are linked to the saved Colleague TEST API connection. Existing lists and mappings were preserved.\n";
    if (isset($options['configure-only'])) { echo "Configuration only: no reference choices were fetched.\n"; exit; }
    // Read-only discovery first. Do not continue into six repeated authentication failures.
    $discovery = Connections::run('resources', '', $connection);
    if (!$discovery['success']) { throw new RuntimeException($discovery['message']); }
    $available = array_column($discovery['resources'], 'name');
    foreach ($ids as $resource => $id) {
        if (!in_array($resource, $available, true)) { echo Setup::LISTS[$resource][0] . ": not available to this API connection; linked list retained without an import.\n"; $failed = true; continue; }
        try {
            Config::load();
            $list = Lists::get($id);
            if (!$list || $list['source'] !== 'api' || $list['resource'] !== $resource || ($list['connection'] ?? 'ethos-default') !== $connection) { throw new RuntimeException('List identity changed. Review before importing.'); }
            $connectionRevision = Connections::revision($connection);
            Lists::refresh($id, $list['revision']);
            if (Connections::revision($connection) !== $connectionRevision) { throw new RuntimeException('The API connection changed during fetching. Nothing was committed.'); }
            Config::commit();
            $saved = Lists::get($id);
            echo Setup::LISTS[$resource][0] . ': imported ' . count($saved['items']) . ' choices; ' . count(Lists::active($saved)) . " eligible and visible.\n";
        } catch (RuntimeException $error) { echo Setup::LISTS[$resource][0] . ': import stopped: ' . $error->getMessage() . "\n"; $failed = true; }
    }
    echo "Reference lookup/import only. No Colleague people or applications were created or updated.\n";
    exit($failed ? 1 : 0);
} catch (RuntimeException $error) { fwrite(STDERR, 'Reference setup stopped: ' . $error->getMessage() . "\n"); exit(1); }
