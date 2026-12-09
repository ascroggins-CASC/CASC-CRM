<?php if ($screen === 'email-start'): ?>
    <h1 class="applicant-signin-heading">Verify your email</h1>
    <p>Enter your email address to receive a link to create your account.</p>
    <?php if ($accountNotice !== ''): ?><p class="notice" role="alert"><?= e($accountNotice) ?></p><?php endif; ?>
    <form method="post" action="./applicant.php?view=email-start" class="applicant-form-fields">
        <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
        <div class="field">
            <label for="verification-email"><?= e($settings['email']) ?></label>
            <input id="verification-email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= e($registrationEmail) ?>" required>
        </div>
        <button class="btn btn-primary" type="submit" name="action" value="email-start">Send verification link</button>
    </form>
<?php elseif ($screen === 'email-sent'): ?>
    <h1 class="applicant-signin-heading">Check your email</h1>
    <p>If that address can be used for a new account, a verification link is on its way. The link expires in 30 minutes.</p>
    <p><a href="./applicant.php?view=email-start">Request another link</a></p>
<?php else: ?>
    <h1 class="applicant-signin-heading">Confirm your email</h1>
    <?php if ($accountNotice !== ''): ?><p class="notice" role="alert"><?= e($accountNotice) ?></p><?php endif; ?>
    <?php if (isset($_SESSION['applicant_email_token_hash'])): ?>
        <p>Confirm your email address to continue to the account form.</p>
        <form method="post" action="./applicant.php?view=email-confirm" class="applicant-form-fields">
            <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
            <button class="btn btn-primary" type="submit" name="action" value="email-confirm">Confirm email</button>
        </form>
    <?php else: ?>
        <p>This verification link is invalid, expired, or already used.</p>
    <?php endif; ?>
    <p><a href="./applicant.php?view=email-start">Request a new link</a></p>
<?php endif; ?>
<a class="<?= $screen === 'email-sent' ? 'btn btn-primary' : 'applicant-back' ?>" href="./applicant.php">Back to sign-in</a>
