<?php $availableForms = \App\Modules\Recruiting\DemoRecruitmentForms::forms(); ?>
<?php if ($availableForms === []): ?>
    <p class="muted">There are no Recruitment forms. A form editor can create one to get started.</p>
<?php else: ?>
<form method="get" action="./" id="start-recruitment-inquiry" class="application-chooser-form">
<input type="hidden" name="page" value="inquiry-new">
<div class="field"><label for="start-recruitment-form">Choose an inquiry form</label><select id="start-recruitment-form" name="form" required><option value="" selected disabled>Choose a form</option>
<?php foreach($availableForms as $formKey=>$inquiryForm): ?><option value="<?= e($formKey) ?>"><?= e($inquiryForm['name']) ?><?= $formKey==='general' ? ' (default)' : '' ?></option><?php endforeach; ?>
</select></div><button class="btn btn-primary" type="submit">Continue</button>
</form>
<?php endif; ?>
