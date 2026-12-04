<?php
declare(strict_types=1);

namespace App\Modules\Signin;

use PDO;
use RuntimeException;

final class ApplicantRateLimit
{
    public static function check(PDO $db, string $action, string $address, string $email = ''): void
    {
        [$window, $ipLimit, $emailLimit] = match ($action) {
            'verification-send' => [3600, 60, 3],
            'verification-confirm' => [900, 60, 0],
            'register' => [3600, 80, 12],
            'password-login' => [900, 120, 12],
        };
        $ip = @inet_pton($address);
        $ip = $ip === false ? 'unknown' : bin2hex($ip);
        $now = time();
        $expires = (intdiv($now, $window) + 1) * $window;
        if (random_int(1, 32) === 1) {
            $db->prepare('DELETE FROM applicant_rate_limits WHERE expires_at <= ? ORDER BY expires_at LIMIT 500')->execute([$now]);
        }

        $db->beginTransaction();
        try {
            $allowed = self::increment($db, $action . ':ip:' . $ip, $expires, $ipLimit);
            if ($allowed && $emailLimit > 0 && $email !== '') {
                $allowed = self::increment($db, $action . ':email:' . $email, $expires, $emailLimit);
            }
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $error;
        }
        if (!$allowed) {
            throw new RuntimeException('Too many attempts. Please wait and try again.', 429);
        }
    }

    private static function increment(PDO $db, string $scope, int $expires, int $limit): bool
    {
        $key = hash('sha256', $scope . ':' . $expires, true);
        $update = $db->prepare('INSERT INTO applicant_rate_limits (bucket_key, attempts, expires_at) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE attempts = LEAST(attempts + 1, ?)');
        $update->execute([$key, $expires, $limit + 1]);
        $read = $db->prepare('SELECT attempts FROM applicant_rate_limits WHERE bucket_key = ? FOR UPDATE');
        $read->execute([$key]);
        return (int) $read->fetchColumn() <= $limit;
    }
}
