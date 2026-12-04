<?php
declare(strict_types=1);

namespace App\Modules\Signin;

use App\Core\PrivateSettingsFile;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/src/Core/PrivateSettingsFile.php';

final class GoogleApplicantSignin
{
    public static function settings(): array
    {
        $snapshot = (new PrivateSettingsFile('applicant-google'))->read();
        if ($snapshot['revision'] !== 'new') { return $snapshot; }
        $path = dirname(__DIR__, 2) . '/config/applicant-google.local.json';
        $raw = is_file($path) ? @file_get_contents($path) : false;
        $legacy = $raw === false ? [] : json_decode($raw, true);
        $snapshot['values'] = is_array($legacy) ? $legacy : [];
        return $snapshot;
    }

    public static function configuration(): ?array
    {
        $settings = self::settings()['values'];
        return self::valid($settings) ? $settings : null;
    }

    public static function save(array $input): void
    {
        $legacy = self::settings()['values'];
        (new PrivateSettingsFile('applicant-google'))->save($input['revision'] ?? null, static function (array $saved) use ($input, $legacy): array {
            $secret = $input['client_secret'] ?? '';
            $settings = ['client_id' => is_string($input['client_id'] ?? null) ? trim($input['client_id']) : '',
                'redirect_uri' => is_string($input['redirect_uri'] ?? null) ? trim($input['redirect_uri']) : '',
                'client_secret' => $secret === '' ? ($saved['client_secret'] ?? $legacy['client_secret'] ?? '') : $secret];
            if (!self::valid($settings)) {
                throw new RuntimeException('Enter a Google client ID, client secret, and the HTTPS applicant callback URL.', 422);
            }
            return $settings;
        });
    }

    private static function valid(array $config): bool
    {
        $uri = $config['redirect_uri'] ?? null;
        $redirect = is_string($uri) && strlen($uri) <= 1000 && filter_var($uri, FILTER_VALIDATE_URL) ? parse_url($uri) : false;
        return is_string($config['client_id'] ?? null) && strlen($config['client_id']) <= 254
            && preg_match('/\A[a-z0-9-]+\.apps\.googleusercontent\.com\z/i', $config['client_id']) === 1
            && is_string($config['client_secret'] ?? null) && strlen($config['client_secret']) <= 1024
            && preg_match('/\A[\x21-\x7e]+\z/', $config['client_secret']) === 1
            && ($redirect['scheme'] ?? '') === 'https' && isset($redirect['host']) && !isset($redirect['user']) && !isset($redirect['pass'])
            && !isset($redirect['fragment']) && ($redirect['path'] ?? '') === '/applicant.php'
            && ($redirect['query'] ?? '') === 'view=google-return';
    }

    public static function begin(array $config): string
    {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(48));
        $_SESSION['applicant_google_pending'] = ['state' => $state, 'verifier' => $verifier, 'expires' => time() + 600];
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function finish(array $config, array $query): array
    {
        $pending = $_SESSION['applicant_google_pending'] ?? [];
        unset($_SESSION['applicant_google_pending']);
        if (($pending['expires'] ?? 0) < time() || !is_string($query['state'] ?? null)
            || !hash_equals($pending['state'], $query['state']) || !is_string($query['code'] ?? null)
            || $query['code'] === '' || strlen($query['code']) > 2048) {
            throw new RuntimeException('Google sign-in was interrupted. Please try again.', 400);
        }
        $tokens = self::request('https://oauth2.googleapis.com/token', [
            'code' => $query['code'], 'code_verifier' => $pending['verifier'], 'grant_type' => 'authorization_code',
            'redirect_uri' => $config['redirect_uri'], 'client_id' => $config['client_id'], 'client_secret' => $config['client_secret'],
        ]);
        $accessToken = $tokens['access_token'] ?? '';
        if (!is_string($accessToken) || !preg_match('/\A[A-Za-z0-9._~+\/=-]{1,4096}\z/', $accessToken)) {
            throw new RuntimeException('Google sign-in could not be verified. Please try again.', 502);
        }
        // Request the identity directly from Google's authenticated OpenID Connect UserInfo endpoint.
        $claims = self::request('https://openidconnect.googleapis.com/v1/userinfo', null, $accessToken);
        $email = ApplicantRegistration::email($claims['email'] ?? null);
        $subject = $claims['sub'] ?? null;
        if (($claims['email_verified'] ?? false) !== true || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254 || !str_ends_with($email, '@gmail.com') || !is_string($subject)
            || !preg_match('/\A[0-9A-Za-z_-]{1,128}\z/', $subject)) {
            throw new RuntimeException('Use a verified Gmail account to continue.', 422);
        }
        return ['email' => $email, 'subject' => $subject];
    }

    private static function request(string $url, ?array $fields = null, string $accessToken = ''): array
    {
        $headers = ['Accept: application/json'];
        $options = ['method' => $fields === null ? 'GET' : 'POST', 'timeout' => 8, 'follow_location' => 0];
        if ($fields !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = http_build_query($fields);
        }
        if ($accessToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }
        $options['header'] = implode("\r\n", $headers);
        $context = stream_context_create(['http' => $options, 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $body = @file_get_contents($url, false, $context, 0, 65536);
        $result = $body === false ? null : json_decode($body, true);
        if (!is_array($result)) {
            throw new RuntimeException('Google sign-in is temporarily unavailable.', 502);
        }
        return $result;
    }
}
