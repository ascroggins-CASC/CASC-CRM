<?php
declare(strict_types=1);
// Explicit native-only backfill of the four validation-list history fields.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/Core/WorkspaceConfiguration.php';
use App\Core\WorkspaceConfiguration as Config;

try {
    if (!Config::available()) { throw new RuntimeException('Shared workspace configuration must already exist.'); }
    $_SESSION = [];
    Config::load();
    $before = $_SESSION['validation_lists'];
    $timestamp = gmdate('Y-m-d\TH:i:s\Z');
    $actor = ['id'=>null, 'name'=>'Admin'];
    $backup = Config::path() . '.before-history-backfill-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.bak';
    if (!copy(Config::path(), $backup) || hash_file('sha256', $backup) !== hash_file('sha256', Config::path())) {
        throw new RuntimeException('Configuration backup could not be verified; no lists were changed.');
    }
    foreach ($_SESSION['validation_lists'] as &$list) {
        $list['createdAt'] = $timestamp;
        $list['createdBy'] = $actor;
        $list['modifiedAt'] = $timestamp;
        $list['modifiedBy'] = $actor;
        $list['revision']++;
    }
    unset($list);
    Config::commit();
    Config::load();
    foreach ($before as $id => $original) {
        $saved = $_SESSION['validation_lists'][$id];
        if ($saved['createdAt'] !== $timestamp || $saved['modifiedAt'] !== $timestamp || $saved['createdBy'] !== $actor || $saved['modifiedBy'] !== $actor) {
            throw new RuntimeException('Saved history verification failed. Backup: ' . $backup);
        }
        foreach (['createdAt','createdBy','modifiedAt','modifiedBy','revision'] as $key) { unset($saved[$key], $original[$key]); }
        if ($saved !== $original) { throw new RuntimeException('A non-history list field changed. Backup: ' . $backup); }
    }
    $local = (new DateTimeImmutable($timestamp))->setTimezone(new DateTimeZone('America/Chicago'));
    echo 'Updated and verified ' . count($before) . ' validation lists. Created and modified: ' . $local->format('M j, Y g:i:s a T') . "; both attributed to Admin.\n";
    echo "Backup: $backup\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'History backfill stopped: ' . $error->getMessage() . "\n"); exit(1);
}
