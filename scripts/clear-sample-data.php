<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/Core/SampleData.php';
use App\Core\SampleData;
$storage = dirname(SampleData::path());
$backup = $storage . '/sample-cleanup-backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
if (!mkdir($backup, 0700)) { throw new RuntimeException('Private cleanup backup could not be created.'); }
ini_set('session.use_cookies','0'); ini_set('session.gc_probability','0'); session_start();
if (file_put_contents(SampleData::path(), "Built-in fictional workspace records are disabled.\n", LOCK_EX) === false) { throw new RuntimeException('Sample seeding could not be disabled.'); }
$changed = 0;
foreach (array_merge(glob($storage . '/staff-sessions-*/sess_*') ?: [], glob($storage . '/demo-sessions/sess_*') ?: [], glob($storage . '/lan-demo-sessions/sess_*') ?: []) as $file) {
    $handle = fopen($file, 'r+');
    if ($handle === false) { throw new RuntimeException('A session could not be opened for cleanup.'); }
    try {
        if (!flock($handle, LOCK_EX)) { throw new RuntimeException('A session could not be locked for cleanup.'); }
        $raw = stream_get_contents($handle); $_SESSION = [];
        if ($raw === false || !session_decode($raw)) { throw new RuntimeException('A session could not be decoded. The original file was retained.'); }
        SampleData::apply(); $clean = session_encode();
        if ($clean === $raw) { continue; }
        $backupFile = $backup . '/' . hash('sha256', $file) . '.session';
        if (file_put_contents($backupFile, $raw, LOCK_EX) === false) { throw new RuntimeException('The private session backup failed. Original records were retained.'); }
        rewind($handle);
        if ($clean === false || fwrite($handle, $clean) !== strlen($clean) || !ftruncate($handle, strlen($clean)) || !fflush($handle)) {
            rewind($handle); fwrite($handle, $raw); ftruncate($handle, strlen($raw)); fflush($handle);
            throw new RuntimeException('Session cleanup failed. The original session was restored and backed up privately.');
        }
        $changed++;
    } finally { fclose($handle); }
}
session_abort();
echo "Built-in sample records removed from $changed saved sessions; future fixture seeding is disabled.\n";
echo "Staff accounts, authentication sessions, forms, validation lists, API settings and manual records were preserved. No Colleague requests were sent.\n";
