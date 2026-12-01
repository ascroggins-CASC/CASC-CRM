<div class="application-core-fields">
<?php foreach ($previewGroup as $core): $coreId = 'preview-core-' . $core['id']; ?>
<?php $helpId = ($core['help'] ?? '') !== '' ? $coreId . '-help' : ''; ?>
<div class="application-field"><label for="<?= e($coreId) ?>"><?= e($core['label']) ?><?= $core['required'] ? ' *' : '' ?></label>
<?php $describedBy = $helpId !== '' ? 'aria-describedby="' . e($helpId) . '"' : ''; ?>
<?php if ($core['type'] === 'select'): ?><select id="<?= e($coreId) ?>" name="preview_core[<?= e($core['id']) ?>]" <?= $core['required'] ? 'required' : '' ?> <?= $describedBy ?>><option value="">Choose an option</option><?php foreach ($core['options'] as $option): ?><option><?= e($option) ?></option><?php endforeach; ?></select>
<?php elseif ($core['type'] === 'textarea'): ?><textarea id="<?= e($coreId) ?>" name="preview_core[<?= e($core['id']) ?>]" rows="4" maxlength="4000" <?= $core['required'] ? 'required' : '' ?> <?= $describedBy ?>></textarea>
<?php else: ?><input id="<?= e($coreId) ?>" name="preview_core[<?= e($core['id']) ?>]" type="<?= e($core['type']) ?>" <?= $core['required'] ? 'required' : '' ?> maxlength="4000" <?= $describedBy ?>><?php endif; ?>
<?php if ($helpId !== ''): ?><p class="muted small" id="<?= e($helpId) ?>"><?= e($core['help']) ?></p><?php endif; ?>
</div><?php endforeach; ?>
</div>
