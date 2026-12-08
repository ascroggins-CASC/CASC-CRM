<?php
$files = glob(dirname(__DIR__, 3) . '/migrations/*.sql') ?: [];
sort($files);
$journal = $databaseCheck['journal'] ?? null;
?>
<div class="page-head">
    <div><p class="eyebrow">Administration</p><h1>Database migrations</h1></div>
    <form method="post" action="<?= e(page_url('migrations')) ?>">
        <input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
        <button class="btn btn-primary" name="action" value="check-database" type="submit">Check database connection</button>
    </form>
</div>
<?php if (isset($databaseCheck)): ?>
    <p class="notice" role="status"><?= e($databaseCheck['message']) ?></p>
<?php endif; ?>
<section class="card">
    <div class="card-head"><h2>Migration files</h2><span class="muted small">Read-only status</span></div>
    <?php if ($files === []): ?>
        <div class="empty-state"><h2>No migration files found</h2></div>
    <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th scope="col">File</th><th scope="col">Database status</th></tr></thead>
            <tbody>
            <?php foreach ($files as $file):
                $name = basename($file);
                $status = 'Not checked';
                if (isset($databaseCheck)) {
                    $status = 'Unavailable';
                    if ($journal !== null) {
                        $status = 'Not recorded';
                        if (isset($journal[$name])) {
                            $sql = @file_get_contents($file);
                            $status = $sql === false ? 'File unreadable' :
                                (hash_equals($journal[$name], hash('sha256', str_replace("\r\n", "\n", $sql))) ? 'Applied' : 'Checksum mismatch');
                        }
                    }
                }
            ?>
                <tr><td><code><?= e($name) ?></code></td><td><?= badge($status) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
