<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OwnPass\Auth\AuthContext;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/** Records and their sync feed (crypto-spec section 7). The server only ever sees ciphertext. */
class RecordService
{
    public const MAX_KEY_LENGTH = 1024;
    public const MAX_DATA_LENGTH = 131072;

    public function __construct(private readonly Connection $db, private readonly RecordStore $store)
    {
    }

    /**
     * Without $since a full list without tombstones, with it everything changed after it. A page holds at most $limit
     * records, and `cursor` is where the next call starts.
     *
     * @return array{records: list<array<string, mixed>>, cursor: string, hasMore: bool}
     */
    public function list(AuthContext $auth, ?string $since, int $limit): array
    {
        $floor = $this->store->tombstoneFloor();
        $from = 0;
        if ($since !== null) {
            $cursor = SyncCursor::decode($since);
            $from = $cursor['seq'];
            if ($from < $floor && $cursor['floor'] !== $floor) {
                throw new ProblemException(410, 'cursor_expired', 'The cursor is too old, do a full sync');
            }
        }

        $rows = $this->store->feed($auth->accountId, $from, $limit + 1, $since !== null);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $owned = [];
        foreach ($rows as $row) {
            if ($row['owner_id'] === $auth->accountId && $row['deleted_at'] === null) {
                $owned[] = (string) $row['id'];
            }
        }
        $shares = $this->store->sharesOf($owned);

        return [
            'records' => array_map(fn (array $row): array => RecordStore::json($row, $auth->accountId, $shares), $rows),
            'cursor' => SyncCursor::encode($rows === [] ? $from : (int) end($rows)['seq'], $floor),
            'hasMore' => $more,
        ];
    }

    /** @return array<string, mixed> a Record */
    public function create(AuthContext $auth, string $id, string $key, string $data): array
    {
        $this->db->beginTransaction();
        try {
            Locks::records($this->db);
            $this->db->executeStatement(
                'INSERT INTO records (id, owner_id, record_key, data, change_seq) VALUES (?, ?, ?, ?, ?)',
                [$id, $auth->accountId, $key, $data, Locks::nextChange($this->db)],
            );
            $record = $this->view($auth, $id);
            $this->db->commit();

            return $record;
        } catch (UniqueConstraintViolationException) {
            $this->abort();
            throw new ProblemException(409, 'already_exists', 'A record with this id already exists');
        } catch (\Throwable $e) {
            $this->abort();
            throw $e;
        }
    }

    /** @return array<string, mixed> a Record */
    public function get(AuthContext $auth, string $id): array
    {
        $row = $this->store->find($auth->accountId, $id);
        if ($row === null || self::gone($row, $auth->accountId)) {
            throw self::notFound();
        }

        return $this->view($auth, $id);
    }

    /**
     * The owner may change key and data, a recipient with edit access only the data (crypto-spec 7.8.4).
     *
     * @return array<string, mixed> a Record
     */
    public function update(AuthContext $auth, string $id, int $revision, ?string $key, string $data): array
    {
        $this->db->beginTransaction();
        try {
            Locks::records($this->db);
            $row = $this->store->find($auth->accountId, $id);
            if ($row === null || self::gone($row, $auth->accountId)) {
                throw self::notFound();
            }
            $owner = $row['owner_id'] === $auth->accountId;
            if (!$owner && ($row['share_access'] !== 'edit' || $key !== null)) {
                throw new ProblemException(403, 'forbidden', 'Not allowed');
            }
            if ((int) $row['revision'] !== $revision) {
                throw self::stale();
            }
            if ($key !== null && $this->store->sharesOf([$id]) !== []) {
                throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'key', 'message' => 'The key of a shared record changes with rotate']]);
            }

            $this->db->executeStatement(
                'UPDATE records SET record_key = COALESCE(?, record_key), data = ?, revision = revision + 1, change_seq = ?, updated_at = ? WHERE id = ?',
                [$key, $data, Locks::nextChange($this->db), Time::at(), $id],
            );
            $record = $this->view($auth, $id);
            $this->db->commit();

            return $record;
        } catch (\Throwable $e) {
            $this->abort();
            throw $e;
        }
    }

    /** Owner only. Leaves a tombstone, and the recipients' shares end with it. Deleting twice is not an error. */
    public function delete(AuthContext $auth, string $id, int $revision): void
    {
        $this->db->beginTransaction();
        try {
            Locks::records($this->db);
            $row = $this->store->find($auth->accountId, $id);
            if ($row === null || ($row['owner_id'] !== $auth->accountId && self::gone($row, $auth->accountId))) {
                throw self::notFound();
            }
            if ($row['owner_id'] !== $auth->accountId) {
                throw new ProblemException(403, 'forbidden', 'Not allowed');
            }
            if ($row['deleted_at'] !== null) {
                $this->db->commit();

                return;
            }
            if ((int) $row['revision'] !== $revision) {
                throw self::stale();
            }

            $this->store->endShares($id);
            $now = Time::at();
            $this->db->executeStatement(
                'UPDATE records SET record_key = NULL, data = NULL, deleted_at = ?, revision = revision + 1, change_seq = ?, updated_at = ? WHERE id = ?',
                [$now, Locks::nextChange($this->db), $now, $id],
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->abort();
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function view(AuthContext $auth, string $id): array
    {
        $row = $this->store->find($auth->accountId, $id);
        \assert($row !== null);

        return RecordStore::json($row, $auth->accountId, $this->store->sharesOf([$id]));
    }

    /**
     * True when the viewer can no longer use the record: it was deleted, or their share ended.
     *
     * @param array<string, mixed> $row
     */
    public static function gone(array $row, string $viewerId): bool
    {
        return $row['deleted_at'] !== null || ($row['owner_id'] !== $viewerId && RecordStore::unreachable($row));
    }

    public static function notFound(): ProblemException
    {
        return new ProblemException(404, 'not_found', 'Not found');
    }

    public static function stale(): ProblemException
    {
        return new ProblemException(412, 'revision_conflict', 'The record changed since it was read');
    }

    private function abort(): void
    {
        if ($this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
    }
}
