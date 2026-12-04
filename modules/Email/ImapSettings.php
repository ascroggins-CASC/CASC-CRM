<?php
declare(strict_types=1);

namespace App\Modules\Email;

use App\Core\PrivateSettingsFile;
use RuntimeException;
use Tehimap\Imap\Auth\PlainAuthenticator;
use Tehimap\Imap\Client;

require_once dirname(__DIR__, 2) . '/src/Core/PrivateSettingsFile.php';

final class ImapSettings
{
    public const DEFAULTS = ['host' => '', 'port' => 993, 'username' => '', 'password' => ''];

    public static function current(): array
    {
        return (new PrivateSettingsFile('imap-settings'))->read();
    }

    public static function save(array $input): void
    {
        (new PrivateSettingsFile('imap-settings'))->save(
            $input['revision'] ?? null,
            static function (array $saved) use ($input): array {
                $host = is_string($input['host'] ?? null) ? trim($input['host']) : '';
                $port = filter_var($input['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
                if (strlen($host) > 253 || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || $port === false) {
                    throw new RuntimeException('Enter a valid IMAP hostname and port.', 422);
                }
                $username = is_string($input['username'] ?? null) ? trim($input['username']) : '';
                $password = $input['password'] ?? '';
                if ($username === '' || strlen($username) > 254 || preg_match('/\p{Cc}/u', $username) !== 0
                    || !is_string($password) || strlen($password) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $password)) {
                    throw new RuntimeException('Enter a valid IMAP username and password.', 422);
                }
                if ($password === '' && $host === ($saved['host'] ?? null) && $port === ($saved['port'] ?? null)
                    && $username === ($saved['username'] ?? null)) {
                    $password = $saved['password'] ?? '';
                }
                if ($password === '') {
                    throw new RuntimeException('Enter the password for this IMAP server and username.', 422);
                }
                return ['host' => $host, 'port' => $port, 'username' => $username, 'password' => $password];
            }
        );
    }

    public static function verifyConnection(#[\SensitiveParameter] array $settings): void
    {
        try {
            require_once dirname(__DIR__, 2) . '/lib/tehimap/autoload.php';
            $client = new Client(
                $settings['host'],
                $settings['port'],
                true,
                new PlainAuthenticator($settings['username'], $settings['password'])
            );
            $client->connect();
            $client->login();
            $client->logout();
        } catch (\Throwable) {
            throw new RuntimeException('IMAP connection or sign-in failed. Check the host, TLS certificate, and credentials.', 503);
        }
    }
}
