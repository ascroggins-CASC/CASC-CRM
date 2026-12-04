<?php
declare(strict_types=1);

namespace App\Modules\Signin;

final class DemoApplicantAccounts
{
    public static function register(array $profile, string $password): void
    {
        $accounts = $_SESSION['demo_applicant_accounts'] ?? [];
        if (isset($accounts[$profile['email']])) {
            throw new \RuntimeException('An account with this email already exists in this preview. Try signing in.', 409);
        }
        if (count($accounts) >= 25) {
            throw new \RuntimeException('This preview has reached its sample account limit.', 422);
        }
        $profile['id'] = 'APP-' . bin2hex(random_bytes(12));
        $profile['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        $profile['confirmed'] = false;
        $_SESSION['demo_applicant_accounts'][$profile['email']] = $profile;
        $_SESSION['demo_pending_applicant'] = $profile['email'];
    }

    public static function pending(): bool
    {
        $email = $_SESSION['demo_pending_applicant'] ?? '';
        return isset($_SESSION['demo_applicant_accounts'][$email]) && !$_SESSION['demo_applicant_accounts'][$email]['confirmed'];
    }

    public static function confirm(): bool
    {
        if (!self::pending()) {
            return false;
        }
        $email = $_SESSION['demo_pending_applicant'];
        $_SESSION['demo_applicant_accounts'][$email]['confirmed'] = true;
        self::startAccount($email);
        return true;
    }

    public static function authenticate(string $email, mixed $password): bool
    {
        $record = $_SESSION['demo_applicant_accounts'][$email] ?? null;
        if (!$record || !$record['confirmed'] || !is_string($password) || strlen($password) > 72
            || !password_verify($password, $record['password_hash'])) {
            return false;
        }
        self::startAccount($email);
        return true;
    }

    private static function startAccount(string $email): void
    {
        session_regenerate_id(true);
        unset($_SESSION['demo_pending_applicant'], $_SESSION['applicant_csrf']);
        $_SESSION['demo_signed_in_applicant'] = $email;
    }

    public static function signOut(): void
    {
        unset($_SESSION['demo_signed_in_applicant'], $_SESSION['demo_pending_applicant'], $_SESSION['applicant_csrf']);
        session_regenerate_id(true);
    }

    public static function user(): ?array
    {
        $email = $_SESSION['demo_signed_in_applicant'] ?? '';
        $record = $_SESSION['demo_applicant_accounts'][$email] ?? null;
        return $record && $record['confirmed'] ? $record : null;
    }

    public static function people(): array
    {
        $people = [];
        foreach ($_SESSION['demo_applicant_accounts'] ?? [] as $account) {
            if (!$account['confirmed']) {
                continue;
            }
            $people[$account['id']] = self::person($account);
        }
        return $people;
    }

    public static function person(array $profile): array
    {
        return [
            'name' => $profile['first_name'] . ' ' . $profile['last_name'],
            'email' => $profile['email'],
            'program' => 'Not selected',
            'term' => 'Not selected',
            'stage' => 'Applicant',
            'owner' => 'Unassigned',
            'school' => 'Not provided',
            'note' => 'Created through the applicant portal.',
            'applicant_profile' => array_intersect_key($profile, array_flip([
                'birth_date', 'mobile', 'no_sms', 'address', 'address_2', 'city', 'province', 'postal_code', 'country',
            ])),
        ];
    }
}
