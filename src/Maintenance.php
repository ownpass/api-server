<?php

declare(strict_types=1);

namespace OwnPass;

use Doctrine\DBAL\Connection;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;

/** The periodic clean-up (bin/purge). Safe to run as often as wanted, and by more than one process. */
class Maintenance
{
    public function __construct(private readonly Connection $db, private readonly int $tombstoneRetentionDays = 90)
    {
    }

    public static function tombstoneRetentionDaysFromEnvironment(): int
    {
        return (int) (getenv('TOMBSTONE_RETENTION_DAYS') ?: 90);
    }

    /**
     * @return array{rateLimits: int, tokens: int, invitations: int, tombstones: int, shares: int}
     */
    public function purge(): array
    {
        $count = fn (string $sql, array $params): int => (int) $this->db->executeStatement($sql, $params);

        $this->db->beginTransaction();
        try {
            // The floor has to be raised in the same step that deletes the tombstones, with no record written meanwhile.
            Locks::records($this->db);
            $old = Time::at(-$this->tombstoneRetentionDays * 86400);
            $floor = max(
                (int) $this->db->fetchOne('SELECT MAX(change_seq) FROM records WHERE deleted_at < ?', [$old]),
                (int) $this->db->fetchOne('SELECT MAX(change_seq) FROM record_shares WHERE removed_at < ?', [$old]),
            );
            $this->db->executeStatement('UPDATE sync_state SET tombstone_floor = ? WHERE tombstone_floor < ?', [$floor, $floor]);

            $result = [
                'rateLimits' => $count('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]),
                // A rotated refresh token is kept until it would have expired anyway: its reuse is what reveals a copy.
                'tokens' => $count('DELETE FROM tokens WHERE expires_at < ?', [Time::at()]),
                'invitations' => $count('DELETE FROM invitations WHERE accepted_at IS NOT NULL AND accepted_at < ?', [Time::at(-30 * 86400)]),
                'tombstones' => $count('DELETE FROM records WHERE deleted_at < ?', [$old]),
                'shares' => $count('DELETE FROM record_shares WHERE removed_at < ?', [$old]),
            ];
            $this->db->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
