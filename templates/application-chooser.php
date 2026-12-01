<form method="get" action="./" id="start-admissions-application" class="application-chooser-form">
    <input type="hidden" name="page" value="application-edit">
    <div class="field"><label for="start-admissions-form">Choose an application form</label><select id="start-admissions-form" name="form" required>
        <option value="" selected disabled>Choose a form</option>
        <?php foreach (\App\Modules\Applications\DemoApplications::forms() as $formId => $form): ?><option value="<?= e($formId) ?>"><?= e($form['name']) ?><?= $formId === 'general' ? ' (default)' : '' ?></option><?php endforeach; ?>
    </select></div><button class="btn btn-primary" type="submit">Continue</button>
</form>
