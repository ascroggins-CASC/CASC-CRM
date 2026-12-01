<?php
declare(strict_types=1);
namespace App\Modules\People;

/** Private local TEST linkage ledger. Caller must resolve and authorize the CRM person first. */
final class ExternalPersonIdentities
{
    public function __construct(private readonly string $path) {}

    public function forPerson(string $personId): array
    {
        if (!is_file($this->path)) { return []; }
        $handle = fopen($this->path, 'rb');
        if ($handle === false) { throw new \RuntimeException('Identity ledger unavailable.'); }
        try {
            if (!flock($handle, LOCK_SH)) { throw new \RuntimeException('Identity ledger unavailable.'); }
            return array_values(array_filter($this->read($handle), static fn (array $row): bool => $row['crmPersonId'] === $personId));
        } finally { fclose($handle); }
    }

    public function link(string $personId, array $identity): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $personId)
            || !is_string($identity['connection'] ?? null) || !preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $identity['connection'])
            || !is_string($identity['personGuid'] ?? null) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $identity['personGuid'])
            || $identity['personGuid'] === '00000000-0000-0000-0000-000000000000'
            || !is_string($identity['colleaguePersonId'] ?? null) || !preg_match('/^[0-9]{1,32}$/D', $identity['colleaguePersonId'])
            || !is_string($identity['caseHash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $identity['caseHash'])
            || !is_string($identity['verifiedAt'] ?? null) || strtotime($identity['verifiedAt']) === false) {
            throw new \RuntimeException('Verified Colleague identity required.');
        }
        $row = ['crmPersonId' => $personId, 'connection' => $identity['connection'], 'provider' => 'ellucian-ethos', 'sis' => 'colleague',
            'personGuid' => $identity['personGuid'], 'institutionPersonId' => $identity['colleaguePersonId'],
            'caseHash' => $identity['caseHash'], 'verifiedAt' => $identity['verifiedAt']];
        // A separate lock survives atomic replacement and serializes competing workers.
        $lock = fopen($this->path . '.lock', 'c');
        if ($lock === false) { throw new \RuntimeException('Identity ledger unavailable.'); }
        $temporary = null;
        try {
            if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Identity ledger unavailable.'); }
            $rows = [];
            if (is_file($this->path)) {
                $input = fopen($this->path, 'rb');
                if ($input === false) { throw new \RuntimeException('Identity ledger unavailable.'); }
                try { $rows = $this->read($input); } finally { fclose($input); }
            }
            foreach ($rows as $existing) {
                if ($existing['connection'] !== $row['connection']) { continue; }
                if ($existing['crmPersonId'] === $personId) {
                    if ($existing['personGuid'] !== $row['personGuid'] || $existing['institutionPersonId'] !== $row['institutionPersonId']) {
                        throw new \RuntimeException('This CRM person already has a different identity for this connection.');
                    }
                    return; // Idempotent; keep the original verification evidence.
                }
                if ($existing['personGuid'] === $row['personGuid'] || $existing['institutionPersonId'] === $row['institutionPersonId']) {
                    throw new \RuntimeException('This external identity is already assigned to another CRM person.');
                }
            }
            $rows[] = $row;
            $temporary = tempnam(dirname($this->path), 'identity-');
            if ($temporary === false || file_put_contents($temporary, json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n") === false
                || !rename($temporary, $this->path)) { throw new \RuntimeException('Identity ledger could not be saved.'); }
        } finally {
            if ($temporary !== null && is_file($temporary)) { unlink($temporary); }
            fclose($lock);
        }
    }

    private function read($handle): array
    {
        try { $rows = json_decode(stream_get_contents($handle), true, 12, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \RuntimeException('Identity ledger is unreadable; no links were changed.'); }
        if (!is_array($rows) || !array_is_list($rows)) { throw new \RuntimeException('Identity ledger is invalid.'); }
        foreach ($rows as $row) {
            foreach (['crmPersonId', 'connection', 'personGuid', 'institutionPersonId', 'caseHash', 'verifiedAt'] as $key) {
                if (!is_array($row) || !is_string($row[$key] ?? null)) { throw new \RuntimeException('Identity ledger is invalid.'); }
            }
        }
        return $rows;
    }
}
