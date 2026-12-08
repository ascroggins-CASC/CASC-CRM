<?php
declare(strict_types=1);
namespace App\Core;

/** Disable built-in fixtures without touching accounts, form/list configuration or manually entered records. */
final class SampleData
{
    public static function path(): string
    {
        return (getenv('CRM_STAFF_STORE') ? dirname(getenv('CRM_STAFF_STORE')) : dirname(__DIR__, 2) . '/storage') . '/sample-data-disabled';
    }
    public static function disabled(): bool { return is_file(self::path()); }

    public static function includesExamples(): bool { return $_SESSION['include_examples'] ?? true; }

    public static function disable(): void
    {
        if (@file_put_contents(self::path(), "Built-in fictional workspace records are disabled.\n", LOCK_EX) === false) {
            throw new \RuntimeException('The sample data setting could not be saved.', 503);
        }
        self::apply();
    }

    public static function isUntouchedRecord(array $record): bool
    {
        return ($record['revision'] ?? null) === 1 && in_array($record['id'] ?? '', [
            'APP-1001', 'APP-1002', 'APP-1003', 'APP-1004', 'APP-1005',
            'INQ-1001', 'INQ-1002', 'INQ-1003',
        ], true);
    }

    public static function matchesStarterForm(array $form, array $starter): bool
    {
        if (($form['name'] ?? null) !== $starter['name'] || ($form['description'] ?? null) !== $starter['description']
            || !empty($form['fieldMapping']) || !empty($form['coreFieldText']) || !empty($form['hiddenCoreFields'])
            || ($form['firstStep'] ?? 'Your details') !== 'Your details'
            || count($form['fields'] ?? []) !== count($starter['fields'])) {
            return false;
        }
        foreach ($starter['fields'] as $index => $expected) {
            $field = $form['fields'][$index];
            foreach (['id', 'label', 'type', 'help', 'required'] as $key) {
                if (($field[$key] ?? null) !== $expected[$key]) { return false; }
            }
            if (!empty($field['width']) || !empty($field['startRow']) || !empty($field['showWhen'])
                || !empty($field['branching']) || !empty($field['postalLookup']) || !empty($field['fieldTemplate'])
                || !empty($field['excludedChoices'])) {
                return false;
            }
            $list = $expected['listId'] ?? match ($expected['id']) {
                'term' => 'terms', 'program' => 'academic_programs', 'student_type' => 'student_type', default => null,
            };
            if (!empty($field['listId'])) {
                if ($list === null || !in_array($field['listId'], [$list, 'example_' . $list], true)) { return false; }
            } elseif (($field['options'] ?? null) !== $expected['options']) { return false; }
        }
        return true;
    }
    public static function data(): array
    {
        return self::disabled() ? array_fill_keys(['people','admissions','scholarships','tasks','events','activity'], []) : require dirname(__DIR__) . '/Demo/data.php';
    }
    public static function apply(): void
    {
        if (!self::disabled()) { return; }
        $_SESSION['sample_data_disabled'] = true;
        foreach ($_SESSION['application_demo']['records'] ?? [] as $id => $record) {
            if (self::isUntouchedRecord($record)) { unset($_SESSION['application_demo']['records'][$id]); }
        }
        $prospectsInUse = [];
        foreach ($_SESSION['recruitment_demo']['inquiries'] ?? [] as $id => $record) {
            if (self::isUntouchedRecord($record)) { unset($_SESSION['recruitment_demo']['inquiries'][$id]); }
            else { $prospectsInUse[$record['prospect_id'] ?? ''] = true; }
        }
        foreach (['PR-1001','PR-1002','PR-1003','PR-1004','PR-1005'] as $id) {
            if (!isset($prospectsInUse[$id]) && empty($_SESSION['recruitment_demo']['prospects'][$id]['account_id'])) {
                unset($_SESSION['recruitment_demo']['prospects'][$id]);
            }
        }
        foreach (['user_1','user_2','user_3','user_4','user_5'] as $id) {
            if (($_SESSION['users_demo'][$id]['revision'] ?? null) === 1) { unset($_SESSION['users_demo'][$id]); }
        }
        unset($_SESSION['applicant_profile_demo'], $_SESSION['prospect_link_preview'], $_SESSION['prospect_link_result']);
    }
}
