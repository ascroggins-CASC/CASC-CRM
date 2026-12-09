<?php
declare(strict_types=1);

namespace App\Modules\Signin;

use App\Core\Database;
use App\Core\SessionPolicy;
use PDO;
use PDOException;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/src/Core/Database.php';
require_once dirname(__DIR__, 2) . '/src/Core/SessionPolicy.php';

final class ApplicantAccounts
{
    public static function enabled(): bool
    {
        return self::allowsFpmRequest(PHP_SAPI, getenv('CRM_APPLICANT_FPM', true), $_SERVER['HTTPS'] ?? null,
            $_SERVER['CRM_APPLICANT_SITE'] ?? null);
    }

    public static function allowsFpmRequest(string $sapi, string|false $poolSetting, mixed $https, mixed $siteSetting = null): bool
    {
        // The Nginx FastCGI parameter is a server setting. Request headers have an HTTP_ prefix.
        return $sapi === 'fpm-fcgi' && $https === 'on' && ($siteSetting === '1' || $poolSetting === '1');
    }

    public static function start(): void
    {
        $directory = dirname(__DIR__, 2) . '/storage/applicant-sessions';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Applicant sessions are unavailable.', 503);
        }
        session_save_path($directory);
        session_name('cocampus_applicant');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) (SessionPolicy::MAX_MINUTES * 60));
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/applicant.php', 'secure' => true]);
        if (!session_start()) {
            throw new RuntimeException('Applicant sessions are unavailable.', 503);
        }
    }

    public static function findGoogle(string $subject): ?string
    {
        $select = Database::connect()->prepare('SELECT person_id FROM applicant_accounts WHERE google_subject = ?');
        $select->execute([$subject]);
        $id = $select->fetchColumn();
        return $id === false ? null : $id;
    }

    public static function authenticate(PDO $db, string $email, mixed $password): ?string
    {
        if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
            return null;
        }
        $select = $db->prepare('SELECT a.person_id, a.password_hash FROM applicant_accounts a JOIN people p ON p.id = a.person_id WHERE p.email = ? AND a.password_hash IS NOT NULL');
        $select->execute([$email]);
        $account = $select->fetch();
        $dummyHash = '$argon2id$v=19$m=65536,t=4,p=1$bVZFaUZEUGRuUVFnOXZ5TQ$jBnIZMS0xeL2RNa2LHPL05U96kEB8N/69AULOS9+Nf8';
        return password_verify($password, $account['password_hash'] ?? $dummyHash) && $account ? $account['person_id'] : null;
    }

    public static function registerEmail(array $profile, string $password): string
    {
        return self::register($profile, null, password_hash($password, PASSWORD_ARGON2ID));
    }

    public static function registerGoogle(array $profile, string $subject): string
    {
        return self::register($profile, $subject, null);
    }

    private static function register(array $profile, ?string $subject, ?string $passwordHash): string
    {
        $db = Database::connect();
        $id = 'APP-' . bin2hex(random_bytes(12));
        $db->beginTransaction();
        try {
            $person = $db->prepare('INSERT INTO people (id, first_name, last_name, email, birth_date, mobile, no_sms, address, address_2, city, province, postal_code, country, international) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $person->execute([
                $id, $profile['first_name'], $profile['last_name'], $profile['email'], $profile['birth_date'], $profile['mobile'],
                (int) $profile['no_sms'], $profile['address'], $profile['address_2'], $profile['city'], $profile['province'],
                $profile['postal_code'], $profile['country'], (int) $profile['international'],
            ]);
            if ($passwordHash === null) {
                $account = $db->prepare('INSERT INTO applicant_accounts (person_id, google_subject, email_verified_at) VALUES (?, ?, CURRENT_TIMESTAMP)');
                $account->execute([$id, $subject]);
            } else {
                $account = $db->prepare('INSERT INTO applicant_accounts (person_id, password_hash, email_verified_at) VALUES (?, ?, CURRENT_TIMESTAMP)');
                $account->execute([$id, $passwordHash]);
            }
            $db->commit();
            return $id;
        } catch (PDOException $error) {
            $db->rollBack();
            if ($error->getCode() === '23000') {
                $existing = $subject === null ? null : self::findGoogle($subject);
                if ($existing !== null) {
                    return $existing;
                }
                throw new RuntimeException('An applicant record already uses this email. Contact the admissions office for help.', 409);
            }
            throw new RuntimeException('The applicant account could not be saved.', 503);
        }
    }

    public static function signIn(string $id): void
    {
        $policy = SessionPolicy::current()['values'];
        session_regenerate_id(true);
        $_SESSION = ['applicant_account' => ['id' => $id,
            'expires' => time() + $policy['applicant_maximum'] * 60, 'warning' => $policy['warning'] * 60]];
    }

    public static function sessionStatus(): array
    {
        $account = $_SESSION['applicant_account'] ?? [];
        return ['remaining' => max(0, ($account['expires'] ?? 0) - time()),
            'warning' => $account['warning'] ?? SessionPolicy::DEFAULTS['warning'] * 60, 'extendable' => false];
    }

    public static function user(): ?array
    {
        $account = $_SESSION['applicant_account'] ?? [];
        if (self::sessionStatus()['remaining'] === 0) {
            return null;
        }
        $select = Database::connect()->prepare('SELECT p.id, p.first_name, p.last_name FROM people p JOIN applicant_accounts a ON a.person_id = p.id WHERE p.id = ?');
        $select->execute([$account['id']]);
        return $select->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function people(?string $id = null): array
    {
        $sql = 'SELECT p.* FROM people p JOIN applicant_accounts a ON a.person_id = p.id';
        $db = Database::connect();
        if ($id === null) {
            $query = $db->query($sql . ' ORDER BY p.created_at DESC, p.id DESC');
        } else {
            $query = $db->prepare($sql . ' WHERE p.id = ?');
            $query->execute([$id]);
        }
        $people = [];
        foreach ($query as $profile) {
            $people[$profile['id']] = DemoApplicantAccounts::person($profile);
        }
        return $people;
    }
}
