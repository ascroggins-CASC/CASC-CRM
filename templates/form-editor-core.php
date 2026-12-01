<?php $canEditCore = $editorCoreText ?? false; ?>
<div class="builder-core">
    <div class="builder-core-head">
        <span class="builder-core-label"><?= $canEditCore ? 'Applicant identity' : 'Always included' ?></span>
        <?php if ($canEditCore): ?>
            <button type="button" class="btn builder-core-edit" id="open-core-wording" aria-label="Edit labels and help" title="Edit labels and help" aria-expanded="false" aria-controls="core-identity-fields"><?= icon('edit') ?></button>
            <button type="button" class="btn" id="close-core-wording" hidden>Done</button>
        <?php endif; ?>
    </div>
    <div class="builder-core-grid"<?= $canEditCore ? ' id="core-identity-fields"' : '' ?>>
        <?php foreach ($coreGroup as $coreField):
            $coreId = $coreField['id'];
            $wording = $canEditCore ? ($schema['coreFieldText'][$coreId] ?? []) : [];
            $hidden = $canEditCore && \App\Modules\Applications\DemoApplicantProfile::isCoreHidden($schema, $coreId);
        ?>
            <div class="builder-core-field" id="core-card-<?= e($coreId) ?>" data-excluded="<?= $hidden ? 'true' : 'false' ?>">
                <div data-core-view>
                    <span><span id="core-label-<?= e($coreId) ?>"><?= e($wording['label'] ?? $coreField['label']) ?></span><?= $coreField['required'] ? ' *' : ($canEditCore ? ' (optional)' : '') ?></span>
                    <div class="mock-input"><?= e($coreField['defaultValue'] ?? ($coreField['type'] === 'select' ? implode(' / ', $coreField['options']) : ($coreField['required'] ? 'Required' : 'Optional'))) ?></div>
                    <?php if ($canEditCore && !$coreField['required']): ?><p class="muted small" id="core-profile-<?= e($coreId) ?>" <?= $hidden ? '' : 'hidden' ?>>Hidden on the form</p><?php endif; ?>
                    <?php if ($canEditCore): ?><p class="muted small" id="core-help-<?= e($coreId) ?>" <?= empty($wording['help']) ? 'hidden' : '' ?>><?= e($wording['help'] ?? '') ?></p><?php endif; ?>
                </div>
                <?php if ($canEditCore): ?>
                    <fieldset class="builder-core-text" data-core-edit hidden>
                        <legend><?= e($coreField['label']) ?></legend>
                        <div class="builder-setting"><label for="core-editor-<?= e($coreId) ?>-label">Question label</label><input id="core-editor-<?= e($coreId) ?>-label" type="text" maxlength="160" data-core-field="<?= e($coreId) ?>" data-core-text="label" placeholder="<?= e($coreField['label']) ?>" value="<?= e($wording['label'] ?? $coreField['label']) ?>"></div>
                        <div class="builder-setting"><label for="core-editor-<?= e($coreId) ?>-help">Help text</label><textarea id="core-editor-<?= e($coreId) ?>-help" rows="2" maxlength="500" data-core-field="<?= e($coreId) ?>" data-core-text="help"><?= e($wording['help'] ?? '') ?></textarea></div>
                        <?php if (!$coreField['required']): ?>
                            <label class="builder-core-include"><input type="checkbox" data-core-include="<?= e($coreId) ?>" aria-label="Include <?= e($coreField['label']) ?> on form" <?= !$hidden ? 'checked' : '' ?>> Include on form</label>
                        <?php endif; ?>
                    </fieldset>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
