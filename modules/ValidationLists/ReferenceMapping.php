<?php
declare(strict_types=1);

namespace App\Modules\ValidationLists;

use App\Modules\Applications\ApplicationValidation;

/** Explicit scalar JSON-pointer mappings; no expressions or inferred mappings for unknown resources. */
final class ReferenceMapping
{
    public static function defaults(): array { return ['code' => '/code', 'label' => '/title', 'description' => '/description', 'active' => '', 'activeValue' => '']; }

    public static function normalize(mixed $input, string $resource = ''): array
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
        $activeValue = array_key_exists('activeValue', $input) ? $input['activeValue'] : '';
        if (($activeValue !== null && (!is_string($activeValue) || strlen($activeValue) > 120))
            || ($mapping['active'] !== '' && $activeValue === '')) {
            throw new ApplicationValidation(['Enter the value that marks a choice as active.']);
        }
        $mapping['activeValue'] = $mapping['active'] === '' ? '' : $activeValue;
        if ($resource === 'academic-periods') {
            foreach (['termStartFrom', 'termStartThrough'] as $key) {
                $bound = $input[$key] ?? '';
                if ($bound === '') { continue; }
                if (!is_string($bound) || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $bound, $parts)
                    || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    throw new ApplicationValidation(['Enter valid term start dates.']);
                }
                $mapping[$key] = $bound;
            }
            if (isset($mapping['termStartFrom'], $mapping['termStartThrough']) && $mapping['termStartFrom'] > $mapping['termStartThrough']) {
                throw new ApplicationValidation(['The latest term start date must be on or after the earliest start date.']);
            }
        }
        return $mapping;
    }

    public static function value(array $record, string $path): ?string
    {
        return self::scalar(self::rawValue($record, $path));
    }

    public static function matchesAvailability(array $record, string $path, ?string $expected): bool
    {
        $value = self::rawValue($record, $path);
        return $expected === null ? ($value === null || $value === '') : self::scalar($value) === $expected;
    }

    private static function rawValue(array $record, string $path): mixed
    {
        if ($path === '') { return null; }
        $value = $record;
        foreach (array_slice(explode('/', $path), 1) as $part) {
            $part = str_replace(['~1', '~0'], ['/', '~'], $part);
            if (!is_array($value) || !array_key_exists($part, $value)) { return null; }
            $value = $value[$part];
        }
        return $value;
    }

    private static function scalar(mixed $value): ?string
    {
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
            $hasBlank = false;
            foreach (array_slice($records, 0, 20) as $record) {
                if (!is_array($record)) { continue; }
                $raw = self::rawValue($record, $path);
                if ($raw === null || $raw === '') {
                    $hasBlank = true;
                    continue;
                }
                $value = self::scalar($raw);
                if ($value !== null && strlen($value) <= 120 && !in_array($value, $values[$path], true)) { $values[$path][] = $value; }
            }
            sort($values[$path], SORT_STRING);
            if ($hasBlank) { array_unshift($values[$path], null); }
        }
        return $values;
    }
}
