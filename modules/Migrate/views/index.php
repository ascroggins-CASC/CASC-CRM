<?php $files = glob(dirname(__DIR__, 3) . '/migrations/*.sql') ?: []; sort($files); ?>
<div class="page-head"><div><p class="eyebrow">ADMINISTRATION</p><h1>Database migrations</h1><p class="muted intro">Track database changes in a predictable, numbered sequence.</p></div><span class="preview-label">Admin only</span></div>
<div class="notice">MariaDB is not connected. Migration execution is disabled, and no applied status is inferred.</div>
<section class="card"><div class="card-head"><h2>Migration files</h2><button class="btn" disabled>Apply pending (not connected)</button></div>
<?php if ($files === []): ?><div class="empty-state"><h2>No migration files yet</h2><p class="muted">Numbered SQL files in the project’s migrations folder will appear here.</p></div><?php else: ?><div class="table-wrap"><table class="table"><thead><tr><th scope="col">File</th><th scope="col">Database status</th></tr></thead><tbody><?php foreach ($files as $file): ?><tr><td><code><?= e(basename($file)) ?></code></td><td><?= badge('Not connected') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
