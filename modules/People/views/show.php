<?php
$person = $demo['people'][$id];
$externalIdentities = [];
$identityUnavailable = false;
if ($canView('admissions')) {
    require_once dirname(__DIR__) . '/ExternalPersonIdentities.php';
    try { $externalIdentities = (new \App\Modules\People\ExternalPersonIdentities(dirname(__DIR__, 3) . '/storage/person-external-identities.json'))->forPerson($id); }
    catch (\RuntimeException) { $identityUnavailable = true; }
}
?>
<a class="back-link" href="<?= e(page_url('people')) ?>">&larr; All people</a>
<div class="page-head"><div class="profile-heading"><span class="avatar avatar-large" aria-hidden="true"><?= e(implode('', array_map(static fn ($part) => substr($part, 0, 1), explode(' ', $person['name'])))) ?></span><div><p class="eyebrow">SHARED CONTACT · <?= e($id) ?></p><h1><?= e($person['name']) ?></h1><p class="muted intro"><?= e($person['program']) ?> · <?= e($person['term']) ?></p></div></div><?= badge($person['stage']) ?></div>
<div class="profile-grid">
    <?php if ($canView('employment')): ?><section class="card employment-empty"><h2>Employment Outcomes</h2><p class="muted">Employment and follow-up records will use this CRM person's identity after durable storage is connected.</p><a href="<?= e(page_url('employment')) ?>">Open Employment Outcomes</a></section><?php endif; ?>
    <section class="card"><div class="card-head"><h2>Contact information</h2></div><dl class="contact-details"><dt>Email</dt><dd><?= e($person['email']) ?></dd><?php if ($canView('admissions')): ?>
<?php if (isset($person['applicant_profile'])): $profile = $person['applicant_profile']; ?>
<dt>Birth date</dt><dd><?= e($profile['birth_date']) ?></dd>
<dt>Mobile phone</dt><dd><?= e($profile['mobile']) ?><?= $profile['no_sms'] ? ' · Do not send text messages' : '' ?></dd>
<dt>Mailing address</dt><dd><?= e($profile['address']) ?><br>
<?php if ($profile['address_2'] !== ''): ?><?= e($profile['address_2']) ?><br><?php endif; ?>
<?= e(trim(implode(' ', [$profile['city'], $profile['province'], $profile['postal_code']]))) ?><br><?= e($profile['country']) ?></dd>
<?php endif; ?>
<dt>Colleague ID</dt><dd><?php if ($identityUnavailable): ?>Unavailable; contact an administrator.<?php elseif ($externalIdentities === []): ?>Not linked<?php else: ?><?php foreach ($externalIdentities as $external): ?><span class="block"><?= e($external['institutionPersonId']) ?> <span class="muted small">(<?= e($external['connection']) ?>)</span></span><?php endforeach; ?><?php endif; ?></dd>
<?php endif; ?><dt>School</dt><dd><?= e($person['school']) ?></dd><dt>Assigned staff</dt><dd><?= e($person['owner']) ?></dd><dt>Entry term</dt><dd><?= e($person['term']) ?></dd></dl><div class="profile-note"><h2>Staff note</h2><p class="muted"><?= e($person['note']) ?></p></div></section>
    <div class="profile-sections">
        <?php if ($canView('admissions')): ?>
        <section class="card"><div class="card-head"><h2>Admissions</h2><a class="small" href="<?= e(page_url('admissions')) ?>">Work list &rarr;</a></div><div class="record-detail">
            <?php $found = false; foreach ($demo['admissions'] as $record): if ($record['person'] !== $id) { continue; } $found = true; ?>
                <?= badge($record['status']) ?><p class="detail-line">Missing documents: <strong><?= e($record['missing']) ?></strong></p><p class="muted small">Last updated <?= e($record['updated']) ?></p>
            <?php endforeach; if (!$found): ?><p class="muted">No sample admissions application yet.</p><?php endif; ?>
        </div></section>
        <?php endif; ?>
        <?php if ($canView('scholarships')): ?>
        <section class="card"><div class="card-head"><h2>Scholarships</h2><a class="small" href="<?= e(page_url('scholarships')) ?>">Work list &rarr;</a></div><div class="record-detail">
            <?php $found = false; foreach ($demo['scholarships'] as $record): if ($record['person'] !== $id) { continue; } $found = true; ?>
                <h2><?= e($record['fund']) ?></h2><p class="detail-line"><?= badge($record['status']) ?> <span class="muted small">$<?= e(number_format($record['amount'])) ?> proposed</span></p><p class="muted small"><?= e($record['next']) ?></p>
            <?php endforeach; if (!$found): ?><p class="muted">No sample scholarship applications.</p><?php endif; ?>
        </div></section>
        <?php endif; ?>
        <?php if ($canView('recruiting')): ?>
        <section class="card"><div class="card-head"><h2>Recruitment &amp; events</h2></div><div class="record-detail">
            <?php $found = false; foreach ($demo['events'] as $eventId => $event): if (!in_array($id, $event['registrations'], true)) { continue; } $found = true; ?>
                <div class="related-event"><a href="<?= e(page_url('event', $eventId)) ?>"><?= e($event['name']) ?></a><p class="muted small"><?= e($event['date']) ?> · Registered</p></div>
            <?php endforeach; if (!$found): ?><p class="muted">No sample event registrations.</p><?php endif; ?>
        </div></section>
        <?php endif; ?>
        <section class="card"><div class="card-head"><h2>Activity history</h2></div><div class="record-detail">
            <?php $found = false; foreach ($demo['activity'] as $activity): if ($activity['person'] !== $id) { continue; } $found = true; ?>
                <p><?= e($activity['title']) ?></p><p class="muted small"><?= e($activity['time']) ?> · <?= e($activity['area']) ?></p>
            <?php endforeach; if (!$found): ?><p class="muted">No recent sample activity.</p><?php endif; ?>
        </div></section>
    </div>
</div>
