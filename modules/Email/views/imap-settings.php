<?php
use App\Core\DemoAccess;
use App\Core\StaffAuth;
use App\Modules\Email\ImapSettings;

require_once dirname(__DIR__) . '/ImapSettings.php';
$imap = ImapSettings::current();
$imapValues = $imap['values'] + ImapSettings::DEFAULTS;
?>
<form method="post" class="card admin-form-card" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(DemoAccess::token()) ?>">
    <input type="hidden" name="revision" value="<?= e($imap['revision']) ?>">
    <h2>Incoming mail (IMAP)</h2>
    <p class="muted">Test mailbox access over SSL/TLS. The connection test signs in and out without fetching messages.</p>
    <div class="admin-fields">
        <div class="field"><label for="imap-host">Server</label><input id="imap-host" name="host" value="<?= e($imapValues['host']) ?>" placeholder="imap.example.com" required maxlength="253"></div>
        <div class="field"><label for="imap-port">SSL/TLS port</label><input id="imap-port" name="port" type="number" value="<?= e($imapValues['port']) ?>" min="1" max="65535" required></div>
        <div class="field"><label for="imap-username">Username</label><input id="imap-username" name="username" value="<?= e($imapValues['username']) ?>" required maxlength="254"></div>
        <div class="field"><label for="imap-password">Password</label><input id="imap-password" name="password" type="password" autocomplete="new-password" maxlength="4096" aria-describedby="imap-password-help"><small id="imap-password-help" class="muted"><?= $imapValues['password'] !== '' ? 'Password saved. Leave blank to keep it for this server and username.' : 'Enter the mailbox password.' ?></small></div>
    </div>
    <div class="admin-actions"><button class="btn btn-primary" name="action" value="save-imap">Save IMAP settings</button></div>
</form>
<?php if (StaffAuth::user() !== null && $imapValues['host'] !== ''): ?>
    <form method="post" class="card admin-form-card">
        <input type="hidden" name="csrf" value="<?= e(DemoAccess::token()) ?>">
        <input type="hidden" name="revision" value="<?= e($imap['revision']) ?>">
        <button class="btn" name="action" value="test-imap">Test IMAP connection</button>
    </form>
<?php else: ?>
    <p class="muted"><?= StaffAuth::user() === null ? 'Sign in to an administrator account to test a real mailbox.' : 'Save your IMAP settings before testing a mailbox.' ?></p>
<?php endif; ?>
