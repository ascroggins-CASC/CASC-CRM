<?php
declare(strict_types=1);
namespace App\Core;

/** Temporary shared demo gate. Does not authorize production accounts or integration operations. */
final class LanPreview
{
    public static function inSubnet(string $address, string $subnet): bool
    {
        $parts = explode('/', $subnet);
        if (count($parts) !== 2 || !ctype_digit($parts[1]) || (int) $parts[1] < 1 || (int) $parts[1] > 32
            || !filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { return false; }
        $mask = (-1 << (32 - (int) $parts[1])) & 0xffffffff;
        return (ip2long($address) & $mask) === (ip2long($parts[0]) & $mask);
    }

    public static function configuredRequest(array $server, string $ip, string $subnet, string $sapi, array $additionalNetworks = []): bool
    {
        $remote = $server['REMOTE_ADDR'] ?? '';
        $additionalAllowed = false;
        foreach ($additionalNetworks as $network) {
            if (is_string($network) && self::privateNetwork($network) && self::inSubnet($remote, $network)) { $additionalAllowed = true; }
        }
        return $sapi === 'cli-server'
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && preg_match('/\A(?:10\.|172\.(?:1[6-9]|2[0-9]|3[01])\.|192\.168\.)/', $ip) === 1
            && ($server['SERVER_NAME'] ?? '') === $ip
            && ($server['HTTP_HOST'] ?? '') === $ip . ':8000'
            && self::inSubnet($ip, $subnet)
            && (self::inSubnet($remote, $subnet) || $additionalAllowed);
    }

    private static function privateAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && preg_match('/\A(?:10\.|172\.(?:1[6-9]|2[0-9]|3[01])\.|192\.168\.)/', $address) === 1;
    }

    private static function privateNetwork(string $network): bool
    {
        $parts = explode('/', $network);
        return count($parts) === 2 && self::privateAddress($parts[0])
            && ctype_digit($parts[1]) && (int) $parts[1] >= 16 && (int) $parts[1] <= 32;
    }

    public static function allowed(): bool
    {
        static $allowed = null;
        if ($allowed !== null) { return $allowed; }
        $allowed = false;
        $ip = getenv('CRM_LAN_PREVIEW_IP') ?: '';
        $subnet = getenv('CRM_LAN_PREVIEW_SUBNET') ?: '';
        $hash = getenv('CRM_LAN_PREVIEW_PASSWORD_HASH') ?: '';
        if ($hash === '' || !self::configuredRequest($_SERVER, $ip, $subnet, PHP_SAPI)) { return false; }
        $password = $_SERVER['PHP_AUTH_PW'] ?? '';
        if (($_SERVER['PHP_AUTH_USER'] ?? '') !== 'preview' || !is_string($password)
            || strlen($password) > 256 || !password_verify($password, $hash)) {
            header('WWW-Authenticate: Basic realm="CRM LAN preview"');
            header('Cache-Control: no-store');
            http_response_code(401);
            exit('Enter the temporary preview credentials from the LAN launcher.');
        }
        return $allowed = true;
    }

    public static function networkAllowed(): bool
    {
        // Additional private networks for routed campus workstations. Never trust forwarded headers.
        $path = dirname(__DIR__, 2) . '/storage/lan-preview-networks.json';
        $additionalNetworks = [];
        if (is_file($path)) {
            try { $config = json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { return false; }
            if (!is_array($config) || !is_array($config['subnets'] ?? null) || count($config['subnets']) > 16) { return false; }
            foreach ($config['subnets'] as $network) {
                if (!is_string($network) || !self::privateNetwork($network)) { return false; }
                $additionalNetworks[] = $network;
            }
        }
        return self::configuredRequest($_SERVER, getenv('CRM_LAN_PREVIEW_IP') ?: '', getenv('CRM_LAN_PREVIEW_SUBNET') ?: '', PHP_SAPI, $additionalNetworks);
    }
}
