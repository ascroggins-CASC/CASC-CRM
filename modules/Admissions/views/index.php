<?php $records = \App\Modules\Applications\DemoApplications::records(); ?>
<div class="page-head"><div><p class="eyebrow">ADMISSIONS WORKSPACE</p><h1>Admissions</h1><p class="muted intro">Create a draft, pick up where you left off, and review saved applications.</p></div><a class="btn btn-primary" href="<?= e(page_url('application-start')) ?>" data-application-chooser aria-haspopup="dialog" aria-controls="new-application-dialog"><?= icon('plus') ?> New application</a></div>
<section class="stat-grid overview-stats" aria-label="Admissions overview"><?php foreach(['Applications'=>count($records),'Drafts'=>count(array_filter($records,static fn($record)=>$record['status']==='Draft')),'Ready for review'=>count(array_filter($records,static fn($record)=>$record['status']==='Ready for review'))] as $metric=>$value): ?><a class="card stat stat-link" href="#admissions-applications"><span class="stat-label"><?= e($metric) ?></span><div class="stat-value"><?= $value ?></div><p class="muted small">Current sign-in session</p></a><?php endforeach; ?></section>
<?php $summaryArea='Admissions';require dirname(__DIR__,3).'/templates/module-work-summary.php'; ?>


<dialog id="new-application-dialog" class="profile-dialog" aria-labelledby="new-application-title">
    <div class="profile-dialog-head"><h2 id="new-application-title">New application</h2><button type="button" class="icon-btn" data-chooser-close aria-label="Close application chooser"><?= icon('close') ?></button></div>
    <?php require dirname(__DIR__, 3) . '/templates/application-chooser.php'; ?>
</dialog>
<section class="card" id="admissions-applications" aria-label="Saved applications"><div class="card-head"><h2>Applications <span class="count-pill"><?= count($records) ?></span></h2><span class="muted small">Current sign-in session</span></div>
    <?php $filterOptions = ['Draft', 'Ready for review']; require dirname(__DIR__, 3) . '/templates/partials-filters.php'; ?>
    <div class="table-wrap"><table class="table"><thead><tr><th scope="col">Applicant</th><th scope="col">Application</th><th scope="col">Status</th><th scope="col">Updated</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead><tbody>
    <?php foreach (array_reverse($records, true) as $record): ?>
        <tr data-record data-status="<?= e($record['status']) ?>"><td><a class="person-link" href="<?= e(page_url('application-edit', $record['id'])) ?>"><?= e($record['name']) ?></a><span class="muted small block"><?= e($record['email'] ?: 'Email not entered') ?></span></td><td><?= e($record['schema']['name']) ?><span class="muted small block"><?= e($record['id']) ?></span></td><td><?= badge($record['status']) ?></td><td class="muted small nowrap"><?= e($record['updated']) ?></td><td><a class="btn" href="<?= e(page_url('application-edit', $record['id'])) ?>" aria-label="Edit application for <?= e($record['name']) ?>"><?= icon('edit') ?> Edit</a></td></tr>
    <?php endforeach; ?>
    <?php if ($records === []): ?><tr><td colspan="5" class="record-detail muted">No applications yet. Choose New application to begin.</td></tr><?php endif; ?></tbody></table></div><p class="filter-empty" data-filter-empty hidden>No applications match your search or status.</p>
</section>
