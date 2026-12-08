<?php
declare(strict_types=1);

namespace App\Modules\Signin;

use RuntimeException;

require_once __DIR__ . '/ApplicantRegistration.php';

final class ApplicantRegistrationForm
{
    private const GROUPS = [
        'personal' => ['Personal information', ['first_name', 'last_name', 'birth_date']],
        'contact' => ['Contact information', ['email', 'confirm_email', 'mobile', 'no_sms', 'address', 'address_2', 'city', 'international', 'state', 'postal_code', 'province', 'country']],
        'account' => ['Account information', ['password', 'confirm_password']],
    ];
    private const OPTIONAL_FIELDS = ['no_sms', 'address_2', 'international', 'province'];
    private const ATTACHMENTS = ['no_sms' => 'mobile', 'international' => 'city'];

    public static function url(): string
    {
        return './?page=signin&tab=applicant&edit=registration';
    }

    private static function path(): string
    {
        return dirname(getenv('CRM_THEME_STORE') ?: dirname(__DIR__, 2) . '/storage/site-theme.json') . '/applicant-registration-form.json';
    }

    private static function defaults(array $settings): array
    {
        $labels = [
            'no_sms' => ['Do not send text messages', 'checkbox'],
            'international' => ['International address', 'checkbox'],
            'state' => ['State or territory', 'select'],
            'password' => ['Password', 'password'],
            'confirm_password' => ['Confirm password', 'password'],
        ];

        $fields = [];
        foreach (self::GROUPS as $group => [$title, $keys]) {
            $fields[] = [
                'id' => $group, 'type' => 'section', 'label' => $title,
                'help' => $group === 'account' ? 'Use at least 8 characters.' : '',
                'required' => false, 'options' => [],
            ];
            foreach ($keys as $key) {
                [$label, $type] = $labels[$key] ?? ApplicantRegistration::CONTACT_FIELDS[$key];
                $fields[] = [
                    'id' => $key, 'type' => $type, 'label' => $label, 'help' => '',
                    'required' => !in_array($key, self::OPTIONAL_FIELDS, true),
                    'options' => $key === 'state' ? array_values(ApplicantRegistration::STATES) : [],
                    'width' => in_array($key, ['address','address_2'], true) ? 'full' : 'half',
                ];
                if (isset(self::ATTACHMENTS[$key])) {
                    $fields[array_key_last($fields)]['attachedTo'] = self::ATTACHMENTS[$key];
                }
            }
        }
        return ['name' => $settings['register'], 'description' => '', 'firstStep' => 'Your details', 'revision' => 0, 'fields' => $fields];
    }

    public static function schema(array $settings): array
    {
        $defaults = self::defaults($settings);
        if (!is_file(self::path())) { return $defaults; }
        $raw = @file_get_contents(self::path());
        $saved = $raw === false ? null : json_decode($raw, true);
        if (!is_array($saved) || !is_int($saved['revision'] ?? null) || $saved['revision'] < 1) { return $defaults; }
        try {
            return self::validate($saved, $defaults) + ['revision' => $saved['revision']];
        } catch (RuntimeException) {
            return $defaults;
        }
    }

    private static function text(mixed $value, int $limit, bool $required = false): string
    {
        if (!is_string($value) || strlen($value) > $limit || ($required && trim($value) === '') || preg_match('//u', $value) !== 1) {
            throw new RuntimeException('Check the form title, labels, and help text.', 422);
        }
        return trim($value);
    }

    private static function validate(array $input, array $defaults): array
    {
        $expected = array_column($defaults['fields'], null, 'id');
        $sections = array_keys(self::GROUPS);
        $sectionIndex = 0;
        $allowed = [];
        $fields = [];
        if (!is_array($input['fields'] ?? null) || !array_is_list($input['fields']) || count($input['fields']) !== count($expected)) {
            throw new RuntimeException('Keep the registration fields required for account creation.', 422);
        }
        foreach ($input['fields'] as $field) {
            $key = $field['id'] ?? null;
            if (!is_string($key) || !isset($expected[$key])) {
                throw new RuntimeException('Use each registration question once.', 422);
            }
            $original = $expected[$key];
            if ($original['type'] === 'section') {
                if ($allowed !== [] || ($sections[$sectionIndex] ?? null) !== $key) {
                    throw new RuntimeException('Keep questions in their registration sections.', 422);
                }
                $allowed = array_fill_keys(self::GROUPS[$key][1], true);
                $sectionIndex++;
            } else {
                if (!isset($allowed[$key])) { throw new RuntimeException('Keep questions in their registration sections.', 422); }
                unset($allowed[$key]);
                $original['width'] = ($field['width'] ?? '') === 'half' ? 'half' : 'full';
            }
            if (($field['type'] ?? null) !== $original['type'] || ($field['required'] ?? null) !== $original['required']) {
                throw new RuntimeException('Account field types and validation are fixed.', 422);
            }
            unset($expected[$key]);
            if ($original['type'] === 'section') {
                $original['label'] = self::text($field['label'] ?? null, 160, true);
            }
            $original['help'] = self::text($field['help'] ?? '', 500);
            $fields[] = $original;
        }
        $attachments = [];
        $ordered = [];
        foreach ($fields as $field) {
            if (isset($field['attachedTo'])) {
                $attachments[$field['attachedTo']] = $field;
            }
        }
        foreach ($fields as $field) {
            if (isset($field['attachedTo'])) { continue; }
            $ordered[] = $field;
            if (isset($attachments[$field['id']])) {
                $ordered[] = array_replace($attachments[$field['id']], ['width' => $field['width']]);
            }
        }
        return [
            'name' => self::text($input['name'] ?? null, 120, true),
            'description' => self::text($input['description'] ?? '', 1000),
            'firstStep' => $defaults['firstStep'],
            'fields' => $ordered,
        ];
    }

    public static function save(array $request, array $settings): array
    {
        $raw = $request['schema'] ?? null;
        $payload = is_string($raw) && strlen($raw) <= 64000 ? json_decode($raw, true) : null;
        if (!is_array($payload)) { throw new RuntimeException('The registration form could not be read.', 422); }
        $updated = self::validate($payload, self::defaults($settings));
        $path = self::path();
        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false) { throw new RuntimeException('The registration form could not be saved.', 503); }
        $temporary = false;
        try {
            if (!flock($lock, LOCK_EX)) { throw new RuntimeException('The registration form is busy.', 503); }
            $revision = self::schema($settings)['revision'];
            if (($request['revision'] ?? null) !== (string) $revision) {
                throw new RuntimeException('The registration form changed in another tab. Reload before saving.', 409);
            }
            $updated['revision'] = $revision + 1;
            $temporary = tempnam(dirname($path), 'registration-');
            if ($temporary === false || file_put_contents($temporary, json_encode($updated, JSON_THROW_ON_ERROR)) === false || !rename($temporary, $path)) {
                throw new RuntimeException('The registration form could not be saved.', 503);
            }
            return $updated;
        } finally {
            if (is_string($temporary) && is_file($temporary)) { unlink($temporary); }
            fclose($lock);
        }
    }
}
