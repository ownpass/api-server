<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use OwnPass\Auth\LoginService;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;

/** The SQL behind records and shares, and how a row looks to the account that asks (crypto-spec 7.1, 7.8). */
class RecordStore
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * One record as the viewer relates to it, or null when the viewer neither owns it nor has a share of it.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $viewerId, string $recordId): ?array
    {
        $row = $this->db->fetchAssociative(
            self::SELECT . ' WHERE r.id = :id AND (r.owner_id = :me OR s.recipient_id IS NOT NULL)',
            ['me' => $viewerId, 'id' => $recordId],
        );

        return $row === false ? null : $row;
    }

    /**
     * A page of the change feed, oldest first. Without tombstones it is the full list of a first sync.
     *
     * @return list<array<string, mixed>>
     */
    public function feed(string $viewerId, int $since, int $limit, bool $tombstones): array
    {
        $sql = self::SELECT . ' WHERE (r.owner_id = :me OR s.recipient_id IS NOT NULL)'
            . ' AND ' . self::SEQ . ' > :since'
            . ($tombstones ? '' : " AND r.deleted_at IS NULL AND (r.owner_id = :me OR (s.removed_at IS NULL AND o.status = 'active'))")
            . ' ORDER BY seq LIMIT :limit';
        return $this->db->fetchAllAssociative(
            $sql,
            ['me' => $viewerId, 'since' => $since, 'limit' => $limit],
            ['since' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER],
        );
    }

    public function tombstoneFloor(): int
    {
        return (int) $this->db->fetchOne('SELECT tombstone_floor FROM sync_state');
    }

    /**
     * The live shares of records, by record id.
     *
     * @param list<string> $recordIds
     * @return array<string, list<array<string, mixed>>>
     */
    public function sharesOf(array $recordIds): array
    {
        if ($recordIds === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT record_id, recipient_id, access, created_at FROM record_shares'
            . ' WHERE record_id IN (?) AND removed_at IS NULL ORDER BY created_at, recipient_id',
            [$recordIds],
            [ArrayParameterType::STRING],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['record_id']][] = self::shareJson($row);
        }

        return $out;
    }

    /** Lets the owner's other devices see that the shares of a record changed. The revision stays as it is. */
    public function touch(string $recordId): void
    {
        $this->db->executeStatement('UPDATE records SET change_seq = ? WHERE id = ?', [Locks::nextChange($this->db), $recordId]);
    }

    /** Ends every live share of a record: the recipients' devices learn of it through their feed. */
    public function endShares(string $recordId): void
    {
        // One number for all of them: each recipient only ever sees their own share of this record.
        $this->db->executeStatement(
            'UPDATE record_shares SET share_key = NULL, removed_at = ?, change_seq = ? WHERE record_id = ? AND removed_at IS NULL',
            [Time::at(), Locks::nextChange($this->db), $recordId],
        );
    }

    /**
     * How the viewer sees a row of find() or feed().
     *
     * @param array<string, mixed> $row
     * @param array<string, list<array<string, mixed>>> $shares from sharesOf(), for the owner's live records
     * @return array<string, mixed> a Record
     */
    public static function json(array $row, string $viewerId, array $shares = []): array
    {
        $owner = $row['owner_id'] === $viewerId;
        $deletedAt = $row['deleted_at'] ?? null;
        if (!$owner && $deletedAt === null && self::unreachable($row)) {
            // An ended share, or an owner who was deactivated: the recipient sees a tombstone (crypto-spec 7.8).
            $deletedAt = $row['removed_at'] ?? $row['updated_at'];
        }
        $live = $deletedAt === null;

        $record = [
            'id' => $row['id'],
            'ownerId' => $row['owner_id'],
            'revision' => (int) $row['revision'],
            'access' => $owner ? 'owner' : $row['share_access'],
            'keyType' => $owner ? 'vault' : 'share',
            'key' => $live ? ($owner ? $row['record_key'] : $row['share_key']) : null,
            'data' => $live ? $row['data'] : null,
        ];
        if (!$owner) {
            $record['ownerPublicKey'] = $row['owner_public_key'];
        } elseif ($live) {
            $record['shares'] = $shares[(string) $row['id']] ?? [];
        }

        return $record + [
            'createdAt' => LoginService::time((string) $row['created_at']),
            'updatedAt' => LoginService::time((string) $row['updated_at']),
            'deletedAt' => $deletedAt === null ? null : LoginService::time((string) $deletedAt),
        ];
    }

    /**
     * Whether a recipient can no longer open the record: the share ended, or its owner is not active.
     *
     * @param array<string, mixed> $row a row of find() or feed()
     */
    public static function unreachable(array $row): bool
    {
        return $row['removed_at'] !== null || ($row['owner_status'] ?? 'active') !== 'active';
    }

    /**
     * Lets the recipients' devices look again at every live share of an owner, after the owner was deactivated or
     * activated. Only for a transaction that holds Locks::records().
     */
    public static function touchSharesOf(Connection $db, string $ownerId): void
    {
        $records = $db->fetchFirstColumn(
            'SELECT DISTINCT s.record_id FROM record_shares s JOIN records r ON r.id = s.record_id WHERE r.owner_id = ? AND s.removed_at IS NULL',
            [$ownerId],
        );
        foreach ($records as $recordId) {
            $db->executeStatement('UPDATE record_shares SET change_seq = ? WHERE record_id = ? AND removed_at IS NULL', [Locks::nextChange($db), $recordId]);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array{recipientId: string, access: string, createdAt: string}
     */
    public static function shareJson(array $row): array
    {
        return [
            'recipientId' => (string) $row['recipient_id'],
            'access' => (string) $row['access'],
            'createdAt' => LoginService::time((string) $row['created_at']),
        ];
    }

    /** The change number of a row for this viewer: the later of the record's and of their share's. */
    private const SEQ = '(CASE WHEN COALESCE(s.change_seq, 0) > r.change_seq THEN s.change_seq ELSE r.change_seq END)';

    private const SELECT = 'SELECT r.id, r.owner_id, r.record_key, r.data, r.revision, r.created_at, r.updated_at, r.deleted_at,'
        . ' s.access AS share_access, s.share_key, s.removed_at, o.public_key AS owner_public_key, o.status AS owner_status,'
        . ' ' . self::SEQ . ' AS seq'
        . ' FROM records r JOIN accounts o ON o.id = r.owner_id'
        . ' LEFT JOIN record_shares s ON s.record_id = r.id AND s.recipient_id = :me';
}
