<?php
use App\Modules\Signin\GoogleApplicantSignin;
$google = GoogleApplicantSignin::settings();
$values = $google['values'];
$notice = $_SESSION['google_settings_notice'] ?? '';
unset($_SESSION['google_settings_notice']);
?>
<a class="back-link" href="<?= e(page_url('signin') . '&tab=applicant') ?>">&larr; Applicant sign-in</a>
<div class="page-head"><div><h2>Google sign-in</h2><p class="muted intro">Set up the Google OAuth client used by the applicant portal. Turn it on in Applicant sign-in when you’re ready.</p></div></div>
<?php if ($notice !== ''): ?><p class="application-success" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($applicationErrors !== []): ?><p class="application-errors" role="alert"><?= e(implode(' ', $applicationErrors)) ?></p><?php endif; ?>
<form method="post" action="<?= e(page_url('signin')) ?>" class="card admin-form-card" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(\App\Core\DemoAccess::token()) ?>">
    <input type="hidden" name="revision" value="<?= e($google['revision']) ?>">
    <div class="field"><label for="applicant-google-client">Client ID</label><input id="applicant-google-client" name="client_id" value="<?= e($values['client_id'] ?? '') ?>" maxlength="254" required></div>
    <div class="field"><label for="applicant-google-secret">Client secret</label><input id="applicant-google-secret" name="client_secret" type="password" autocomplete="new-password" maxlength="1024" aria-describedby="applicant-google-secret-help"><small class="muted" id="applicant-google-secret-help"><?= empty($values['client_secret']) ? 'Enter the secret from your Google OAuth client.' : 'Client secret saved. Leave blank to keep it.' ?></small></div>
    <div class="field"><label for="applicant-google-redirect">Authorized callback URL</label><input id="applicant-google-redirect" name="redirect_uri" type="url" value="<?= e($values['redirect_uri'] ?? '') ?>" placeholder="https://apply.example.edu/applicant.php?view=google-return" required maxlength="1000"></div>
    <div class="admin-actions"><button class="btn btn-primary" name="action" value="save-applicant-google">Save Google settings</button></div>
</form>
