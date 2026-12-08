<?php
use App\Modules\Signin\ApplicantRegistration;

$registrationValues = $registrationValues ?? [];
$registrationErrors = $registrationErrors ?? [];
$googleProfile = $googleProfile ?? null;
$verifiedEmail = $verifiedEmail ?? $googleProfile['email'] ?? null;
$value = static fn (string $key): string => is_string($registrationValues[$key] ?? null) ? $registrationValues[$key] : '';

$groups = [];
foreach ($registrationSchema['fields'] as $field) {
    if ($field['type'] === 'section') {
        $group = $field['id'];
        $groups[$group] = ['heading' => $field, 'fields' => []];
    } else {
        $groups[$group]['fields'][] = $field;
    }
}
?>
<?php if ($isEditor): ?>
    <div class="applicant-registration" data-applicant-screen="register" hidden>
<?php else: ?>
    <form class="applicant-registration" method="post" action="./applicant.php?view=register" data-applicant-registration>
        <input type="hidden" name="csrf" value="<?= e($applicantCsrf) ?>">
        <input type="hidden" name="action" value="register">
        <?php if ($registrationErrors !== []): ?>
            <div class="notice" role="alert"><ul><?php foreach ($registrationErrors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <?php if ($verifiedEmail !== null): ?>
            <p>Verified email: <strong><?= e($verifiedEmail) ?></strong>.</p>
        <?php elseif (empty($liveApplicant)): ?>
            <p class="muted">Use fictional details and a sample password for this local account preview.</p>
        <?php endif; ?>
<?php endif; ?>
    <?php if ($registrationSchema['description'] !== ''): ?><p><?= nl2br(e($registrationSchema['description'])) ?></p><?php endif; ?>
    <?php foreach ($groups as $group => $section): if ($group === 'account' && $googleProfile !== null) { continue; } ?>
        <fieldset<?= $group === 'contact' ? ' data-postal-scope' : '' ?><?= $isEditor && $group !== 'contact' ? ' disabled' : '' ?>>
            <legend><?= e($section['heading']['label']) ?></legend>
            <?php if ($section['heading']['help'] !== ''): ?><p class="muted small" id="applicant-<?= e($group) ?>-help"><?= e($section['heading']['help']) ?></p><?php endif; ?>
            <div class="applicant-registration-grid">
            <?php foreach ($section['fields'] as $index => $field):
                $key = $field['id'];
                if ($verifiedEmail !== null && in_array($key, ['email', 'confirm_email'], true)) { continue; }
                $type = $field['type'];
                $id = 'applicant-register-' . $key;
                $name = $isEditor ? '' : ' name="' . e($key) . '"';
                $previewEditable = in_array($key, ['city', 'postal_code', 'state', 'international', 'province', 'country'], true);
                $disabled = $isEditor && !$previewEditable ? ' disabled' : '';
                $required = !$isEditor && $field['required'] && !in_array($key, ['state', 'country', 'postal_code'], true) ? ' required' : '';
                $help = $field['help'];
                $description = trim(($type === 'password' && $section['heading']['help'] !== '' ? 'applicant-account-help ' : '') . ($help !== '' ? $id . '-help' : ''));
                $describedBy = $description !== '' ? ' aria-describedby="' . e($description) . '"' : '';
                $width = $field['width'] === 'full' ? ' applicant-registration-wide' : '';
            ?>
                <?php if (($section['fields'][$index + 1]['attachedTo'] ?? null) === $key): ?>
                    <div class="applicant-registration-pair<?= $field['width'] === 'half' ? ' applicant-registration-pair-half' : '' ?>">
                <?php endif; ?>
                <div class="field<?= e($width) ?><?= $type === 'checkbox' ? ' applicant-registration-check-field' : '' ?>"
                    <?= in_array($key, ['city', 'state', 'international'], true) ? ' data-branch-field="' . e($key) . '"' : '' ?>
                    <?= $key === 'state' ? ' data-applicant-us-state' : '' ?>
                    <?= in_array($key, ['province', 'country'], true) ? ' data-applicant-international-fields' : '' ?>
                    <?= $key === 'postal_code' ? ' data-postal-binding=\'{"city":"city","state":"state","international":"international"}\'' : '' ?>>
                    <?php if ($type === 'checkbox'): ?>
                        <label class="check applicant-registration-optout"><input id="<?= e($id) ?>" type="checkbox"<?= $name . $disabled . $describedBy ?> value="1"<?= $value($key) === '1' ? ' checked' : '' ?><?= $key === 'international' ? ' data-applicant-international' : '' ?>> <?= e($field['label']) ?></label>
                    <?php else: ?>
                        <label for="<?= e($id) ?>"><?= e($field['label']) ?></label>
                        <?php if ($key === 'state'): ?>
                            <select id="<?= e($id) ?>"<?= $name . $describedBy ?> autocomplete="address-level1">
                                <option value="">Select a state or territory</option>
                                <?php foreach (ApplicantRegistration::STATES as $code => $label): ?><option value="<?= e($code) ?>"<?= $value($key) === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                            </select>
                        <?php elseif ($type === 'password'): ?>
                            <div class="applicant-password-field">
                                <input id="<?= e($id) ?>"<?= $name . $describedBy ?> type="password" autocomplete="new-password" minlength="8" maxlength="72"<?= $isEditor ? '' : ' required' ?>>
                                <?php if (!$isEditor): ?>
                                    <button type="button" class="applicant-password-toggle" data-applicant-password="<?= e($field['label']) ?>" aria-controls="<?= e($id) ?>" aria-label="<?= e('Show ' . $field['label']) ?>" hidden>
                                        <span class="applicant-password-show-icon"><?= icon('eye') ?></span>
                                        <span class="applicant-password-hide-icon"><?= icon('eye-off') ?></span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <?php [, , $autocomplete, $limit] = ApplicantRegistration::CONTACT_FIELDS[$key]; ?>
                            <input id="<?= e($id) ?>"<?= $name . $required . $disabled . $describedBy ?> type="<?= e($type) ?>" autocomplete="<?= e($autocomplete) ?>" maxlength="<?= $limit ?>" value="<?= e($value($key)) ?>"<?= $type === 'date' ? ' min="1900-01-01" max="' . date('Y-m-d') . '"' : '' ?>>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($help !== ''): ?><small class="muted" id="<?= e($id) ?>-help"><?= e($help) ?></small><?php endif; ?>
                </div>
                <?php if (isset($field['attachedTo'])): ?></div><?php endif; ?>
            <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>
    <?php if ($isEditor): ?>
        <span class="btn btn-primary">Create account</span>
    </div>
    <?php else: ?>
        <button class="btn btn-primary" type="submit">Create account</button>
    </form>
    <a class="applicant-back" href="./applicant.php">Back to sign-in</a>
    <?php endif; ?>
