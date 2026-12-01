<?php
declare(strict_types=1);
namespace App\Modules\Applications;

/** Applicant identity fixture only. Replace with an authenticated profile provider before deployment. */
final class DemoApplicantProfile
{
    private const OPTIONAL_FIELDS = ['core_middle_name', 'core_suffix'];

    public static function coreFields(bool $defaults = false, array $schema = []): array
    {
        $profile = $defaults ? self::current() : [];
        $fields = [];
        foreach ([['first_name', 'Legal first name', true], ['last_name', 'Legal last name', true], ['middle_name', 'Middle name', false], ['suffix', 'Suffix', false], ['email', 'Email', true]] as [$key, $label, $required]) {
            $id = 'core_' . $key;
            $wording = $schema['coreFieldText'][$id] ?? [];
            $field = ['id' => $id, 'type' => $key === 'email' ? 'email' : 'text', 'label' => $wording['label'] ?? $label, 'required' => $required, 'help' => $wording['help'] ?? '', 'options' => [], 'width' => 'half'];
            if ($defaults) { $field['defaultValue'] = $profile[$key] ?? ''; }
            $fields[] = $field;
        }
        return ['head' => $fields, 'tail' => []];
    }

    public static function validateFieldText(mixed $input): array
    {
        if (!is_array($input)) { throw new ApplicationValidation(['Enter valid wording for the built-in questions.']); }
        $allowed = array_column(self::coreFields()['head'], null, 'id');
        $result = [];
        foreach ($input as $id => $wording) {
            if (!isset($allowed[$id]) || !is_array($wording) || array_diff_key($wording, ['label'=>true,'help'=>true])) {
                throw new ApplicationValidation(['Only the labels and help text of built-in questions can be edited.']);
            }
            foreach ($wording as $key => $value) {
                if (!is_string($value) || strlen($value) > ($key === 'label' ? 160 : 500)) {
                    throw new ApplicationValidation(['Use labels up to 160 characters and help text up to 500 characters.']);
                }
                if (trim($value) !== '') { $result[$id][$key] = trim($value); }
            }
        }
        return $result;
    }

    public static function validateHiddenFields(mixed $input): array
    {
        if (!is_array($input) || !array_is_list($input)) {
            throw new ApplicationValidation(['Choose which optional identity fields to hide.']);
        }
        foreach ($input as $id) {
            if (!in_array($id, self::OPTIONAL_FIELDS, true)) {
                throw new ApplicationValidation(['Only Middle name and Suffix can be hidden.']);
            }
        }
        return array_values(array_intersect(self::OPTIONAL_FIELDS, $input));
    }

    public static function isCoreHidden(array $schema, string $id): bool
    {
        return in_array($id, self::OPTIONAL_FIELDS, true)
            && in_array($id, $schema['hiddenCoreFields'] ?? [], true);
    }

    public static function visibleCoreFields(array $schema): array
    {
        $fields = self::coreFields(false, $schema);
        $fields['head'] = array_values(array_filter(
            $fields['head'],
            static fn (array $field): bool => !self::isCoreHidden($schema, $field['id'])
        ));
        return $fields;
    }

    /** Recognize only the old optional name questions, leaving customized questions intact. */
    public static function isOptionalNameField(array $field): bool
    {
        return in_array($field['id'] ?? '', ['middle_name', 'name_suffix'], true)
            && ($field['type'] ?? '') === 'text' && empty($field['required']) && !isset($field['showWhen']);
    }

    public static function withoutOptionalNameFields(array $schema): array
    {
        $schema['fields'] = array_values(array_filter($schema['fields'], static fn(array $field): bool => !self::isOptionalNameField($field)));
        return $schema;
    }

    public static function optionalNames(array $record): array
    {
        return ['middle_name' => $record['middle_name'] ?? $record['values']['middle_name'] ?? '',
            'suffix' => $record['suffix'] ?? $record['values']['name_suffix'] ?? ''];
    }

    public static function current(): array
    {
        if (!empty($_SESSION['sample_data_disabled'])) { return ['first_name'=>'', 'last_name'=>'', 'email'=>'']; }
        // This is deliberately separate from staff roles and prospect matching.
        $_SESSION['applicant_profile_demo'] ??= ['first_name' => 'Sam', 'last_name' => 'Taylor', 'email' => 'sam.taylor@example.com'];
        return $_SESSION['applicant_profile_demo'];
    }

    public static function names(array $record): array
    {
        $legacy = preg_split('/\s+/u', trim($record['name'] ?? ''), 2) ?: ['', ''];
        return ['first_name' => $record['first_name'] ?? $legacy[0], 'last_name' => $record['last_name'] ?? ($legacy[1] ?? '')];
    }
}
