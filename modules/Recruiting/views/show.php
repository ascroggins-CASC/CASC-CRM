<?php $event = $demo['events'][$id]; ?>
<a class="back-link" href="<?= e(page_url('recruiting-events')) ?>">&larr; Recruitment events</a>
<div class="page-head"><div><p class="eyebrow"><?= e($event['type']) ?></p><h1><?= e($event['name']) ?></h1><p class="muted intro"><?= e($event['date']) ?> · <?= e($event['time']) ?></p></div><?php if(isset($event['revision'])): ?><a class="btn" href="<?= e(page_url('event-edit',$id)) ?>"><?= icon('edit') ?> Edit event</a><?php else: ?><span class="preview-label">Sample event</span><?php endif; ?></div>
<?php if ($localPreview && \App\Modules\Recruiting\EventPlans::upcoming([$id => $event]) !== []): ?>
    <p><a class="btn" href="./visit.php?event=<?= e(rawurlencode($id)) ?>">Open registration preview</a></p>
<?php endif; ?>
<div class="event-details card"><div><span class="muted small block">Location</span><strong><?= e($event['location']) ?></strong></div><div><span class="muted small block">Coordinator</span><strong><?= e($event['owner']) ?></strong></div><div><span class="muted small block">Registration</span><strong><?= count($event['registrations']) ?> of <?= e($event['capacity']) ?> seats</strong></div><div><span class="muted small block">Checked in</span><strong data-checkin-count>0 of <?= count($event['registrations']) ?></strong></div><p class="muted event-description"><?= e($event['description']) ?></p>
    <?php require __DIR__ . '/event-contact.php'; ?>
</div>
<section class="card" aria-label="Event registrations"><div class="card-head"><h2>Registered students</h2><span class="muted small"><?= $localPreview ? 'Preview registrations' : 'Try the sample check-in' ?></span></div><div class="table-wrap"><table class="table"><thead><tr><th scope="col">Student</th><th scope="col">Program of interest</th><th scope="col">Attendance</th><th scope="col">Check-in</th></tr></thead><tbody>
    <?php foreach ($event['registrations'] as $personId): $person = $demo['people'][$personId]; ?>
        <tr><td><?= person_link($person, $personId) ?><span class="muted small block"><?= e($person['email']) ?></span></td><td><?= e($person['program']) ?></td><td><span data-attendance class="status status-accent">Registered</span></td><td><label class="checkin-label"><input type="checkbox" data-checkin aria-label="Check in <?= e($person['name']) ?>"> Present</label></td></tr>
    <?php endforeach; ?>
</tbody></table></div><div class="card-foot muted small"><?= 'Check-in is a demo interaction. Reloading resets attendance.' ?></div></section>
