<?php
use App\Modules\Recruiting\EventPlans;
$savedEvent = $id !== '' ? EventPlans::all()[$id] : [];
$eventValues = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST + $savedEvent : $savedEvent;
$eventValue = static fn($key, $default = '') => is_string($eventValues[$key] ?? null) || is_int($eventValues[$key] ?? null) ? (string) $eventValues[$key] : $default;
$savedFlyer = EventPlans::flyerSource($savedEvent);
?>
<a class="back-link" href="<?= e(page_url('recruiting-events')) ?>">&larr; Events</a>
<div class="page-head"><div><p class="eyebrow">RECRUITMENT CONFIGURATION</p><h1><?= $id!==''?'Edit event':'Create event' ?></h1><p class="muted intro">Schedule an event for the Recruitment workspace. Dates and times use Central time.</p></div></div>
<?php if($applicationErrors): ?><p class="application-errors" role="alert"><?= e(implode(' ',$applicationErrors)) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" id="event-editor" class="card admin-form-card"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="action" value="save-event"><input type="hidden" name="revision" value="<?= e($eventValue('revision','0')) ?>">
<?php foreach(['name'=>'Event name','type'=>'Event type','location'=>'Location','owner'=>'Coordinator'] as $key=>$label): ?><div class="field"><label for="event-<?= $key ?>"><?= $label ?></label><input id="event-<?= $key ?>" name="<?= $key ?>" value="<?= e($eventValue($key)) ?>" maxlength="<?= ['name'=>160,'type'=>80,'location'=>200,'owner'=>120][$key] ?>" <?= $key!=='owner'?'required':'' ?>></div><?php endforeach; ?>
<fieldset class="event-contact-fields">
    <legend>Contact for questions</legend>
    <p class="muted small">Optional. These details appear on the event registration page.</p>
    <div class="admin-fields">
        <div class="field"><label for="event-contact-email">Contact email</label><input id="event-contact-email" type="email" name="contactEmail" value="<?= e($eventValue('contactEmail')) ?>" maxlength="254"></div>
        <div class="field"><label for="event-contact-phone">Contact phone</label><input id="event-contact-phone" type="tel" name="contactPhone" value="<?= e($eventValue('contactPhone')) ?>" maxlength="40"></div>
    </div>
</fieldset>
<div class="field"><label for="event-start">Start date and time</label><input id="event-start" type="datetime-local" name="startAt" value="<?= e($eventValue('startAt')) ?>" required></div>
<div class="field"><label for="event-end">End date and time (optional)</label><input id="event-end" type="datetime-local" name="endAt" value="<?= e($eventValue('endAt')) ?>"></div>
<div class="field"><label for="event-capacity">Capacity</label><input id="event-capacity" type="number" name="capacity" min="1" max="100000" value="<?= e($eventValue('capacity','30')) ?>" required></div>
<div class="field"><label for="event-description">Description</label><textarea id="event-description" name="description" maxlength="4000" rows="4"><?= e($eventValue('description')) ?></textarea></div>
<div class="field theme-icon-field">
    <label for="event-flyer">Event flyer (optional)</label>
    <img class="event-flyer" id="event-flyer-preview" alt="Event flyer preview"<?= $savedFlyer === '' ? ' hidden' : ' src="' . e($savedFlyer) . '"' ?>>
    <div class="theme-icon-controls">
        <input id="event-flyer" type="file" name="flyer" accept="image/png,image/jpeg,image/webp" aria-describedby="event-flyer-help event-flyer-status">
        <button class="btn" type="button" id="clear-event-flyer" hidden>Clear selected file</button>
    </div>
    <small class="muted" id="event-flyer-help">PNG, JPG or WebP up to 10 MB. Larger images are resized automatically when JavaScript is available. Include any essential flyer details in the event description.</small>
    <noscript><small class="muted">Choose an image up to 256 KB and 1024 × 1024 pixels.</small></noscript>
    <small id="event-flyer-status" class="muted" role="status"></small>
    <?php if ($savedFlyer !== ''): ?><label class="check"><input type="checkbox" name="remove_flyer" value="1"<?= $eventValue('remove_flyer') === '1' ? ' checked' : '' ?>> Remove saved flyer</label><?php endif; ?>
</div>
<div class="admin-actions"><button type="submit" class="btn btn-primary">Save event</button><a class="btn" href="<?= e(page_url('recruiting-events')) ?>">Cancel</a></div></form>
<script src="static/js/image-upload.js" defer></script>
<script src="static/js/event-flyer.js" defer></script>
