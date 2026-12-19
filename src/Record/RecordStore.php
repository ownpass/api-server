<?php

declare(strict_types=1);

namespace OwnPass\Record;

use OwnPass\Auth\LoginService;
use PDO;

/** The SQL behind records and shares, and how a row looks to the account that asks (crypto-spec 7.1, 7.8). */
class RecordStore
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Makes change_seq follow commit order. Without it a slow transaction could commit a lower number after a client
     * already synced past it, and that client would never see the change. Take it before the first write.
     */
    public function lockSequence(): void
    {
        $this->pdo->exec('SELECT pg_advisory_xact_lock(7002)');
    }

    /**
     * One record as the viewer relates to it, or null when the viewer neither owns it nor has a share of it.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $viewerId, string $recordId, bool $lock = false): ?array
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE r.id = :id AND (r.owner_id = :me OR s.recipient_id IS NOT NULL)'
            . ($lock ? ' FOR UPDATE OF r' : ''));
        $statement->execute(['me' => $viewerId, 'id' => $recordId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * A page of the change feed, oldest first. Without tombstones it is the full list of a first sync.
     *
     * @return list<array<string, mixed>>
     */
    public function feed(string $viewerId, int $since, int $limit, bool $tombstones): array
    {
        $sql = self::SELECT . ' WHERE (r.owner_id = :me OR s.recipient_id IS NOT NULL)'
            . ' AND GREATEST(r.change_seq, COALESCE(s.change_seq, 0)) > :since'
            . ($tombstones ? '' : " AND r.deleted_at IS NULL AND (r.owner_id = :me OR (s.removed_at IS NULL AND o.status = 'active'))")
            . ' ORDER BY seq LIMIT :limit';
        $statement = $this->pdo->prepare($sql);
        $statement->bindValue('me', $viewerId);
        $statement->bindValue('since', $since, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    public function tombstoneFloor(): int
    {
        $statement = $this->pdo->query('SELECT tombstone_floor FROM sync_state');
        \assert($statement !== false);

        return (int) $statement->fetchColumn();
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
        $statement = $this->pdo->prepare(
            'SELECT record_id, recipient_id, access, created_at FROM record_shares'
            . ' WHERE record_id = ANY(?::uuid[]) AND removed_at IS NULL ORDER BY created_at, recipient_id',
        );
        $statement->execute(['{' . implode(',', $recordIds) . '}']);
        $out = [];
        while (is_array($row = $statement->fetch(PDO::FETCH_ASSOC))) {
            $out[(string) $row['record_id']][] = self::shareJson($row);
        }

        return $out;
    }

    /** Lets the owner's other devices see that the shares of a record changed. The revision stays as it is. */
    public function touch(string $recordId): void
    {
        $this->pdo->prepare("UPDATE records SET change_seq = nextval('change_seq') WHERE id = ?")->execute([$recordId]);
    }

    /**
     * Ends every live share of a record: the recipients' devices learn of it through their feed.
     */
    public function endShares(string $recordId): void
    {
        $this->pdo->prepare(
            "UPDATE record_shares SET key = NULL, removed_at = now(), change_seq = nextval('change_seq')"
            . ' WHERE record_id = ? AND removed_at IS NULL',
        )->execute([$recordId]);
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
            'key' => $live ? ($owner ? $row['key'] : $row['share_key']) : null,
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
     * activated. Take lockSequence() first.
     */
    public static function touchSharesOf(PDO $pdo, string $ownerId): void
    {
        $pdo->prepare(
            "UPDATE record_shares SET change_seq = nextval('change_seq') WHERE removed_at IS NULL"
            . ' AND record_id IN (SELECT id FROM records WHERE owner_id = ?)',
        )->execute([$ownerId]);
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

    private const SELECT = 'SELECT r.id, r.owner_id, r.key, r.data, r.revision, r.created_at, r.updated_at, r.deleted_at,'
        . ' s.access AS share_access, s.key AS share_key, s.removed_at, o.public_key AS owner_public_key, o.status AS owner_status,'
        . ' GREATEST(r.change_seq, COALESCE(s.change_seq, 0)) AS seq'
        . ' FROM records r JOIN accounts o ON o.id = r.owner_id'
        . ' LEFT JOIN record_shares s ON s.record_id = r.id AND s.recipient_id = :me';
}
