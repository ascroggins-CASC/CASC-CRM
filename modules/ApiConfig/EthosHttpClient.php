<?php
declare(strict_types=1);

namespace App\Modules\ApiConfig;

use RuntimeException;

require_once __DIR__ . '/EthosResourceCatalog.php';

/** Read-only Ethos transport for hosts without Windows PowerShell. */
final class EthosHttpClient
{
    private const BASE_URL = 'https://integrate.elluciancloud.com';
    private const PAGE_BYTES = 8000000;

    public static function run(string $action, string $resource, #[\SensitiveParameter] string $key, ?callable $request = null): array
    {
        try {
            if (!in_array($action, ['test', 'resources', 'preview', 'fetch'], true)) {
                throw new RuntimeException('Use Validation lists to load or refresh choices.');
            }
            if (in_array($action, ['preview', 'fetch'], true) && !preg_match('/^[a-z][a-z0-9-]{0,119}$/D', $resource)) {
                throw new RuntimeException('Choose a valid Ethos resource.');
            }
            if (!preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $key)) {
                throw new RuntimeException('Save a valid Ethos TEST application key before connecting.');
            }
            $request ??= self::request(...);
            $deadline = microtime(true) + ($action === 'fetch' && $resource === 'educational-institutions' ? 880 : 100);
            $send = static function (string $method, string $path, #[\SensitiveParameter] string $credential) use ($request, $deadline): array {
                $remaining = $deadline - microtime(true);
                if ($remaining <= 0) {
                    throw new RuntimeException('The Ethos request timed out.');
                }
                return $request($method, $path, $credential, min(25.0, $remaining));
            };
            $authenticate = static function () use ($send, $key): string {
                $auth = $send('POST', '/auth', $key);
                self::checkStatus($auth['status'], true);
                $raw = trim($auth['body']);
                $token = str_starts_with($raw, '"') ? json_decode($raw, true) : $raw;
                if (!is_string($token) || strlen($token) > 16000 || !preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $token)) {
                    throw new RuntimeException('Ethos returned an invalid authentication response.');
                }
                return $token;
            };
            $token = $authenticate();
            $renewals = 0;
            $read = static function (string $path) use ($send, $authenticate, &$token, &$renewals): array {
                $reply = $send('GET', $path, $token);
                if ($reply['status'] === 401 && $renewals < 3) {
                    $renewals++;
                    $token = $authenticate();
                    $reply = $send('GET', $path, $token);
                }
                self::checkStatus($reply['status']);
                return $reply;
            };
            if ($action === 'test' || $action === 'resources') {
                $reply = $read('/admin/available-resources');
                $catalog = self::decode($reply['body']);
                $resources = EthosResourceCatalog::normalize($catalog);
                if ($resources === []) {
                    throw new RuntimeException('Ethos returned no available resources for this connection. Check the TEST application’s resource access.');
                }
                return $action === 'test'
                    ? ['success' => true, 'message' => 'Connection successful. Authentication and resource discovery passed.']
                    : ['success' => true, 'message' => 'Ethos resource discovery completed.', 'data' => $catalog, 'resources' => $resources];
            }
            if ($action === 'fetch' || $resource === 'academic-periods') {
                return self::complete($read, $resource, $action === 'preview');
            }
            return self::preview($read, $resource);
        } catch (RuntimeException $error) {
            return ['success' => false, 'message' => $error->getMessage()];
        }
    }

    private static function request(string $method, string $path, #[\SensitiveParameter] string $credential, float $timeout): array
    {
        if (!ini_get('allow_url_fopen') || !extension_loaded('openssl')) {
            throw new RuntimeException('Enable PHP HTTPS streams (OpenSSL and allow_url_fopen) to connect to Ethos.');
        }
        $headers = ["Authorization: Bearer $credential", 'Accept: application/json', 'Connection: close'];
        if ($method === 'POST') { $headers[] = 'Content-Length: 0'; }
        $context = stream_context_create([
            'http' => ['method' => $method, 'header' => $headers,
                'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'timeout' => $timeout],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $started = microtime(true);
        $stream = @fopen(self::BASE_URL . $path, 'rb', false, $context);
        if ($stream === false) {
            throw new RuntimeException('Could not reach Ethos. Check outbound HTTPS, DNS, and TLS certificates on the CRM server.');
        }
        try {
            $headers = [];
            $status = 0;
            foreach (stream_get_meta_data($stream)['wrapper_data'] ?? [] as $line) {
                if (preg_match('/^HTTP\/\S+ ([0-9]{3})/', $line, $matches)) {
                    $status = (int) $matches[1];
                    $headers = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $name = strtolower(trim($name));
                    $value = trim($value);
                    $headers[$name] = isset($headers[$name]) ? $headers[$name] . ',' . $value : $value;
                }
            }
            // Read only success bodies. Never expose upstream errors, location headers or credentials.
            if ($status < 200 || $status > 299) { return ['status' => $status, 'headers' => [], 'body' => '']; }
            $body = '';
            while (!feof($stream)) {
                $remaining = $timeout - (microtime(true) - $started);
                if ($remaining <= 0) { throw new RuntimeException('The Ethos request timed out.'); }
                $seconds = (int) $remaining;
                stream_set_timeout($stream, $seconds, max(1, (int) (($remaining - $seconds) * 1000000)));
                $part = @fread($stream, 65536);
                if ($part === false || ($part === '' && !feof($stream))) {
                    throw new RuntimeException('The Ethos response ended before it could be read.');
                }
                $body .= $part;
                if (strlen($body) > self::PAGE_BYTES) {
                    throw new RuntimeException('The Ethos response exceeds the request size limit.');
                }
            }
            return ['status' => $status, 'headers' => $headers, 'body' => $body];
        } finally {
            fclose($stream);
        }
    }

    private static function checkStatus(int $status, bool $auth = false): void
    {
        if ($status >= 200 && $status < 300) { return; }
        throw new RuntimeException(match ($status) {
            401 => $auth ? 'Ethos rejected the API key. Check the TEST application key and its access policy.'
                : 'Ethos rejected resource authentication. Check the application and source-system permissions.',
            403 => 'Ethos denied access. Check permissions for the selected application and resource.',
            404 => 'Ethos could not find this resource for the selected connection.',
            429 => 'Ethos is rate-limiting requests. Try again later.',
            default => 'Ethos did not return a successful response. Check service availability and the selected connection.',
        });
    }

    private static function decode(string $body, bool $list = false): array
    {
        $body = trim($body);
        $data = json_decode($body, true, 64);
        if (!is_array($data) || ($list && (!str_starts_with($body, '[') || !array_is_list($data)))) {
            throw new RuntimeException('Ethos did not return the expected JSON data.');
        }
        return $data;
    }

    private static function countHeader(array $reply): ?int
    {
        $count = $reply['headers']['x-total-count'] ?? '';
        return preg_match('/^[0-9]{1,9}$/D', $count) ? (int) $count : null;
    }

    private static function page(callable $read, string $resource, int $limit, int $offset): array
    {
        return $read('/api/' . $resource . '?limit=' . $limit . '&offset=' . $offset);
    }

    private static function preview(callable $read, string $resource): array
    {
        $reply = self::page($read, $resource, 20, 0);
        $count = self::countHeader($reply);
        if ($count !== null && $count > 20) {
            $reply = self::page($read, $resource, 20, $count - 20);
            if (self::countHeader($reply) !== $count) {
                throw new RuntimeException('The resource changed during preview. Reload the resource to try again.');
            }
        }
        return self::sample(array_reverse(array_slice(self::decode($reply['body'], true), 0, 20)), $reply, $count,
            $count === null ? 'sample-reversed' : 'api-reversed');
    }

    private static function complete(callable $read, string $resource, bool $preview): array
    {
        $institutions = $resource === 'educational-institutions';
        $limit = $institutions ? 50000 : 500;
        $rows = [];
        $count = null;
        $bytes = 0;
        do {
            $offset = count($rows);
            $reply = self::page($read, $resource, 100, $offset);
            $total = self::countHeader($reply);
            if ($total === null || $total > $limit || ($count !== null && $total !== $count)) {
                throw new RuntimeException('A complete Ethos response could not be verified within the reference limit. The saved list has not changed.');
            }
            $count = $total;
            $batch = self::decode($reply['body'], true);
            if (($batch === [] && $offset < $count) || count($batch) > min(100, $count - $offset)) {
                throw new RuntimeException('Ethos returned an incomplete or inconsistent page. The saved list has not changed.');
            }
            foreach ($batch as $row) {
                if (!is_array($row)) { throw new RuntimeException('Ethos returned an invalid reference row.'); }
                if ($institutions) {
                    $row = array_intersect_key($row, array_flip(['id', 'title', 'description', 'type', 'homeInstitution']));
                }
                $bytes += strlen((string) json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE));
                if ($bytes > ($institutions ? 32000000 : 10000000)) {
                    throw new RuntimeException('The complete Ethos response exceeds the reference size limit. The saved list has not changed.');
                }
                $rows[] = $row;
            }
        } while (count($rows) < $count);

        if (!$preview) { return ['success' => true, 'message' => 'Complete Ethos resource fetched.', 'data' => $rows]; }
        $date = static function (array $row): int {
            $value = is_string($row['startOn'] ?? null) ? $row['startOn'] : '';
            $timestamp = $value === '' ? false : strtotime($value);
            return $timestamp === false ? PHP_INT_MIN : $timestamp;
        };
        usort($rows, static fn (array $a, array $b): int =>
            ($date($b) <=> $date($a)) ?: strcmp(is_string($b['id'] ?? null) ? $b['id'] : '', is_string($a['id'] ?? null) ? $a['id'] : ''));
        return self::sample(array_slice($rows, 0, 20), $reply, $count, 'startOn-desc');
    }

    private static function sample(array $rows, array $reply, ?int $count, string $order): array
    {
        return ['success' => true, 'message' => 'Ethos resource preview loaded.', 'data' => $rows,
            'total' => $count === null ? '' : (string) $count, 'order' => $order, 'mediaType' => $reply['headers']['x-media-type'] ?? ''];
    }
}
