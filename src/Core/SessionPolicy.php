<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

require_once __DIR__ . '/PrivateSettingsFile.php';

final class SessionPolicy
{
    public const DEFAULTS = ['staff_idle' => 60, 'staff_maximum' => 720, 'applicant_maximum' => 60, 'warning' => 5];
    public const MAX_MINUTES = 1440;
    public const MINUTES = ['staff_idle' => [5, self::MAX_MINUTES], 'staff_maximum' => [5, self::MAX_MINUTES],
        'applicant_maximum' => [5, self::MAX_MINUTES], 'warning' => [1, 30]];

    public static function current(): array
    {
        $stored = (new PrivateSettingsFile('session-policy'))->read();
        $values = array_replace(self::DEFAULTS, array_intersect_key($stored['values'], self::DEFAULTS));
        return ['revision' => $stored['revision'], 'values' => self::validate($values)];
    }

    public static function save(array $input): void
    {
        $values = self::validate($input);
        (new PrivateSettingsFile('session-policy'))->save($input['revision'] ?? null, static fn (): array => $values);
    }

    private static function validate(array $input): array
    {
        $values = [];
        foreach (self::MINUTES as $key => [$min, $max]) {
            $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            if ($value === false) { throw new RuntimeException('Enter whole minutes within the displayed ranges.', 422); }
            $values[$key] = $value;
        }
        if ($values['staff_idle'] > $values['staff_maximum']) {
            throw new RuntimeException('The staff inactivity timeout must be at most the staff maximum session length.', 422);
        }
        if ($values['warning'] >= min($values['staff_idle'], $values['staff_maximum'], $values['applicant_maximum'])) {
            throw new RuntimeException('The warning must be shorter than each session timeout.', 422);
        }
        return $values;
    }
}
