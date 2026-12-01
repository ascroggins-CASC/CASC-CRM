<?php
$branchSection = false;
$branchById = array_column($schema['fields'], null, 'id');
$branchAttributes = static function(array $field): string {
    return 'data-branch-field="' . e($field['id']) . '" data-branch-type="' . e($field['type']) . '" data-branch-required="' . ($field['required'] ? '1' : '0')
        . '" data-branch-options="' . e(json_encode(field_remote_choices($field) ? [] : $field['options'], JSON_THROW_ON_ERROR)) . '" data-branch-rule="' . e(json_encode($field['showWhen'] ?? null, JSON_THROW_ON_ERROR)) . '"' . (field_remote_choices($field) ? ' data-branch-dynamic="1"' : '');
};
foreach ($schema['fields'] as $field):
    if ($field['type'] === 'step') { $branchSection = false; }
    elseif ($field['type'] === 'section') { $branchSection = isset($field['showWhen']); }
    $browserRequired = $field['required'] && !$branchSection && !isset($field['showWhen']);
    $answer = is_string($values[$field['id']] ?? null) ? $values[$field['id']] : '';
    $fieldId = 'answer-' . $field['id']; $remoteChoices = field_remote_choices($field);
    $choices = $remoteChoices ? ($answer === '' ? [] : array_values(array_filter($field['optionDetails'] ?? [], static fn(array $choice): bool => $choice['code'] === $answer))) : field_choices($field);
?>
    <?php if (isset($field['showWhen'])):
        $branchRule = $field['showWhen']; $branchSource = $branchById[$branchRule['field']];
        $branchValue = $branchSource['type'] === 'checkbox' ? ($branchRule['value'] === '1' ? 'Checked / Yes' : 'Unchecked / No') : $branchRule['value'];
        if ($branchSource['type'] !== 'checkbox') { foreach (field_choices($branchSource) as $branchChoice) { if ($branchChoice['code'] === $branchRule['value']) { $branchValue = $branchChoice['label']; break; } } }
    ?><noscript><p class="notice">Answer this <?= $field['type'] === 'section' ? 'section' : 'question' ?> when “<?= e($branchSource['label']) ?>” <?= $branchRule['operator'] === 'notEquals' ? 'is answered with a value other than' : 'is' ?> “<?= e($branchValue) ?>”. Other answers are skipped when you save.</p></noscript><?php endif; ?>
    <?php if ($field['type'] === 'step'): ?><div class="form-step-break" data-step-title="<?= e($field['label']) ?>" <?= $branchAttributes($field) ?>><h2 tabindex="-1"><?= e($field['label']) ?></h2><p class="muted small"><?= e($field['help']) ?></p></div><?php continue; endif; ?>
    <?php if ($field['type'] === 'section'): ?><div class="application-section" <?= $branchAttributes($field) ?>><h2><?= e($field['label']) ?></h2><p class="muted small"><?= e($field['help']) ?></p></div><?php continue; endif; ?>
    <div class="application-field<?= ($field['width'] ?? 'full') === 'half' ? ' form-field-half' : '' ?><?= !empty($field['startRow']) ? ' form-field-row-start' : '' ?>" <?= $branchAttributes($field) ?> <?= isset($field['postalLookup'])?'data-postal-binding="'.e(json_encode($field['postalLookup'],JSON_THROW_ON_ERROR)).'"':'' ?>>
    <?php if ($field['type'] === 'radio'): ?>
        <fieldset class="application-choices" aria-describedby="<?= e($fieldId) ?>-help"><legend><?= e($field['label']) ?><?= $field['required'] ? ' *' : '' ?></legend><?= field_information($field) ?>
        <?php foreach ($choices as $choice): ?><div class="choice-row"><label><input type="radio" name="answers[<?= e($field['id']) ?>]" value="<?= e($choice['code']) ?>" <?= $answer === $choice['code'] ? 'checked' : '' ?> <?= $browserRequired ? 'required' : '' ?>> <?= e($choice['label']) ?></label><?= information_icon($choice['label'], $choice['description']) ?></div><?php endforeach; ?>
        </fieldset>
    <?php elseif ($field['type'] === 'checkbox'): ?>
        <label class="application-check" for="<?= e($fieldId) ?>"><input type="checkbox" id="<?= e($fieldId) ?>" name="answers[<?= e($field['id']) ?>]" value="1" <?= $answer === '1' ? 'checked' : '' ?> <?= $browserRequired ? 'required' : '' ?> aria-describedby="<?= e($fieldId) ?>-help"> <span><?= e($field['label']) ?><?= $field['required'] ? ' *' : '' ?></span></label>
    <?php else: ?>
        <div class="field-label-row"><label for="<?= e($fieldId) ?>"><?= e($field['label']) ?><?= $field['required'] ? ' *' : '' ?></label><?= field_information($field) ?></div>
        <?php if ($field['type'] === 'select'): ?>
            <?php if ($remoteChoices): ?><label class="sr-only" for="<?= e($fieldId) ?>-search">Search <?= e($field['label']) ?></label><input id="<?= e($fieldId) ?>-search" type="search" class="choice-search" data-choice-search="<?= e($fieldId) ?>" data-choice-remote="1" data-choice-list="<?= e($field['listId']) ?>" data-choice-revision="<?= (int)$field['listRevision'] ?>" data-choice-field="<?= e($field['id']) ?>" data-choice-csrf="<?= e(class_exists(\App\Core\DemoAccess::class) ? \App\Core\DemoAccess::token() : '') ?>" placeholder="Type at least 2 characters to search" aria-controls="<?= e($fieldId) ?>" autocomplete="off" hidden><?php endif; ?>
            <select id="<?= e($fieldId) ?>" name="answers[<?= e($field['id']) ?>]" <?= $browserRequired ? 'required' : '' ?> <?= $remoteChoices ? 'data-remote-choices="1"' : '' ?> data-choice-help="<?= e($fieldId) ?>-choice-help" aria-describedby="<?= e($fieldId) ?>-help <?= e($fieldId) ?>-choice-help"><option value="">Choose an option</option><?php foreach ($choices as $choice): ?><option value="<?= e($choice['code']) ?>" data-description="<?= e($choice['description']) ?>" <?= $answer === $choice['code'] ? 'selected' : '' ?>><?= e($choice['label']) ?></option><?php endforeach; ?></select>
            <?php if (!$remoteChoices && $choices === []): ?><p class="notice" role="note">The API choices have not been loaded. This field cannot be completed until its validation list is imported.</p><?php endif; ?>
            <?php if ($remoteChoices): ?><noscript><p class="notice">JavaScript is required to search this large list.</p></noscript><?php endif; ?>
            <?= selected_choice_help($field, $answer, $fieldId . '-choice-help') ?>
        <?php elseif ($field['type'] === 'textarea'): ?>
            <textarea id="<?= e($fieldId) ?>" name="answers[<?= e($field['id']) ?>]" rows="4" maxlength="4000" <?= $browserRequired ? 'required' : '' ?> aria-describedby="<?= e($fieldId) ?>-help"><?= e($answer) ?></textarea>
        <?php else: ?>
            <input id="<?= e($fieldId) ?>" name="answers[<?= e($field['id']) ?>]" type="<?= e($field['type']) ?>" value="<?= e($answer) ?>" <?= $field['type'] === 'number' ? 'step="any"' : 'maxlength="4000"' ?> <?= $browserRequired ? 'required' : '' ?> aria-describedby="<?= e($fieldId) ?>-help">
        <?php endif; ?>
    <?php endif; ?>
    <p id="<?= e($fieldId) ?>-help" class="application-help muted small"><?= e($field['help']) ?></p>
    </div>
<?php endforeach; ?>
