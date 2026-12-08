<?php
declare(strict_types=1);

namespace App\Modules\Recruiting;

use App\Modules\Applications\DemoApplications;
use App\Modules\Applications\ApplicationValidation;
use App\Modules\ValidationLists\DemoValidationLists as Lists;

/** A separate inquiry form, using shared list resolution and schema validation. */
final class DemoRecruitmentForms
{
    public static function coreFields(): array
    {
        $field = static fn ($id, $type, $label, $required = false, $options = []) => compact('id', 'type', 'label', 'required', 'options') + ['help' => '', 'width' => $type === 'textarea' ? 'full' : 'half'];
        return ['head' => [$field('core_first', 'text', 'First name', true), $field('core_last', 'text', 'Last name', true),
            $field('core_email', 'email', 'Email', true), $field('core_phone', 'tel', 'Phone'), $field('core_school', 'text', 'School'), $field('core_dob', 'date', 'Date of birth')],
            'tail' => [$field('core_preference', 'select', 'Preferred way to reach you', true, ['Email', 'Phone']), $field('core_subject', 'text', 'What is your question about?', true), $field('core_message', 'textarea', 'Your question', true)]];
    }

    public static function seed(): void
    {
        Lists::seed();
        $_SESSION['recruitment_form'] ??= self::starterForm();
    }

    private static function starterForm(): array
    {
        return ['name' => 'What would you like to know?',
            'description' => 'Explore programs, ask about campus visits, or tell us how we can help. No account needed.',
            'revision' => 1, 'fields' => [
                ['id' => 'program', 'type' => 'select', 'label' => 'Program of interest', 'help' => 'Choose a program, or leave this blank if you are still exploring.', 'required' => false, 'listId' => 'academic_programs', 'options' => []],
                ['id' => 'term', 'type' => 'select', 'label' => 'When would you like to start?', 'help' => '', 'required' => false, 'listId' => 'terms', 'options' => []],
            ]];
    }

    public static function isStarterForm(array $form): bool
    {
        return \App\Core\SampleData::matchesStarterForm($form, self::starterForm());
    }

    public static function forms(): array
    {
        self::seed();
        $general = $_SESSION['recruitment_form'];
        return ($general === [] ? [] : ['general' => $general]) + ($_SESSION['recruitment_forms'] ?? []);
    }

    public static function schema(string $formId = 'general'): array
    {
        $schema = self::forms()[$formId] ?? null;
        if ($schema === null) { throw new \RuntimeException('Recruitment form not found.', 404); }
        return Lists::resolveSchema($schema);
    }

    public static function createForm(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || strlen($name) > 120) { throw new ApplicationValidation(['Enter a form name of 120 characters or fewer.']); }
        if (count(self::forms()) >= 50) { throw new ApplicationValidation(['This demo supports up to 50 Recruitment forms.']); }
        $id = 'form_' . bin2hex(random_bytes(8));
        $_SESSION['recruitment_forms'][$id] = ['name' => trim($name), 'description' => '', 'firstStep' => 'Your details', 'revision' => 1, 'fields' => []];
        return $id;
    }

    public static function saveSchema(mixed $input, int $revision, string $formId = 'general'): array
    {
        if ($revision !== self::schema($formId)['revision']) { throw new \RuntimeException('This inquiry form or one of its lists changed. Reload before saving.', 409); }
        if (is_array($input) && !isset($input['fieldMapping']) && isset(self::forms()[$formId]['fieldMapping'])) { $input['fieldMapping'] = self::forms()[$formId]['fieldMapping']; }
        $schema = DemoApplications::validateSchema($input);
        Lists::assertNewReferencesAllowed($schema,self::forms()[$formId]);
        if (isset($schema['fieldMapping'])) { $schema['fieldMapping'] = \App\Modules\Applications\FormMappings::normalize($schema['fieldMapping'], true); }
        $schema['revision'] = $revision + 1;
        if ($formId === 'general') { $_SESSION['recruitment_form'] = Lists::definitionSchema($schema); }
        else { $_SESSION['recruitment_forms'][$formId] = Lists::definitionSchema($schema); }
        return $schema;
    }

    public static function deleteForm(string $id, int $revision): void
    {
        $form = self::forms()[$id] ?? null;
        if ($form === null) { throw new \RuntimeException('Recruitment form not found.', 404); }
        if ($form['revision'] !== $revision) { throw new \RuntimeException('This form changed. Reload before deleting.', 409); }
        if ($id === 'general') {
            if (!self::isStarterForm($form) || \App\Core\FormUsage::starterUsed('recruitment')) {
                throw new \RuntimeException('Only an untouched example form without saved inquiries can be removed.', 422);
            }
            $_SESSION['recruitment_form'] = [];
            return;
        }
        if (\App\Core\FormUsage::used('recruitment', $id)) { throw new \RuntimeException('This form has been used by an inquiry and cannot be deleted.', 422); }
        unset($_SESSION['recruitment_forms'][$id]);
    }

    /** The HTTP caller decides whether an explicit existing prospect ID is allowed. */
    public static function record(array $input): string
    {
        $formId = $input['form_id'] ?? 'general';
        if (!is_string($formId)) { throw new ApplicationValidation(['Choose a valid Recruitment form.']); }
        $schema = self::schema($formId);
        if (!is_string($input['form_revision'] ?? null) || !ctype_digit($input['form_revision']) || (int) $input['form_revision'] !== $schema['revision']) {
            throw new \RuntimeException('This inquiry form changed while you were completing it. Review the current questions before sending again.', 409);
        }
        try { $answers = DemoApplications::validateAnswers($schema, $input['answers'] ?? [], true); }
        catch (ApplicationValidation $error) { throw new ApplicationValidation(array_map(static fn ($message) => str_replace(' is required for review.', ' is required.', $message), $error->errors)); }
        // Store a display label on the prospect; the inquiry retains the stable code and schema snapshot.
        $input['program_interest'] = '';
        foreach ($schema['fields'] as $field) {
            if ($field['id'] !== 'program') { continue; }
            $answer = $answers['program'] ?? '';
            if (in_array($field['type'], ['select', 'radio'], true)) {
                $choices = $field['optionDetails'] ?? array_map(static fn ($option) => ['code' => $option, 'label' => $option], $field['options']);
                foreach ($choices as $choice) { if ($choice['code'] === $answer) { $input['program_interest'] = $choice['label']; } }
            } else { $input['program_interest'] = substr($answer, 0, 160); }
        }
        $id = DemoRecruitment::record($input);
        Lists::rememberUsage($schema, $answers);
        $_SESSION['recruitment_demo']['inquiries'][$id]['schema'] = $schema;
        $_SESSION['recruitment_demo']['inquiries'][$id]['values'] = $answers;
        $_SESSION['recruitment_demo']['inquiries'][$id]['form_id'] = $formId;
        \App\Core\FormUsage::remember('recruitment', $formId);
        return $id;
    }
}
