<?php

declare(strict_types=1);

namespace OwnPass\Record;

use OwnPass\Auth\AuthContext;
use OwnPass\Http\ProblemException;
use PDO;

/** Sharing a record with other accounts of the server (crypto-spec 7.8). The share keys are ciphertext to the server. */
class ShareService
{
    public function __construct(private readonly PDO $pdo, private readonly RecordStore $store)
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

            $existing = $this->pdo->prepare('SELECT removed_at FROM record_shares WHERE record_id = ? AND recipient_id = ? FOR UPDATE');
            $existing->execute([$recordId, $recipientId]);
            $row = $existing->fetch(PDO::FETCH_ASSOC);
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
            $changed = $this->pdo->prepare(
                "UPDATE record_shares SET access = ?, change_seq = nextval('change_seq')"
                . ' WHERE record_id = ? AND recipient_id = ? AND removed_at IS NULL',
            );
            $changed->execute([$access, $recordId, $recipientId]);
            if ($changed->rowCount() !== 1) {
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
            $this->store->lockSequence();
            $row = $this->store->find($auth->accountId, $recordId, lock: true);
            if ($row === null || RecordService::gone($row, $auth->accountId)) {
                throw RecordService::notFound();
            }
            if ($recipientId !== $auth->accountId || $row['owner_id'] === $auth->accountId) {
                throw new ProblemException(403, 'forbidden', 'Not allowed');
            }
            $ended = $this->pdo->prepare(
                "UPDATE record_shares SET key = NULL, removed_at = now(), change_seq = nextval('change_seq')"
                . ' WHERE record_id = ? AND recipient_id = ? AND removed_at IS NULL',
            );
            $ended->execute([$recordId, $recipientId]);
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

            $this->pdo->prepare(
                "UPDATE records SET key = ?, data = ?, revision = revision + 1, change_seq = nextval('change_seq'), updated_at = now()"
                . ' WHERE id = ?',
            )->execute([$key, $data, $recordId]);
            $this->pdo->prepare(
                "UPDATE record_shares SET key = NULL, removed_at = now(), change_seq = nextval('change_seq')"
                . ' WHERE record_id = ? AND removed_at IS NULL AND NOT (recipient_id = ANY(?::uuid[]))',
            )->execute([$recordId, '{' . implode(',', array_keys($kept)) . '}']);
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
            $this->store->lockSequence();
        }
        $row = $this->store->find($auth->accountId, $recordId, $lock);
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
        $active = $this->pdo->prepare("SELECT 1 FROM accounts WHERE id = ? AND status = 'active'");
        $active->execute([$recipientId]);
        if ($active->fetchColumn() === false) {
            throw self::invalid($field, 'Not an active account');
        }
    }

    private function writeShare(string $recordId, string $recipientId, string $access, string $key): void
    {
        $this->pdo->prepare(
            "INSERT INTO record_shares (record_id, recipient_id, access, key) VALUES (?, ?, ?, ?)"
            . " ON CONFLICT (record_id, recipient_id) DO UPDATE SET access = excluded.access, key = excluded.key,"
            . " removed_at = NULL, created_at = CASE WHEN record_shares.removed_at IS NULL THEN record_shares.created_at ELSE now() END,"
            . " change_seq = nextval('change_seq')",
        )->execute([$recordId, $recipientId, $access, $key]);
    }

    /** @return array{recipientId: string, access: string, createdAt: string} */
    private function share(string $recordId, string $recipientId): array
    {
        $statement = $this->pdo->prepare('SELECT recipient_id, access, created_at FROM record_shares WHERE record_id = ? AND recipient_id = ?');
        $statement->execute([$recordId, $recipientId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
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
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
