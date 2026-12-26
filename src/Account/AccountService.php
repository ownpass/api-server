<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OwnPass\Auth\AuthContext;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\PreloginHandler;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\SecurityNotices;
use OwnPass\Auth\Tokens;
use OwnPass\Database\Locks;
use OwnPass\Database\Text;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/** The signed in account: profile, keys, password, recovery key and vault key rotation. */
class AccountService
{
    public function __construct(
        private readonly Connection $db,
        private readonly LoginService $login,
        private readonly RateLimiter $limiter,
        private readonly SecurityNotices $notices,
    ) {
    }

    /** @return array{name: string, email: string, role: string} */
    public function invitation(string $token, string $remoteAddress): array
    {
        $this->limiter->hit('invitation:ip:' . $remoteAddress, 30, 900);

        $row = $this->db->fetchAssociative(
            'SELECT name, email, role FROM invitations WHERE token_hash = ? AND accepted_at IS NULL AND expires_at > ?',
            [Tokens::hash($token), Time::at()],
        );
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

    /**
     * The address is the login name and where activation codes go, so changing it takes the password.
     *
     * @return array<string, mixed>
     */
    public function update(AuthContext $auth, ?string $name, ?string $email, ?string $currentAuthKey = null, ?bool $websiteIcons = null): array
    {
        $old = (string) $this->login->accountById($auth->accountId)['email'];
        $moves = $email !== null && Text::key($email) !== Text::key($old);
        if ($moves) {
            if ($currentAuthKey === null) {
                throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'currentAuthKey', 'message' => 'Needed to change the email address']]);
            }
            $this->prove($auth, $currentAuthKey);
        }

        try {
            $this->db->executeStatement(
                'UPDATE accounts SET name = COALESCE(?, name), name_key = COALESCE(?, name_key),'
                . ' email = COALESCE(?, email), email_key = COALESCE(?, email_key) WHERE id = ?',
                [$name, $name === null ? null : Text::key($name), $email, $email === null ? null : Text::key($email), $auth->accountId],
            );
        } catch (UniqueConstraintViolationException) {
            throw new ProblemException(409, 'already_exists', 'That email address is already in use');
        }

        if ($websiteIcons !== null) {
            $this->db->executeStatement('UPDATE accounts SET website_icons = ? WHERE id = ?', [$websiteIcons, $auth->accountId], [ParameterType::BOOLEAN, ParameterType::STRING]);
        }

        if ($moves) {
            $this->notices->tell($old, 'The e-mail address of your OwnPass account changed', "Your account now uses {$email} instead of this address.");
        }

        return $this->get($auth);
    }

    /** Whether the account wants the server to fetch website icons for it. */
    public function wantsWebsiteIcons(AuthContext $auth): bool
    {
        return (bool) $this->login->accountById($auth->accountId)['website_icons'];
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

        $this->db->beginTransaction();
        $this->db->executeStatement('UPDATE accounts SET kdf = ?, auth_verifier = ?, protected_vault_key = ? WHERE id = ?', [json_encode($kdf, JSON_THROW_ON_ERROR), $verifier, $protectedVaultKey, $auth->accountId]);
        $this->revokeOtherSessions($auth);
        $this->db->commit();
        $this->notices->tell((string) $this->login->accountById($auth->accountId)['email'], 'Your OwnPass master password was changed', 'The master password of your account was just changed.');
    }

    /** Crypto-spec 5.6. The old recovery key stops working at once. */
    public function replaceRecoveryKey(AuthContext $auth, string $currentAuthKey, string $recoveryAuthKey, string $recoveryProtectedVaultKey): void
    {
        $this->prove($auth, $currentAuthKey);

        $this->db->executeStatement('UPDATE accounts SET recovery_auth_verifier = ?, recovery_protected_vault_key = ? WHERE id = ?', [password_hash($recoveryAuthKey, PASSWORD_ARGON2ID), $recoveryProtectedVaultKey, $auth->accountId]);
    }

    /**
     * Crypto-spec section 9, all or nothing. Every live record of the account has to be in the request with the
     * revision the client saw. Otherwise nothing changes and the answer is 409 with the ids that differ.
     */
    public function rotateKeys(AuthContext $auth, RotateKeysRequest $request): void
    {
        $this->prove($auth, $request->currentAuthKey);

        $this->db->beginTransaction();
        try {
            // As for every write of records: change_seq has to follow the commit order.
            Locks::records($this->db);
            Locks::account($this->db, $auth->accountId);

            $revisions = [];
            foreach ($this->db->fetchAllAssociative('SELECT id, revision FROM records WHERE owner_id = ? AND deleted_at IS NULL', [$auth->accountId]) as $row) {
                $revisions[(string) $row['id']] = (int) $row['revision'];
            }

            $conflicts = $this->conflicts($request, $revisions);
            if ($conflicts !== []) {
                throw new ProblemException(409, 'revision_conflict', 'A record changed since it was read', extra: ['conflictingIds' => $conflicts]);
            }

            $this->rotateGrants($auth, $request->emergencyGrants);

            foreach ($request->records as $record) {
                $this->rotateRecord($record);
            }
            $this->db->executeStatement(
                'UPDATE accounts SET protected_vault_key = ?, recovery_protected_vault_key = ?, encrypted_private_key = ? WHERE id = ?',
                [$request->protectedVaultKey, $request->recoveryProtectedVaultKey, $request->encryptedPrivateKey, $auth->accountId],
            );
            $this->revokeOtherSessions($auth);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * The new vault key, wrapped again for every trusted contact (crypto-spec 7.10.4).
     *
     * @param array<string, string> $keys grant id to wrapped key
     */
    private function rotateGrants(AuthContext $auth, array $keys): void
    {
        $existing = array_map('strval', $this->db->fetchFirstColumn('SELECT id FROM emergency_grants WHERE owner_id = ?', [$auth->accountId]));
        $sent = array_map('strval', array_keys($keys));
        sort($existing);
        sort($sent);
        if ($existing !== $sent) {
            throw new ProblemException(409, 'grants_mismatch', 'The trusted contacts changed since they were read');
        }

        foreach ($keys as $id => $key) {
            $this->db->executeStatement('UPDATE emergency_grants SET grant_key = ? WHERE id = ?', [$key, $id]);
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
        $existing = array_map('strval', $this->db->fetchFirstColumn('SELECT recipient_id FROM record_shares WHERE record_id = ? AND removed_at IS NULL', [$record->id]));
        $sent = array_column($record->shares ?? [], 'recipientId');
        sort($existing);
        sort($sent);

        return $existing !== $sent;
    }

    private function rotateRecord(RotatedRecord $record): void
    {
        $this->db->executeStatement(
            'UPDATE records SET record_key = ?, data = COALESCE(?, data), revision = revision + 1, change_seq = ?, updated_at = ? WHERE id = ?',
            [$record->key, $record->data, Locks::nextChange($this->db), Time::at(), $record->id],
        );

        foreach ($record->shares ?? [] as $row) {
            $this->db->executeStatement(
                'UPDATE record_shares SET share_key = ?, access = ?, change_seq = ? WHERE record_id = ? AND recipient_id = ?',
                [$row['key'], $row['access'], Locks::nextChange($this->db), $record->id, $row['recipientId']],
            );
        }
    }

    /** The password proof that guards a sensitive change. */
    public function prove(AuthContext $auth, string $currentAuthKey): void
    {
        $this->limiter->hit('proof:account:' . $auth->accountId, 10, 900);
        $account = $this->login->accountById($auth->accountId);
        if (!password_verify($currentAuthKey, (string) $account['auth_verifier'])) {
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }
    }

    private function revokeOtherSessions(AuthContext $auth): void
    {
        $this->db->executeStatement('DELETE FROM tokens WHERE account_id = ? AND session_id <> ?', [$auth->accountId, $auth->sessionId]);
    }
}
