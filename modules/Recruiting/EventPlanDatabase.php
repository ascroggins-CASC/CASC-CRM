<?php
declare(strict_types=1);

namespace App\Modules\Recruiting;

use PDO;
use PDOException;
use RuntimeException;

final class EventPlanDatabase
{
    public function __construct(private PDO $connection) {}

    public function all(): array
    {
        try {
            $rows = $this->connection->query('SELECT id, revision, payload FROM recruitment_event_plans ORDER BY id');
            $events = [];
            foreach ($rows as $row) {
                $event = $this->decode($row);
                $events[$event['id']] = $event;
            }
            return $events;
        } catch (PDOException) {
            throw new RuntimeException('Event storage is unavailable.', 503);
        }
    }

    private function decode(array $row): array
    {
        try { $event = json_decode($row['payload'], true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new RuntimeException('Event storage is invalid.', 503); }
        if (!EventPlans::validRecord($row['id'], $event) || $event['revision'] !== (int) $row['revision']) {
            throw new RuntimeException('Event storage is invalid.', 503);
        }
        return $event;
    }

    public function save(string $id, callable $prepare): string
    {
        return $this->transaction(function () use ($id, $prepare): string {
            $existing = null;
            if ($id !== '') {
                $read = $this->connection->prepare('SELECT id, revision, payload FROM recruitment_event_plans WHERE id = ?');
                $read->execute([$id]);
                $row = $read->fetch();
                if ($row !== false) { $existing = $this->decode($row); }
            }
            $count = $id === '' ? (int) $this->connection->query('SELECT COUNT(*) FROM recruitment_event_plans')->fetchColumn() : 0;
            $event = $prepare($existing, $count);
            if ($existing === null) {
                $this->insert($event);
            } else {
                $write = $this->connection->prepare('UPDATE recruitment_event_plans SET revision = ?, payload = ? WHERE id = ? AND revision = ?');
                $write->execute([$event['revision'], json_encode($event, JSON_THROW_ON_ERROR), $id, $existing['revision']]);
                if ($write->rowCount() !== 1) { throw new RuntimeException('This event changed. Reload before saving.', 409); }
            }
            return $event['id'];
        });
    }

    public function import(array $events): int
    {
        return $this->transaction(function () use ($events): int {
            $existing = $this->all();
            if ($existing !== []) {
                ksort($existing);
                ksort($events);
                if ($existing === $events) { return 0; }
                throw new RuntimeException('MariaDB already contains event plans. Existing records were kept.', 409);
            }
            foreach ($events as $event) { $this->insert($event); }
            return count($events);
        });
    }

    private function insert(array $event): void
    {
        $write = $this->connection->prepare('INSERT INTO recruitment_event_plans (id, revision, payload) VALUES (?, ?, ?)');
        $write->execute([$event['id'], $event['revision'], json_encode($event, JSON_THROW_ON_ERROR)]);
    }

    private function transaction(callable $operation): mixed
    {
        try {
            $this->connection->beginTransaction();
            // Serialize writers so the event limit and empty-target import check stay consistent.
            $lock = $this->connection->query('SELECT id FROM recruitment_event_plan_lock WHERE id = 1 FOR UPDATE');
            if ((int) $lock->fetchColumn() !== 1) { throw new RuntimeException('Event storage has not been initialized.', 503); }
            $lock->closeCursor();
            $result = $operation();
            $this->connection->commit();
            return $result;
        } catch (\Throwable $error) {
            try {
                if ($this->connection->inTransaction()) { $this->connection->rollBack(); }
            } catch (PDOException) {
                throw new RuntimeException('Event storage is unavailable.', 503);
            }
            if ($error instanceof PDOException || $error instanceof \JsonException) {
                throw new RuntimeException('Event storage is unavailable.', 503);
            }
            throw $error;
        }
    }
}
