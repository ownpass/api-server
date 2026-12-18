<?php

declare(strict_types=1);

namespace OwnPass;

use PDO;

/** The periodic clean-up (bin/purge). Safe to run as often as wanted, and by more than one process. */
class Maintenance
{
    public function __construct(private readonly PDO $pdo, private readonly int $tombstoneRetentionDays = 90)
    {
    }

    /**
     * @return array{rateLimits: int, tokens: int, invitations: int, tombstones: int, shares: int}
     */
    public function purge(): array
    {
        $count = $this->run(...);

        $this->pdo->beginTransaction();
        try {
            // Keep the order of change_seq: the floor has to be raised in the same step that deletes the tombstones.
            $this->pdo->exec('SELECT pg_advisory_xact_lock(7002)');
            $retention = (string) $this->tombstoneRetentionDays;
            $floor = $this->pdo->prepare(
                "UPDATE sync_state SET tombstone_floor = GREATEST(tombstone_floor, COALESCE(("
                . " SELECT max(seq) FROM ("
                . "  SELECT change_seq AS seq FROM records WHERE deleted_at < now() - (? || ' days')::interval"
                . "  UNION ALL SELECT change_seq FROM record_shares WHERE removed_at < now() - (? || ' days')::interval"
                . ' ) old), 0))',
            );
            $floor->execute([$retention, $retention]);

            $result = [
                'rateLimits' => $count("DELETE FROM rate_limits WHERE window_start < now() - interval '1 day'"),
                // A rotated refresh token is kept until it would have expired anyway: its reuse is what reveals a copy.
                'tokens' => $count('DELETE FROM tokens WHERE expires_at < now()'),
                'invitations' => $count("DELETE FROM invitations WHERE accepted_at IS NOT NULL AND accepted_at < now() - interval '30 days'"),
                'tombstones' => $count("DELETE FROM records WHERE deleted_at < now() - (? || ' days')::interval", [$retention]),
                'shares' => $count("DELETE FROM record_shares WHERE removed_at < now() - (? || ' days')::interval", [$retention]),
            ];
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param list<string> $params */
    private function run(string $sql, array $params = []): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }
}
