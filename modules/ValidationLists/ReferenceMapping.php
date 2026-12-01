<?php
declare(strict_types=1);

namespace App\Modules\ValidationLists;

use App\Modules\Applications\ApplicationValidation;

/** Explicit scalar JSON-pointer mappings; no expressions or inferred mappings for unknown resources. */
final class ReferenceMapping
{
    public static function defaults(): array { return ['code' => '/code', 'label' => '/title', 'description' => '/description', 'active' => '', 'activeValue' => '']; }

    public static function normalize(mixed $input): array
    {
        if (!is_array($input)) { throw new ApplicationValidation(['Choose the API fields for the choice code and display label.']); }
        $mapping = [];
        foreach (['code', 'label', 'description', 'active'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || strlen($value) > 300 || ($value === '' && in_array($key, ['code', 'label'], true))
                || ($value !== '' && !preg_match('!^(?:/(?:[^~/\x00-\x1f]|~[01])+)+$!D', $value))) {
                throw new ApplicationValidation(['Select valid scalar API fields for the mapping.']);
            }
            foreach (explode('/', $value) as $part) {
                if (preg_match('/password|secret|token|ssn|socialSecurity/i', $part)) { throw new ApplicationValidation(['Sensitive fields cannot be used in a validation list.']); }
            }
            $mapping[$key] = $value;
        }
        $activeValue = $input['activeValue'] ?? '';
        if (!is_string($activeValue) || strlen($activeValue) > 120 || ($mapping['active'] !== '' && $activeValue === '')) { throw new ApplicationValidation(['Enter the value that marks a choice as active.']); }
        $mapping['activeValue'] = $activeValue;
        return $mapping;
    }

    public static function value(array $record, string $path): ?string
    {
        if ($path === '') { return null; }
        $value = $record;
        foreach (array_slice(explode('/', $path), 1) as $part) {
            $part = str_replace(['~1', '~0'], ['/', '~'], $part);
            if (!is_array($value) || !array_key_exists($part, $value)) { return null; }
            $value = $value[$part];
        }
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : (is_bool($value) ? ($value ? 'true' : 'false') : null);
    }

    public static function fields(array $records): array
    {
        $fields = [];
        $walk = static function (array $row, string $path = '', int $depth = 0) use (&$walk, &$fields): void {
            if ($depth > 8 || count($fields) >= 150) { return; }
            foreach ($row as $key => $value) {
                if (preg_match('/password|secret|token|ssn|socialSecurity/i', (string) $key)) { continue; }
                $pointer = $path . '/' . str_replace(['~', '/'], ['~0', '~1'], (string) $key);
                if (strlen($pointer) > 300) { continue; }
                if (is_array($value) && !array_is_list($value)) { $walk($value, $pointer, $depth + 1); }
                elseif (is_scalar($value) || $value === null) { $fields[$pointer] = true; }
            }
        };
        foreach (array_slice($records, 0, 20) as $row) { if (is_array($row)) { $walk($row); } }
        $result = array_keys($fields); sort($result); return array_slice($result, 0, 150);
    }

    public static function distinctValues(array $records, array $fields): array
    {
        $values = [];
        foreach ($fields as $path) {
            $values[$path] = [];
            foreach (array_slice($records, 0, 20) as $record) {
                if (!is_array($record)) { continue; }
                $value = self::value($record, $path);
                if ($value !== null && $value !== '' && strlen($value) <= 120 && !in_array($value, $values[$path], true)) { $values[$path][] = $value; }
            }
            sort($values[$path], SORT_STRING);
        }
        return $values;
    }
}
