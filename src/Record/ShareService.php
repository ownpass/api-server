<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use OwnPass\Auth\AuthContext;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/** Sharing a record with other accounts of the server (crypto-spec 7.8). The share keys are ciphertext to the server. */
class ShareService
{
    public function __construct(private readonly Connection $db, private readonly RecordStore $store)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(AuthContext $auth, string $recordId): array
    {
        $this->ownRecord($auth, $recordId);

        return $this->store->sharesOf([$recordId])[$recordId] ?? [];
    }

    /**
     * @param string $key the itemKey wrapped for the recipient
     * @return array{recipientId: string, access: string, createdAt: string}
     */
    public function create(AuthContext $auth, string $recordId, string $recipientId, string $access, string $key): array
    {
        return $this->inTransaction(function () use ($auth, $recordId, $recipientId, $access, $key): array {
            $this->ownRecord($auth, $recordId, lock: true);
            $this->assertRecipient($auth, $recipientId);

            $row = $this->db->fetchAssociative('SELECT removed_at FROM record_shares WHERE record_id = ? AND recipient_id = ?', [$recordId, $recipientId]);
            if (is_array($row) && $row['removed_at'] === null) {
                throw new ProblemException(409, 'already_exists', 'The record is already shared with this account');
            }

            $this->writeShare($recordId, $recipientId, $access, $key);
            $this->store->touch($recordId);

            return $this->share($recordId, $recipientId);
        });
    }

    /** @return array{recipientId: string, access: string, createdAt: string} */
    public function updateAccess(AuthContext $auth, string $recordId, string $recipientId, string $access): array
    {
        return $this->inTransaction(function () use ($auth, $recordId, $recipientId, $access): array {
            $this->ownRecord($auth, $recordId, lock: true);
            $changed = $this->db->executeStatement(
                'UPDATE record_shares SET access = ?, change_seq = ? WHERE record_id = ? AND recipient_id = ? AND removed_at IS NULL',
                [$access, Locks::nextChange($this->db), $recordId, $recipientId],
            );
            if ($changed !== 1) {
                throw RecordService::notFound();
            }
            $this->store->touch($recordId);

            return $this->share($recordId, $recipientId);
        });
    }

    /** A recipient gives a share up. The owner revokes with rotate instead (crypto-spec 7.8.5). */
    public function leave(AuthContext $auth, string $recordId, string $recipientId): void
    {
        $this->inTransaction(function () use ($auth, $recordId, $recipientId): null {
            Locks::records($this->db);
            $row = $this->store->find($auth->accountId, $recordId);
            if ($row === null || RecordService::gone($row, $auth->accountId)) {
                throw RecordService::notFound();
            }
            if ($recipientId !== $auth->accountId || $row['owner_id'] === $auth->accountId) {
                throw new ProblemException(403, 'forbidden', 'Not allowed');
            }
            $this->db->executeStatement(
                'UPDATE record_shares SET share_key = NULL, removed_at = ?, change_seq = ? WHERE record_id = ? AND recipient_id = ? AND removed_at IS NULL',
                [Time::at(), Locks::nextChange($this->db), $recordId, $recipientId],
            );
            $this->store->touch($recordId);

            return null;
        });
    }

    /**
     * Crypto-spec 7.8.5, atomic: a new key and data for the record, new share keys for the recipients that stay, and the
     * end of every other share.
     *
     * @param list<array{recipientId: string, access: string, key: string}> $shares
     * @return array<string, mixed> a Record
     */
    public function rotate(AuthContext $auth, string $recordId, int $revision, string $key, string $data, array $shares): array
    {
        return $this->inTransaction(function () use ($auth, $recordId, $revision, $key, $data, $shares): array {
            $row = $this->ownRecord($auth, $recordId, lock: true);
            if ((int) $row['revision'] !== $revision) {
                throw RecordService::stale();
            }

            $kept = [];
            foreach ($shares as $index => $share) {
                if (isset($kept[$share['recipientId']])) {
                    throw self::invalid("shares[$index].recipientId", 'Listed twice');
                }
                $kept[$share['recipientId']] = true;
                $this->assertRecipient($auth, $share['recipientId'], "shares[$index].recipientId");
            }

            $now = Time::at();
            $this->db->executeStatement(
                'UPDATE records SET record_key = ?, data = ?, revision = revision + 1, change_seq = ?, updated_at = ? WHERE id = ?',
                [$key, $data, Locks::nextChange($this->db), $now, $recordId],
            );
            // An empty list would become NOT IN (NULL), which matches nothing: without anyone to keep, every share ends.
            if ($kept === []) {
                $this->store->endShares($recordId);
            } else {
                $this->db->executeStatement(
                    'UPDATE record_shares SET share_key = NULL, removed_at = ?, change_seq = ? WHERE record_id = ? AND removed_at IS NULL AND recipient_id NOT IN (?)',
                    [$now, Locks::nextChange($this->db), $recordId, array_keys($kept)],
                    [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ArrayParameterType::STRING],
                );
            }
            foreach ($shares as $share) {
                $this->writeShare($recordId, $share['recipientId'], $share['access'], $share['key']);
            }

            $fresh = $this->store->find($auth->accountId, $recordId);
            \assert($fresh !== null);

            return RecordStore::json($fresh, $auth->accountId, $this->store->sharesOf([$recordId]));
        });
    }

    /**
     * The owner's live record, or the problem that fits: 404 for a stranger or a deleted record, 403 for a recipient.
     *
     * @return array<string, mixed>
     */
    private function ownRecord(AuthContext $auth, string $recordId, bool $lock = false): array
    {
        if ($lock) {
            Locks::records($this->db);
        }
        $row = $this->store->find($auth->accountId, $recordId);
        if ($row === null || RecordService::gone($row, $auth->accountId)) {
            throw RecordService::notFound();
        }
        if ($row['owner_id'] !== $auth->accountId) {
            throw new ProblemException(403, 'forbidden', 'Not allowed');
        }

        return $row;
    }

    private function assertRecipient(AuthContext $auth, string $recipientId, string $field = 'recipientId'): void
    {
        if ($recipientId === $auth->accountId) {
            throw self::invalid($field, 'A record cannot be shared with its owner');
        }
        if ($this->db->fetchOne("SELECT 1 FROM accounts WHERE id = ? AND status = 'active'", [$recipientId]) === false) {
            throw self::invalid($field, 'Not an active account');
        }
    }

    /** A share that had ended starts again, with a new date. Only for a transaction that holds Locks::records(). */
    private function writeShare(string $recordId, string $recipientId, string $access, string $key): void
    {
        $seq = Locks::nextChange($this->db);
        $existing = $this->db->fetchAssociative('SELECT removed_at FROM record_shares WHERE record_id = ? AND recipient_id = ?', [$recordId, $recipientId]);
        if ($existing === false) {
            $this->db->executeStatement(
                'INSERT INTO record_shares (record_id, recipient_id, access, share_key, change_seq) VALUES (?, ?, ?, ?, ?)',
                [$recordId, $recipientId, $access, $key, $seq],
            );

            return;
        }
        $this->db->executeStatement(
            'UPDATE record_shares SET access = ?, share_key = ?, removed_at = NULL, change_seq = ?'
            . ($existing['removed_at'] === null ? '' : ', created_at = CURRENT_TIMESTAMP')
            . ' WHERE record_id = ? AND recipient_id = ?',
            [$access, $key, $seq, $recordId, $recipientId],
        );
    }

    /** @return array{recipientId: string, access: string, createdAt: string} */
    private function share(string $recordId, string $recipientId): array
    {
        $row = $this->db->fetchAssociative('SELECT recipient_id, access, created_at FROM record_shares WHERE record_id = ? AND recipient_id = ?', [$recordId, $recipientId]);
        \assert(is_array($row));

        return RecordStore::shareJson($row);
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => $field, 'message' => $message]]);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function inTransaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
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
