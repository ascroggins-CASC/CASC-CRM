<?php
$pending = \App\Modules\Recruiting\DemoProspectLink::pending();
$result = $_SESSION['prospect_link_result'] ?? null;
unset($_SESSION['prospect_link_result']);
$messages = [
    'none' => 'No available exact match. Account creation could continue without linking an inquiry.',
    'ambiguous' => 'More than one inquiry record matches. No link was made; staff review is needed.',
    'declined' => 'Inquiry left separate. Account creation could continue without this link.',
    'changed' => 'The matching record changed or is no longer available. No link was made. Check again.',
    'linked' => 'Demo link confirmed. The prospect keeps its inquiry history. No real account or application was created.',
];
$value = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
?>
<a class="back-link" href="<?= e(page_url('prospects')) ?>">&larr; All prospects</a>
<div class="page-head"><div><p class="eyebrow">ADMINISTRATOR PREVIEW</p><h1>Connect a previous inquiry.</h1><p class="muted intro">Try the confirmation step planned for applicant account creation.</p></div></div>
<div class="notice">Local demo only. Email verification is simulated here. Public account creation and real email verification are not connected. Use fictional information.</div>
<?php if (isset($messages[$result ?? ''])): ?><div class="application-success" role="status"><?= e($messages[$result]) ?></div><?php endif; ?>
<?php if ($recruitmentErrors): ?><div class="application-errors" role="alert"><ul><?php foreach ($recruitmentErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($pending): ?>
<section class="card application-sheet link-preview-sheet" aria-labelledby="match-heading">
    <h2 id="match-heading">We found a previous inquiry—is this you?</h2>
    <p class="muted">An inquiry matches your name, date of birth, and email. Confirm to connect its history to your demo account.</p>
    <p><strong><?= e($pending['identity']['first_name'] . ' ' . $pending['identity']['last_name']) ?></strong><br><?= e($pending['identity']['email']) ?></p>
    <form method="post" action="<?= e(page_url('prospect-link-preview')) ?>" class="link-preview-actions">
        <input type="hidden" name="action" value="preview-link"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>"><input type="hidden" name="nonce" value="<?= e($pending['nonce']) ?>">
        <button class="btn btn-primary" type="submit" name="decision" value="yes">Yes, that's me</button>
        <button class="btn" type="submit" name="decision" value="no">No, continue without linking</button>
    </form>
</section>
<?php else: ?>
<form method="post" action="<?= e(page_url('prospect-link-preview')) ?>" class="card application-sheet link-preview-sheet">
    <h2>Applicant identity preview</h2><p class="muted">Use the same details as a prospect with a date of birth to see the confirmation step.</p>
    <input type="hidden" name="action" value="preview-match"><input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
    <div class="admin-fields">
    <?php foreach (['first_name' => ['First name', 'text', 100], 'last_name' => ['Last name', 'text', 100], 'email' => ['Email', 'email', 254], 'date_of_birth' => ['Date of birth', 'date', 10]] as $key => [$label, $type, $limit]): ?>
        <div class="application-field"><label for="match-<?= e($key) ?>"><?= e($label) ?></label><input id="match-<?= e($key) ?>" name="<?= e($key) ?>" type="<?= e($type) ?>" maxlength="<?= $limit ?>" value="<?= e($value($key)) ?>" required></div>
    <?php endforeach; ?>
    </div>
    <button class="btn btn-primary" type="submit">Check for a previous inquiry</button>
</form>
<?php endif; ?>
