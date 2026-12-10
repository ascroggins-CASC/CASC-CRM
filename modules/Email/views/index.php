<?php
use App\Core\DemoAccess;
use App\Core\StaffAuth;
use App\Modules\Email\SmtpSettings;

require_once dirname(__DIR__) . '/SmtpSettings.php';
$smtp = SmtpSettings::current();
$values = $smtp['values'] + SmtpSettings::DEFAULTS;
$portalUrlErrors = ($_POST['action'] ?? '') === 'save-applicant-portal-url' ? $applicationErrors : [];
$portalUrl = $portalUrlErrors !== [] && is_string($_POST['portal_url'] ?? null)
    ? substr($_POST['portal_url'], 0, 1000) : $values['portal_url'];
$notice = $_SESSION['email_notice'] ?? $_SESSION['smtp_notice'] ?? '';
unset($_SESSION['email_notice'], $_SESSION['smtp_notice']);
?>
<div class="page-head"><div><h2><?= icon('email') ?> Email</h2><p class="muted intro">Configure mail servers and test connectivity from CoCampus.</p></div></div>
<?php if ($notice !== ''): ?><p class="application-success" role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($applicationErrors !== [] && $portalUrlErrors === []): ?><p class="application-errors" role="alert"><?= e(implode(' ', $applicationErrors)) ?></p><?php endif; ?>
<form method="post" class="card admin-form-card" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(DemoAccess::token()) ?>">
    <input type="hidden" name="revision" value="<?= e($smtp['revision']) ?>">
    <h2>Mail server (SMTP)</h2>
    <div class="admin-fields">
        <div class="field"><label for="smtp-host">Server</label><input id="smtp-host" name="host" value="<?= e($values['host']) ?>" placeholder="smtp.example.com" required maxlength="253"></div>
        <div class="field"><label for="smtp-port">Port</label><input id="smtp-port" name="port" type="number" value="<?= e($values['port']) ?>" min="1" max="65535" required></div>
        <div class="field"><label for="smtp-security">Connection</label><select id="smtp-security" name="security">
            <option value="starttls"<?= $values['security'] === 'starttls' ? ' selected' : '' ?>>STARTTLS</option>
            <option value="tls"<?= $values['security'] === 'tls' ? ' selected' : '' ?>>SSL/TLS</option>
        </select></div>
        <div class="field"><label for="smtp-username">Username</label><input id="smtp-username" name="username" value="<?= e($values['username']) ?>" maxlength="254"></div>
        <div class="field"><label for="smtp-password">Password</label><input id="smtp-password" name="password" type="password" autocomplete="new-password" maxlength="4096" aria-describedby="smtp-password-help"><small id="smtp-password-help" class="muted"><?= $values['password'] !== '' ? 'Password saved. Leave blank to keep it.' : 'Enter a password if your SMTP server requires one.' ?></small></div>
        <div class="field"><label for="smtp-from-email">Send from</label><input id="smtp-from-email" name="from_email" type="email" value="<?= e($values['from_email']) ?>" maxlength="254" required></div>
        <div class="field"><label for="smtp-from-name">Sender name</label><input id="smtp-from-name" name="from_name" value="<?= e($values['from_name']) ?>" maxlength="100"></div>
    </div>
    <div class="admin-actions"><button class="btn btn-primary" name="action" value="save-smtp">Save SMTP settings</button></div>
</form>
<form method="post" class="card admin-form-card" action="<?= e(page_url('email') . '#smtp-portal') ?>">
    <input type="hidden" name="action" value="save-applicant-portal-url">
    <input type="hidden" name="csrf" value="<?= e(DemoAccess::token()) ?>">
    <input type="hidden" name="revision" value="<?= e($smtp['revision']) ?>">
    <div class="field">
        <label for="smtp-portal">Applicant portal URL</label>
        <input id="smtp-portal" name="portal_url" type="url" value="<?= e($portalUrl) ?>" maxlength="1000"
               placeholder="https://apply.example.edu/applicant.php" spellcheck="false"
               aria-describedby="smtp-portal-help<?= $portalUrlErrors !== [] ? ' smtp-portal-error' : '' ?>"<?= $portalUrlErrors !== [] ? ' aria-invalid="true"' : '' ?>>
        <small id="smtp-portal-help" class="muted">Enter the full HTTPS address ending in <code>/applicant.php</code>. Open portal and applicant verification emails use this address.</small>
        <?php if ($portalUrlErrors !== []): ?><p id="smtp-portal-error" class="application-errors" role="alert"><?= e(implode(' ', $portalUrlErrors)) ?></p><?php endif; ?>
    </div>
    <div class="admin-actions"><button type="submit" class="btn btn-primary">Save URL</button></div>
</form>
<section class="card admin-form-card">
    <h2>Send a test email</h2>
    <?php if (StaffAuth::user() !== null && $values['host'] !== ''): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(DemoAccess::token()) ?>">
            <input type="hidden" name="revision" value="<?= e($smtp['revision']) ?>">
            <div class="field"><label for="smtp-test-recipient">Test recipient</label><input id="smtp-test-recipient" name="recipient" type="email" maxlength="254" required></div>
            <button class="btn" name="action" value="test-smtp">Send test email</button>
        </form>
    <?php else: ?>
        <p class="muted"><?= StaffAuth::user() === null ? 'Sign in to an administrator account to send real email.' : 'Save your SMTP settings before sending a test email.' ?></p>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/imap-settings.php'; ?>
