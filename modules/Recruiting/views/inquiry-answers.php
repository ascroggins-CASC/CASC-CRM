<?php if (isset($i['schema'])): ?>
<section class="card inquiry-answers"><div class="card-head"><div><h2><?= e($i['schema']['name']) ?></h2><p class="muted small">Submitted form · Version <?= (int) $i['schema']['revision'] ?></p></div></div>
<dl class="contact-details">
<?php foreach ($i['schema']['fields'] as $field): if (in_array($field['type'], ['section', 'step'], true)) { continue; }
    $answer = $i['values'][$field['id']] ?? '';
    $display = $answer;
    if ($field['type'] === 'checkbox') { $display = $answer === '1' ? 'Yes' : 'Not selected'; }
    if (in_array($field['type'], ['select', 'radio'], true)) {
        foreach (field_choices($field) as $choice) { if ($choice['code'] === $answer) { $display = $choice['label']; } }
    }
?>
<dt><?= e($field['label']) ?> <?= field_information($field) ?></dt><dd class="inquiry-message"><?= e($display !== '' ? $display : 'Not provided') ?><?php $choiceDescription = in_array($field['type'], ['select', 'radio'], true) ? choice_description($field, $answer) : ''; if ($choiceDescription !== ''): ?><p class="selected-choice-help muted small"><?= e($choiceDescription) ?></p><?php endif; ?></dd>
<?php endforeach; ?>
</dl></section>
<?php endif; ?>
