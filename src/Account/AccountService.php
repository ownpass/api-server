<?php

declare(strict_types=1);

namespace OwnPass\Account;

use OwnPass\Auth\AuthContext;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\PreloginHandler;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\Tokens;
use OwnPass\Http\ProblemException;
use PDO;

/** The signed in account: profile, keys, password, recovery key and vault key rotation. */
class AccountService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly LoginService $login,
        private readonly RateLimiter $limiter,
    ) {
    }

    /** @return array{name: string, email: string, role: string} */
    public function invitation(string $token, string $remoteAddress): array
    {
        $this->limiter->hit('invitation:ip:' . $remoteAddress, 30, 900);

        $statement = $this->pdo->prepare(
            'SELECT name, email, role FROM invitations WHERE token_hash = ? AND accepted_at IS NULL AND expires_at > now()',
        );
        $statement->execute([Tokens::hash($token)]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return ['name' => (string) $row['name'], 'email' => (string) $row['email'], 'role' => (string) $row['role']];
    }

    /** @return array<string, mixed> */
    public function get(AuthContext $auth): array
    {
        return LoginService::accountJson($this->login->accountById($auth->accountId));
    }

    /** @return array<string, mixed> */
    public function update(AuthContext $auth, ?string $name, ?string $email): array
    {
        try {
            $this->pdo->prepare('UPDATE accounts SET name = COALESCE(?, name), email = COALESCE(?, email) WHERE id = ?')
                ->execute([$name, $email, $auth->accountId]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23505') {
                throw new ProblemException(409, 'already_exists', 'That email address is already in use');
            }
            throw $e;
        }

        return $this->get($auth);
    }

    /** @return array<string, mixed> an AccountKeys */
    public function keys(AuthContext $auth): array
    {
        $account = $this->login->accountById($auth->accountId);

        return [
            'accountId' => $account['id'],
            'kdf' => PreloginHandler::ordered(json_decode((string) $account['kdf'], true, flags: JSON_THROW_ON_ERROR)),
            'protectedVaultKey' => $account['protected_vault_key'],
            'publicKey' => $account['public_key'],
            'encryptedPrivateKey' => $account['encrypted_private_key'],
        ];
    }

    /**
     * Crypto-spec 5.5. Replaces kdf, the authKey hash and protectedVaultKey, and ends every other session.
     *
     * @param array{version: int, algorithm: string, memoryKiB: int, iterations: int, parallelism: int, salt: string} $kdf
     */
    public function changePassword(AuthContext $auth, string $currentAuthKey, array $kdf, string $authKey, string $protectedVaultKey): void
    {
        $this->prove($auth, $currentAuthKey);
        $verifier = password_hash($authKey, PASSWORD_ARGON2ID);

        $this->pdo->beginTransaction();
        $this->pdo->prepare('UPDATE accounts SET kdf = ?, auth_verifier = ?, protected_vault_key = ? WHERE id = ?')
            ->execute([json_encode($kdf, JSON_THROW_ON_ERROR), $verifier, $protectedVaultKey, $auth->accountId]);
        $this->revokeOtherSessions($auth);
        $this->pdo->commit();
    }

    /** Crypto-spec 5.6. The old recovery key stops working at once. */
    public function replaceRecoveryKey(AuthContext $auth, string $currentAuthKey, string $recoveryAuthKey, string $recoveryProtectedVaultKey): void
    {
        $this->prove($auth, $currentAuthKey);

        $this->pdo->prepare('UPDATE accounts SET recovery_auth_verifier = ?, recovery_protected_vault_key = ? WHERE id = ?')
            ->execute([password_hash($recoveryAuthKey, PASSWORD_ARGON2ID), $recoveryProtectedVaultKey, $auth->accountId]);
    }

    /**
     * Crypto-spec section 9, all or nothing. Every live record of the account has to be in the request with the
     * revision the client saw. Otherwise nothing changes and the answer is 409 with the ids that differ.
     */
    public function rotateKeys(AuthContext $auth, RotateKeysRequest $request): void
    {
        $this->prove($auth, $request->currentAuthKey);

        $this->pdo->beginTransaction();
        try {
            // As for every write of records: change_seq has to follow the commit order.
            $this->pdo->exec('SELECT pg_advisory_xact_lock(7002)');
            $this->pdo->prepare('SELECT id FROM accounts WHERE id = ? FOR UPDATE')->execute([$auth->accountId]);

            $live = $this->pdo->prepare('SELECT id, revision FROM records WHERE owner_id = ? AND deleted_at IS NULL FOR UPDATE');
            $live->execute([$auth->accountId]);
            $revisions = [];
            while (is_array($row = $live->fetch(PDO::FETCH_ASSOC))) {
                $revisions[(string) $row['id']] = (int) $row['revision'];
            }

            $conflicts = $this->conflicts($request, $revisions);
            if ($conflicts !== []) {
                throw new ProblemException(409, 'revision_conflict', 'A record changed since it was read', extra: ['conflictingIds' => $conflicts]);
            }

            foreach ($request->records as $record) {
                $this->rotateRecord($record);
            }
            $this->pdo->prepare(
                'UPDATE accounts SET protected_vault_key = ?, recovery_protected_vault_key = ?, encrypted_private_key = ? WHERE id = ?',
            )->execute([$request->protectedVaultKey, $request->recoveryProtectedVaultKey, $request->encryptedPrivateKey, $auth->accountId]);
            $this->revokeOtherSessions($auth);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, int> $revisions the live records of the account, by id
     * @return list<string>
     */
    private function conflicts(RotateKeysRequest $request, array $revisions): array
    {
        $conflicts = [];
        $sent = [];
        foreach ($request->records as $record) {
            $sent[$record->id] = true;
            if (($revisions[$record->id] ?? null) !== $record->expectedRevision || $this->sharesDiffer($record)) {
                $conflicts[] = $record->id;
            }
        }
        foreach (array_keys($revisions) as $id) {
            if (!isset($sent[$id])) {
                $conflicts[] = (string) $id;
            }
        }

        return $conflicts;
    }

    /** A full rotation has to wrap the new itemKey for exactly the recipients that exist now. */
    private function sharesDiffer(RotatedRecord $record): bool
    {
        if ($record->data === null) {
            return false;
        }
        $statement = $this->pdo->prepare('SELECT recipient_id FROM record_shares WHERE record_id = ? AND removed_at IS NULL');
        $statement->execute([$record->id]);
        $existing = array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
        $sent = array_column($record->shares ?? [], 'recipientId');
        sort($existing);
        sort($sent);

        return $existing !== $sent;
    }

    private function rotateRecord(RotatedRecord $record): void
    {
        $this->pdo->prepare(
            "UPDATE records SET key = ?, data = COALESCE(?, data), revision = revision + 1,"
            . " change_seq = nextval('change_seq'), updated_at = now() WHERE id = ?",
        )->execute([$record->key, $record->data, $record->id]);

        $share = $this->pdo->prepare(
            "UPDATE record_shares SET key = ?, access = ?, change_seq = nextval('change_seq') WHERE record_id = ? AND recipient_id = ?",
        );
        foreach ($record->shares ?? [] as $row) {
            $share->execute([$row['key'], $row['access'], $record->id, $row['recipientId']]);
        }
    }

    private function prove(AuthContext $auth, string $currentAuthKey): void
    {
        $this->limiter->hit('proof:account:' . $auth->accountId, 10, 900);
        $account = $this->login->accountById($auth->accountId);
        if (!password_verify($currentAuthKey, (string) $account['auth_verifier'])) {
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }
    }

    private function revokeOtherSessions(AuthContext $auth): void
    {
        $this->pdo->prepare('DELETE FROM tokens WHERE account_id = ? AND session_id <> ?')->execute([$auth->accountId, $auth->sessionId]);
    }
}
