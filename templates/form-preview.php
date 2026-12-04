<?php $isPortal = $portalPreview ?? false; ?>
<?php if (!$isPortal): ?><a class="back-link" href="<?= e(page_url($previewBack)) ?>">&larr; Back to forms</a><?php endif; ?>
<div class="page-head"><div><p class="eyebrow"><?= $isPortal ? 'ADMISSIONS' : 'FORM PREVIEW' ?></p><h1><?= e($schema['name']) ?></h1><?php if ($schema['description'] !== ''): ?><p class="muted intro"><?= e($schema['description']) ?></p><?php endif; ?></div></div>
<?php if (!$isPortal): ?><div class="notice" role="note">Preview only. You can try questions, branching, and steps. No application, prospect, or inquiry will be created.</div><?php endif; ?>
<form method="post" action="<?= e(page_url($page, $id ?: 'general') . ($isPortal ? '&portal=1' : '')) ?>" class="card application-sheet" data-staged-form data-readonly-preview <?= $isPortal ? 'data-portal-preview autocomplete="off"' : 'data-preview-navigation="true" novalidate' ?> data-first-step="<?= e($schema['firstStep'] ?? 'Your details') ?>">
    <input type="hidden" name="form_id" value="<?= e($id ?: 'general') ?>">
    <div data-step-content>
        <?php $previewGroup = $previewCore['head']; require __DIR__ . '/form-preview-core.php'; ?>
        <?php $values = []; require __DIR__ . '/form-fields.php'; ?>
        <?php $previewGroup = $previewCore['tail']; if ($previewGroup !== []): require __DIR__ . '/form-preview-core.php'; endif; ?>
    </div>
    <div class="application-save-bar"><span class="muted small" id="preview-result" role="status"><?= $isPortal ? '* Required fields' : 'Answers are not saved.' ?></span><div data-step-actions><button type="submit" class="btn btn-primary" data-step-submit <?= $isPortal ? 'disabled hidden' : '' ?>><?= $isPortal ? 'Try submitting' : 'Check preview' ?></button></div></div>
</form>
<noscript><p class="notice">Enable JavaScript to try the preview interactions. This preview cannot save or submit answers.</p></noscript>
