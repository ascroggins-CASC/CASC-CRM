<?php
declare(strict_types=1);

namespace App\Modules\Signin;

final class ApplicantRegistration
{
    public const STATES = [
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California',
        'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia',
        'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois',
        'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana',
        'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota',
        'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
        'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
        'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
        'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina',
        'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont',
        'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
        'AS' => 'American Samoa', 'GU' => 'Guam', 'MP' => 'Northern Mariana Islands', 'PR' => 'Puerto Rico',
        'VI' => 'U.S. Virgin Islands',
    ];

    public const CONTACT_FIELDS = [
        'first_name' => ['First name', 'text', 'given-name', 100],
        'last_name' => ['Last name', 'text', 'family-name', 100],
        'birth_date' => ['Birth date', 'date', 'bday', 10],
        'email' => ['Email address', 'email', 'email', 254],
        'confirm_email' => ['Confirm email address', 'email', 'off', 254],
        'mobile' => ['Mobile phone', 'tel', 'tel', 40],
        'address' => ['Mailing address', 'text', 'address-line1', 200],
        'address_2' => ['Apartment or suite (optional)', 'text', 'address-line2', 100],
        'city' => ['City', 'text', 'address-level2', 100],
        'province' => ['State or province (if applicable)', 'text', 'address-level1', 100],
        'postal_code' => ['ZIP or postal code', 'text', 'postal-code', 20],
        'country' => ['Country', 'text', 'country-name', 100],
    ];

    public static function email(mixed $value): string
    {
        return is_string($value) ? strtolower(trim($value)) : '';
    }

    public static function validate(array $input, ?string $verifiedEmail = null, bool $passwordRequired = true): array
    {
        $profile = [];
        $errors = [];
        $international = ($input['international'] ?? '') === '1';
        foreach (self::CONTACT_FIELDS as $name => [$label, , , $limit]) {
            $value = is_string($input[$name] ?? null) ? trim($input[$name]) : '';
            $optional = $name === 'address_2'
                || ($international && in_array($name, ['province', 'postal_code'], true))
                || (!$international && in_array($name, ['province', 'country'], true))
                || ($verifiedEmail !== null && in_array($name, ['email', 'confirm_email'], true));
            if ((!$optional && $value === '') || strlen($value) > $limit || preg_match('/\A[^\p{Cc}]*\z/u', $value) !== 1) {
                $errors[] = 'Enter a valid value for ' . strtolower($label) . '.';
            }
            $profile[$name] = $value;
        }

        $dob = $profile['birth_date'];
        $date = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $dob) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $dob) : false;
        if (!$date || $date->format('Y-m-d') !== $dob || $dob > date('Y-m-d') || $dob < '1900-01-01') {
            $errors[] = 'Enter a valid birth date.';
        }
        if ($verifiedEmail === null) {
            $email = self::email($profile['email']);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $email !== self::email($profile['confirm_email'])) {
                $errors[] = 'Enter a valid email address and make sure both email entries match.';
            }
        }
        if ($passwordRequired) {
            $password = $input['password'] ?? null;
            if (!is_string($password) || strlen($password) > 72 || preg_match_all('/./us', $password) < 8
                || str_contains($password, "\0") || $password !== ($input['confirm_password'] ?? null)) {
                $errors[] = 'Enter matching passwords of at least 8 characters, up to 72 bytes.';
            }
        }
        $digits = preg_replace('/\D/', '', $profile['mobile']);
        if (strlen($digits) < 7 || strlen($digits) > 15 || !preg_match('/\A[+0-9(). -]+\z/', $profile['mobile'])) {
            $errors[] = 'Enter a valid mobile phone number, including the country code if needed.';
        }
        if (!$international) {
            $state = is_string($input['state'] ?? null) ? $input['state'] : '';
            if (!isset(self::STATES[$state])) {
                $errors[] = 'Choose a U.S. state or territory.';
            }
            if (!preg_match('/\A[0-9]{5}(?:-[0-9]{4})?\z/', $profile['postal_code'])) {
                $errors[] = 'Enter a valid U.S. ZIP code.';
            }
            $profile['province'] = $state;
            $profile['country'] = 'United States';
        }

        if ($errors !== []) {
            return ['errors' => array_values(array_unique($errors))];
        }
        $profile['email'] = $verifiedEmail ?? $email;
        unset($profile['confirm_email']);
        $profile['international'] = $international;
        $profile['no_sms'] = ($input['no_sms'] ?? '') === '1';
        return ['profile' => $profile];
    }
}
