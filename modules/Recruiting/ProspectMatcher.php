<?php
declare(strict_types=1);

namespace App\Modules\Recruiting;

/** Matching rule for a trusted, verified identity. This does not create accounts. */
final class ProspectMatcher
{
    private static function name(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /** Caller must use trusted account details after email verification, not raw public search input. */
    public static function candidates(array $identity): array
    {
        foreach (['first_name', 'last_name', 'date_of_birth', 'email'] as $key) {
            if (!is_string($identity[$key] ?? null) || trim($identity[$key]) === '') { return []; }
        }
        if (strlen($identity['first_name']) > 100 || strlen($identity['last_name']) > 100 || strlen($identity['email']) > 254
            || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $identity['date_of_birth']) || $identity['date_of_birth'] > date('Y-m-d')) { return []; }
        if (($identity['email_verified'] ?? false) !== true || !filter_var(trim($identity['email']), FILTER_VALIDATE_EMAIL)
            || (\DateTimeImmutable::createFromFormat('!Y-m-d', $identity['date_of_birth']) ?: null)?->format('Y-m-d') !== $identity['date_of_birth']) { return []; }
        return array_keys(array_filter(DemoRecruitment::prospects(), static fn ($p) => self::name($p['first_name']) === self::name($identity['first_name'])
            && self::name($p['last_name']) === self::name($identity['last_name'])
            && $p['date_of_birth'] === $identity['date_of_birth']
            && strtolower(trim($p['email'])) === strtolower(trim($identity['email']))));
    }

    /** Link only after "Yes, that's me", and only for one exact candidate. */
    public static function confirm(array $identity, string $accountId, bool $confirmed, ?string $expectedProspectId = null): ?string
    {
        if (!$confirmed || trim($accountId) === '' || strlen($accountId) > 80 || preg_match('/[\x00-\x20\x7f]/', $accountId)) { return null; }
        $matches = self::candidates($identity);
        if (count($matches) !== 1) { return null; }
        $id = $matches[0]; $existing = DemoRecruitment::prospect($id)['account_id'];
        if ($expectedProspectId !== null && $id !== $expectedProspectId) { return null; }
        if ($existing !== null && $existing !== $accountId) { return null; }
        foreach (DemoRecruitment::prospects() as $prospect) {
            if ($prospect['id'] !== $id && $prospect['account_id'] === $accountId) { return null; }
        }
        $_SESSION['recruitment_demo']['prospects'][$id]['account_id'] = $accountId;
        $_SESSION['recruitment_demo']['prospects'][$id]['linked_at'] ??= gmdate('Y-m-d H:i:s');
        return $id;
    }
}
