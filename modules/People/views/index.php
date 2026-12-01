<div class="page-head"><div><p class="eyebrow"><?= $isAdmin ? 'SHARED CONTACTS' : e(strtoupper($roleLabel)) . ' CONTACTS' ?></p><h1><?= $isAdmin ? 'One person. The whole picture.' : 'The people in your workspace.' ?></h1><p class="muted intro"><?= $isAdmin ? 'A shared record across admissions, scholarships, and recruitment.' : 'Contact details and activity relevant to your department.' ?></p></div><span class="preview-label"><?= count($demo['people']) ?> contacts</span></div>
<section class="card" aria-label="Contact directory"><div class="card-head"><h2>People</h2><span class="muted small">Prospects &amp; applicants</span></div>
    <?php $filterOptions = array_values(array_unique(array_column($demo['people'], 'stage'))); $filterLabel = 'stages'; require dirname(__DIR__, 3) . '/templates/partials-filters.php'; ?>
    <div class="table-wrap"><table class="table"><thead><tr><th scope="col">Name / email</th><th scope="col">Program</th><th scope="col">Entry term</th><th scope="col">Stage</th><th scope="col">Assigned to</th></tr></thead><tbody>
    <?php foreach ($demo['people'] as $personId => $person): ?>
        <tr data-record data-status="<?= e($person['stage']) ?>"><td><?= person_link($person, $personId) ?><span class="muted small block"><?= e($person['email']) ?></span></td><td><?= e($person['program']) ?></td><td class="nowrap"><?= e($person['term']) ?></td><td><?= badge($person['stage']) ?></td><td class="nowrap"><?= e($person['owner']) ?></td></tr>
    <?php endforeach; ?>
    <?php if ($demo['people'] === []): ?><tr><td colspan="5" class="record-detail muted">No people yet.</td></tr><?php endif; ?></tbody></table></div><p class="filter-empty" data-filter-empty hidden>No contacts match. Try another search or stage.</p>
</section>
