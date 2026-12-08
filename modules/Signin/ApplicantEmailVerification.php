<?php
declare(strict_types=1);

namespace App\Modules\Signin;

use App\Modules\Email\SmtpSettings;
use PDO;
use RuntimeException;

require_once dirname(__DIR__) . '/Email/SmtpSettings.php';

final class ApplicantEmailVerification
{
    private const LINK_LIFETIME = 1800;

    public static function configuration(): ?array
    {
        $settings = SmtpSettings::current()['values'];
        $transport = SmtpSettings::campusTransport();
        $portalUrl = ($settings['portal_url'] ?? '') ?: ($transport['portal_url'] ?? '');
        if ($portalUrl === '' || (!empty($transport['requires_smtp']) && empty($settings['host']))) { return null; }
        if (!SmtpSettings::validPortalUrl($portalUrl)) {
            throw new RuntimeException('Applicant verification mail is not configured correctly.', 503);
        }
        return ['portal_url' => $portalUrl, 'transport' => $transport, 'smtp' => $settings];
    }

    public static function send(PDO $db, array $config, string $email): void
    {
        $existing = $db->prepare('SELECT 1 FROM people WHERE email = ?');
        $existing->execute([$email]);
        if ($existing->fetchColumn() !== false) {
            return;
        }
        $db->prepare('DELETE FROM applicant_email_verifications WHERE expires_at <= ? ORDER BY expires_at LIMIT 100')->execute([time()]);
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token, true);
        $insert = $db->prepare('INSERT INTO applicant_email_verifications (token_hash, email, expires_at) VALUES (?, ?, ?)');
        $insert->execute([$hash, $email, time() + self::LINK_LIFETIME]);
        $link = $config['portal_url'] . '?view=email-confirm&token=' . $token;
        try {
            SmtpSettings::deliver($config['transport'], $config['smtp'], $email, 'Verify your applicant email address',
                "To continue creating your applicant account, open this link within 30 minutes:\n\n{$link}\n\nIf you did not request this email, you can ignore it.");
        } catch (\Throwable) {
            $db->prepare('DELETE FROM applicant_email_verifications WHERE token_hash = ?')->execute([$hash]);
            throw new RuntimeException('Verification email could not be sent. Please try again later.', 503);
        }
    }

    public static function tokenHash(mixed $token): ?string
    {
        return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1 ? hash('sha256', $token, true) : null;
    }

    public static function consume(PDO $db, string $hash): ?string
    {
        $db->beginTransaction();
        try {
            $read = $db->prepare('SELECT email FROM applicant_email_verifications WHERE token_hash = ? AND expires_at > ? FOR UPDATE');
            $read->execute([$hash, time()]);
            $email = $read->fetchColumn();
            if ($email !== false) {
                $db->prepare('DELETE FROM applicant_email_verifications WHERE token_hash = ?')->execute([$hash]);
            }
            $db->commit();
            return $email === false ? null : $email;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $error;
        }
    }
}
