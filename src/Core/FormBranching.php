<?php
declare(strict_types=1);
namespace App\Core;
use App\Modules\Applications\ApplicationValidation;

/** Forward-only question visibility, using stable choice codes from each schema snapshot. */
final class FormBranching
{
    public static function normalize(array $fields): array
    {
        $previous = [];
        foreach ($fields as &$field) {
            $rule = $field['showWhen'] ?? null;
            unset($field['showWhen']);
            if ($rule !== null) {
                $source = is_array($rule) && is_string($rule['field'] ?? null) ? ($previous[$rule['field']] ?? null) : null;
                if ($field['type'] === 'step' || !$source || !in_array($source['type'], ['select','radio','checkbox'], true)
                    || !in_array($rule['operator'] ?? null, ['equals','notEquals'], true) || !is_string($rule['value'] ?? null)
                    || !in_array($rule['value'], $source['type'] === 'checkbox' ? ['1','0'] : $source['options'], true)) {
                    throw new ApplicationValidation(['Branching for "' . $field['label'] . '" must use a valid choice from an earlier dropdown, single-choice or checkbox question. Steps cannot have visibility rules.']);
                }
                $field['showWhen'] = ['field'=>$rule['field'], 'operator'=>$rule['operator'], 'value'=>$rule['value']];
            }
            $previous[$field['id']] = $field;
        }
        unset($field);
        return $fields;
    }

    public static function visibility(array $fields, array $answers): array
    {
        $visible = []; $previous = []; $sectionVisible = true;
        foreach ($fields as $field) {
            $matches = true;
            if (isset($field['showWhen'])) {
                $rule = $field['showWhen']; $source = $previous[$rule['field']] ?? null;
                $raw = $answers[$rule['field']] ?? '';
                $value = is_string($raw) ? trim($raw) : '';
                if (($source['type'] ?? '') === 'checkbox' && $value === '') { $value = '0'; }
                $valid = $source && in_array($value, $source['type'] === 'checkbox' ? ['1','0'] : $source['options'], true);
                $matches = !empty($visible[$rule['field']]) && $valid && ($rule['operator'] === 'equals' ? $value === $rule['value'] : $value !== $rule['value']);
            }
            if ($field['type'] === 'step') { $sectionVisible = true; $visible[$field['id']] = true; }
            elseif ($field['type'] === 'section') { $sectionVisible = $matches; $visible[$field['id']] = $matches; }
            else { $visible[$field['id']] = $sectionVisible && $matches; }
            $previous[$field['id']] = $field;
        }
        return $visible;
    }
}
