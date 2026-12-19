<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use OwnPass\Auth\LoginService;
use OwnPass\Auth\MailLink;
use OwnPass\Auth\Mailer;
use OwnPass\Auth\Tokens;
use OwnPass\Directory\DirectoryService;
use OwnPass\Http\ProblemException;
use OwnPass\Record\RecordStore;
use PDO;

/** Accounts, invitations and clients, for administrators. The data of an account stays unreadable to them. */
class AdminService
{
    private const INVITATION_DAYS = 7;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Mailer $mailer,
        private readonly string $publicUrl = 'http://localhost:8080',
    ) {
    }

    /**
     * Accounts and open invitations together. For an invitation the id is the id of the invitation.
     *
     * @return array{items: list<array<string, mixed>>, nextCursor: string|null}
     */
    public function listAccounts(int $limit, ?string $cursor): array
    {
        $offset = $cursor === null ? 0 : DirectoryService::offset($cursor);
        $statement = $this->pdo->prepare(
            "SELECT * FROM (SELECT id, name, email, role, status, NULL::timestamptz AS invited_at, last_login_at FROM accounts"
            . " UNION ALL SELECT id, name, email, role, 'invited', created_at, NULL FROM invitations WHERE accepted_at IS NULL) AS everyone"
            . ' ORDER BY lower(name), email, id LIMIT :limit OFFSET :offset',
        );
        $statement->bindValue('limit', $limit + 1, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => array_values(array_map(self::summary(...), array_slice($rows, 0, $limit))),
            'nextCursor' => count($rows) > $limit ? DirectoryService::cursor($offset + $limit) : null,
        ];
    }

    /** @return array<string, mixed> an AccountSummary */
    public function setRole(string $accountId, string $role): array
    {
        return $this->inTransaction(function () use ($accountId, $role): array {
            $account = $this->lockedAccount($accountId);
            if ($role === 'user' && $account['role'] === 'admin' && $account['status'] === 'active') {
                $this->assertAnotherAdmin($accountId, 'The last administrator cannot be demoted');
            }
            $this->pdo->prepare('UPDATE accounts SET role = ? WHERE id = ?')->execute([$role, $accountId]);

            return self::summary([...$account, 'role' => $role, 'invited_at' => null]);
        });
    }

    /** Ends the sessions and blocks logins. Deactivating twice is fine. */
    public function deactivate(string $accountId): void
    {
        $this->inTransaction(function () use ($accountId): null {
            $account = $this->lockedAccount($accountId);
            if ($account['status'] === 'active' && $account['role'] === 'admin') {
                $this->assertAnotherAdmin($accountId, 'The last administrator cannot be deactivated');
            }
            // Recipients lose sight of the owner's shared items: their next sync shows tombstones.
            $this->pdo->exec('SELECT pg_advisory_xact_lock(7002)');
            $this->pdo->prepare("UPDATE accounts SET status = 'inactive' WHERE id = ?")->execute([$accountId]);
            $this->pdo->prepare('DELETE FROM tokens WHERE account_id = ?')->execute([$accountId]);
            RecordStore::touchSharesOf($this->pdo, $accountId);

            return null;
        });
    }

    public function activate(string $accountId): void
    {
        $this->inTransaction(function () use ($accountId): null {
            $this->lockedAccount($accountId);
            $this->pdo->exec('SELECT pg_advisory_xact_lock(7002)');
            $this->pdo->prepare("UPDATE accounts SET status = 'active' WHERE id = ?")->execute([$accountId]);
            RecordStore::touchSharesOf($this->pdo, $accountId);

            return null;
        });
    }

    /** @return array<string, mixed> an AccountSummary with status invited */
    public function invite(string $invitedBy, string $name, string $email, string $role): array
    {
        $id = Tokens::uuid();
        $token = Tokens::generate();

        $this->pdo->beginTransaction();
        try {
            $taken = $this->pdo->prepare('SELECT 1 FROM accounts WHERE email = ?');
            $taken->execute([$email]);
            if ($taken->fetchColumn() !== false) {
                throw new ProblemException(409, 'already_exists', 'There is already an account with this email address');
            }
            $insert = $this->pdo->prepare(
                'INSERT INTO invitations (id, email, name, role, token_hash, invited_by, expires_at)'
                . " VALUES (?, ?, ?, ?, ?, ?, now() + (? || ' days')::interval) RETURNING created_at",
            );
            try {
                $insert->execute([$id, $email, $name, $role, Tokens::hash($token), $invitedBy, self::INVITATION_DAYS]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23505') {
                    throw new ProblemException(409, 'already_exists', 'This email address already has an open invitation');
                }
                throw $e;
            }
            $createdAt = (string) $insert->fetchColumn();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->mailInvitation($email, $name, $token);

        return self::summary(['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role, 'status' => 'invited', 'invited_at' => $createdAt, 'last_login_at' => null]);
    }

    public function cancelInvitation(string $invitationId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM invitations WHERE id = ? AND accepted_at IS NULL');
        $statement->execute([$invitationId]);
        if ($statement->rowCount() !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
    }

    /** A new token and a new week. The old token stops working. */
    public function resendInvitation(string $invitationId): void
    {
        $token = Tokens::generate();
        $statement = $this->pdo->prepare(
            "UPDATE invitations SET token_hash = ?, expires_at = now() + (? || ' days')::interval"
            . ' WHERE id = ? AND accepted_at IS NULL RETURNING email, name',
        );
        $statement->execute([Tokens::hash($token), self::INVITATION_DAYS, $invitationId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        $this->mailInvitation((string) $row['email'], (string) $row['name'], $token);
    }

    /** @return list<array{id: string, name: string, enabled: bool}> */
    public function clients(): array
    {
        $statement = $this->pdo->query('SELECT id, name, enabled FROM clients ORDER BY name');
        \assert($statement !== false);

        return array_values(array_map(self::client(...), $statement->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * A blocked client cannot log in, and the sessions it started end.
     *
     * @return array{id: string, name: string, enabled: bool}
     */
    public function setClientEnabled(string $clientId, bool $enabled): array
    {
        return $this->inTransaction(function () use ($clientId, $enabled): array {
            $statement = $this->pdo->prepare('UPDATE clients SET enabled = ? WHERE id = ? RETURNING id, name, enabled');
            $statement->bindValue(1, $enabled, PDO::PARAM_BOOL);
            $statement->bindValue(2, $clientId);
            $statement->execute();
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new ProblemException(404, 'not_found', 'Not found');
            }
            if (!$enabled) {
                $this->pdo->prepare('DELETE FROM tokens WHERE client_id = ?')->execute([$clientId]);
            }

            return self::client($row);
        });
    }

    private function mailInvitation(string $email, string $name, string $token): void
    {
        $url = rtrim($this->publicUrl, '/') . '/register?invitation=' . $token;
        $this->mailer->send(
            $email,
            'You are invited to OwnPass',
            "Hello $name,\n\nYou were invited to an OwnPass server. Create your account here, within "
            . self::INVITATION_DAYS . " days:\n" . $url . "\n",
            null,
            new MailLink('Create your account', $url),
        );
    }

    /** @return array<string, mixed> the locked account row */
    private function lockedAccount(string $accountId): array
    {
        // Serializes role and status changes, so two administrators cannot remove each other at the same time.
        $this->pdo->exec('SELECT pg_advisory_xact_lock(7003)');
        $statement = $this->pdo->prepare('SELECT id, name, email, role, status, last_login_at FROM accounts WHERE id = ? FOR UPDATE');
        $statement->execute([$accountId]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($account)) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return $account;
    }

    private function assertAnotherAdmin(string $accountId, string $message): void
    {
        $others = $this->pdo->prepare("SELECT count(*) FROM accounts WHERE role = 'admin' AND status = 'active' AND id <> ?");
        $others->execute([$accountId]);
        if ((int) $others->fetchColumn() === 0) {
            throw new ProblemException(409, 'conflict', $message);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function summary(array $row): array
    {
        $summary = ['id' => $row['id'], 'name' => $row['name'], 'email' => $row['email'], 'role' => $row['role'], 'status' => $row['status']];
        if ($row['invited_at'] !== null) {
            $summary['invitedAt'] = LoginService::time((string) $row['invited_at']);
        }
        if ($row['status'] !== 'invited') {
            $summary['lastLoginAt'] = $row['last_login_at'] === null ? null : LoginService::time((string) $row['last_login_at']);
        }

        return $summary;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: string, name: string, enabled: bool}
     */
    private static function client(array $row): array
    {
        return ['id' => (string) $row['id'], 'name' => (string) $row['name'], 'enabled' => (bool) $row['enabled']];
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
