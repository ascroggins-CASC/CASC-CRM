<?php
declare(strict_types=1);

namespace App\Modules\Email;

use App\Core\PrivateSettingsFile;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/src/Core/PrivateSettingsFile.php';

final class SmtpSettings
{
    public const DEFAULTS = ['host' => '', 'port' => 587, 'security' => 'starttls', 'username' => '', 'password' => '',
        'from_email' => '', 'from_name' => 'CoCampus', 'portal_url' => ''];

    public static function current(): array
    {
        return (new PrivateSettingsFile('smtp-settings'))->read();
    }

    public static function save(array $input): void
    {
        (new PrivateSettingsFile('smtp-settings'))->save($input['revision'] ?? null, static function (array $saved) use ($input): array {
            $settings = [];
            foreach (['host' => 253, 'username' => 254, 'from_email' => 254, 'from_name' => 100, 'portal_url' => 1000] as $key => $limit) {
                $submitted = $key === 'portal_url' && !array_key_exists($key, $input)
                    ? ($saved[$key] ?? '') : ($input[$key] ?? '');
                $value = is_string($submitted) ? trim($submitted) : '';
                if (strlen($value) > $limit || preg_match('/\A[^\p{Cc}]*\z/u', $value) !== 1) {
                    throw new RuntimeException('Check the length and format of the mail settings.', 422);
                }
                $settings[$key] = $value;
            }
            $host = $settings['host'];
            if (!filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new RuntimeException('Enter an SMTP hostname or IP address.', 422);
            }
            $settings['port'] = filter_var($input['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            $settings['security'] = $input['security'] ?? '';
            if (!$settings['port'] || !in_array($settings['security'], ['starttls', 'tls'], true)
                || !filter_var($settings['from_email'], FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Choose a valid port, TLS mode, and sender email address.', 422);
            }
            if ($settings['portal_url'] !== '' && !self::validPortalUrl($settings['portal_url'])) {
                throw new RuntimeException('Enter the HTTPS applicant portal address ending in /applicant.php.', 422);
            }
            $password = $input['password'] ?? '';
            if (!is_string($password) || strlen($password) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $password)) {
                throw new RuntimeException('Enter a valid SMTP password.', 422);
            }
            $settings['password'] = $settings['username'] === '' ? '' : ($password !== '' ? $password : ($saved['password'] ?? ''));
            if ($settings['username'] !== '' && $settings['password'] === '') {
                throw new RuntimeException('Enter the password for this SMTP username.', 422);
            }
            return $settings;
        });
    }

    public static function savePortalUrl(mixed $uri, mixed $revision): void
    {
        $uri = is_string($uri) ? trim($uri) : null;
        if ($uri === null || strlen($uri) > 1000 || ($uri !== '' && !self::validPortalUrl($uri))) {
            throw new RuntimeException('Enter the HTTPS applicant portal address ending in /applicant.php.', 422);
        }
        (new PrivateSettingsFile('smtp-settings'))->save($revision,
            static fn (array $saved): array => array_replace($saved, ['portal_url' => $uri]));
    }

    public static function validPortalUrl(mixed $uri): bool
    {
        $parts = is_string($uri) && filter_var($uri, FILTER_VALIDATE_URL) ? parse_url($uri) : false;
        return ($parts['scheme'] ?? '') === 'https' && isset($parts['host']) && ($parts['path'] ?? '') === '/applicant.php'
            && !isset($parts['query']) && !isset($parts['fragment']) && !isset($parts['user']) && !isset($parts['pass']);
    }

    public static function campusTransport(): array
    {
        $path = dirname(__DIR__, 2) . '/config/applicant-mail.local.php';
        if (!is_file($path)) { return ['send' => self::sendViaSmtp(...), 'requires_smtp' => true]; }
        try {
            $transport = require $path;
        } catch (\Throwable) {
            throw new RuntimeException('The campus mail adapter could not be loaded.', 503);
        }
        if (!is_array($transport) || !is_callable($transport['send'] ?? null)) {
            throw new RuntimeException('The campus mail adapter is incomplete.', 503);
        }
        return $transport;
    }

    private static function sendViaSmtp(string $recipient, string $subject, string $body, #[\SensitiveParameter] array $settings): bool
    {
        require_once dirname(__DIR__, 2) . '/lib/tehsmtp/tehsmtp.php';
        $mailer = new \Tehsmtp\Mailer(
            host: $settings['host'], port: $settings['port'],
            tls: $settings['security'] === 'tls' ? \Tehsmtp\Tls::Implicit : \Tehsmtp\Tls::StartTls,
            username: $settings['username'] !== '' ? $settings['username'] : null,
            password: $settings['password'] !== '' ? $settings['password'] : null,
            allowUnusualPort: true,
            timeouts: new \Tehsmtp\Timeouts(connect: 5, greeting: 5, command: 5, data: 5, block: 5, final: 8, quit: 2, bodyTotal: 8),
        );
        try {
            $message = (new \Tehsmtp\Message())
                ->from(new \Tehsmtp\Address($settings['from_email'], $settings['from_name']))
                ->to($recipient)->subject($subject)->text($body);
            return $mailer->send($message)->accepted() !== [];
        } finally {
            $mailer->close();
        }
    }

    public static function deliver(array $transport, #[\SensitiveParameter] array $settings, string $recipient, string $subject, string $body): void
    {
        try {
            if ($transport['send']($recipient, $subject, $body, $settings) === true) { return; }
        } catch (\Throwable) {
            // Keep connection details and credentials out of HTTP responses.
        }
        throw new RuntimeException('The campus mail server did not accept the message.', 503);
    }
}
