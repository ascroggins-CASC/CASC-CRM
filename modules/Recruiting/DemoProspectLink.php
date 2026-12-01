<?php
declare(strict_types=1);

namespace App\Modules\Recruiting;

use App\Modules\Applications\ApplicationValidation;

require_once __DIR__ . '/ProspectMatcher.php';

/** Administrator-only local preview; never a source of authenticated identity. */
final class DemoProspectLink
{
    public static function pending(): ?array
    {
        $pending = $_SESSION['prospect_link_preview'] ?? null;
        if (!is_array($pending) || $pending['expires'] < time()) {
            unset($_SESSION['prospect_link_preview']);
            return null;
        }
        return $pending;
    }

    public static function begin(array $input): void
    {
        unset($_SESSION['prospect_link_preview'], $_SESSION['prospect_link_result']);
        $identity = [];
        foreach (['first_name' => 100, 'last_name' => 100, 'email' => 254, 'date_of_birth' => 10] as $key => $limit) {
            $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
            if ($value === '' || strlen($value) > $limit) { throw new ApplicationValidation(['Enter a name, valid email, and date of birth.']); }
            $identity[$key] = $value;
        }
        if (!filter_var($identity['email'], FILTER_VALIDATE_EMAIL)
            || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $identity['date_of_birth'])
            || (\DateTimeImmutable::createFromFormat('!Y-m-d', $identity['date_of_birth']) ?: null)?->format('Y-m-d') !== $identity['date_of_birth']
            || $identity['date_of_birth'] > date('Y-m-d')) { throw new ApplicationValidation(['Enter a valid email and date of birth that is not in the future.']); }
        // Only this loopback/admin preview simulates verification. Never copy this into public registration.
        $identity['email_verified'] = true;
        $matches = ProspectMatcher::candidates($identity);
        if (count($matches) !== 1 || DemoRecruitment::prospect($matches[0])['account_id'] !== null) {
            $_SESSION['prospect_link_result'] = count($matches) > 1 ? 'ambiguous' : 'none';
            return;
        }
        $_SESSION['prospect_link_preview'] = ['identity' => $identity, 'prospect_id' => $matches[0],
            'account_id' => 'DEMO-' . bin2hex(random_bytes(10)), 'nonce' => bin2hex(random_bytes(24)), 'expires' => time() + 900];
    }

    public static function decide(array $input): void
    {
        $pending = self::pending();
        if ($pending === null || !is_string($input['nonce'] ?? null) || !hash_equals($pending['nonce'], $input['nonce'])) {
            throw new \RuntimeException('This preview expired or changed in another tab. Start again.', 409);
        }
        if (!in_array($input['decision'] ?? null, ['yes', 'no'], true)) { throw new ApplicationValidation(['Choose whether this is your inquiry.']); }
        unset($_SESSION['prospect_link_preview']);
        $linked = $input['decision'] === 'yes' ? ProspectMatcher::confirm($pending['identity'], $pending['account_id'], true, $pending['prospect_id']) : null;
        $_SESSION['prospect_link_result'] = $input['decision'] === 'no' ? 'declined' : ($linked === null ? 'changed' : 'linked');
    }
}
