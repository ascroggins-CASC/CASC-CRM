<?php
use App\Core\DemoAccess;
use App\Core\SessionPolicy;

$sessionSettings = SessionPolicy::current();
$labels = [
    'staff_idle' => 'Staff inactivity timeout',
    'staff_maximum' => 'Staff maximum session length',
    'applicant_maximum' => 'Applicant session length',
    'warning' => 'Warn before sign-out',
];
?>
<div class="page-head"><div><h2>Session timeouts</h2><p class="muted intro">Changes apply the next time a user signs in.</p></div></div>
<?php if (isset($_GET['saved'])): ?><p class="notice" role="status">Session settings saved.</p><?php endif; ?>
<?php if ($applicationErrors): ?><p class="notice" role="alert"><?= e(implode(' ', $applicationErrors)) ?></p><?php endif; ?>
<form method="post" action="<?= e(page_url('crm-config') . '&tab=sessions') ?>">
    <input type="hidden" name="action" value="save-session-policy">
    <input type="hidden" name="csrf" value="<?= e(DemoAccess::token()) ?>">
    <input type="hidden" name="revision" value="<?= e($sessionSettings['revision']) ?>">
    <section class="card admin-form-card" aria-label="Session limits in minutes">
        <p class="muted">Staff sessions end at the inactivity or maximum limit, whichever comes first. Applicant sessions run from sign-in.</p>
        <div class="admin-fields">
        <?php foreach ($labels as $key => $label): [$min, $max] = SessionPolicy::MINUTES[$key]; ?>
            <div class="field">
                <label for="session-<?= e($key) ?>"><?= e($label) ?> (minutes)</label>
                <input type="number" id="session-<?= e($key) ?>" name="<?= e($key) ?>"
                    min="<?= $min ?>" max="<?= $max ?>" step="1" value="<?= $sessionSettings['values'][$key] ?>" required>
            </div>
        <?php endforeach; ?>
        </div>
    </section>
    <div class="admin-actions"><button type="submit" class="btn btn-primary">Save session settings</button></div>
</form>
