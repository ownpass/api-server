<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\MailLink;
use OwnPass\Auth\Mailer;
use OwnPass\Auth\Tokens;
use OwnPass\Database\Locks;
use OwnPass\Database\Text;
use OwnPass\Database\Time;
use OwnPass\Directory\DirectoryService;
use OwnPass\Http\ProblemException;
use OwnPass\Record\RecordStore;

/** Accounts, invitations and clients, for administrators. The data of an account stays unreadable to them. */
class AdminService
{
    private const INVITATION_DAYS = 7;

    public function __construct(
        private readonly Connection $db,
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
        $rows = $this->db->fetchAllAssociative(
            "SELECT * FROM (SELECT id, name, name_key, email, email_key, role, status, created_at AS invited_at, last_login_at FROM accounts"
            . " UNION ALL SELECT id, name, name_key, email, email_key, role, 'invited', created_at, NULL FROM invitations WHERE accepted_at IS NULL) AS everyone"
            . ' ORDER BY name_key, email_key, id LIMIT :limit OFFSET :offset',
            ['limit' => $limit + 1, 'offset' => $offset],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        return [
            'items' => array_map(self::summary(...), array_slice($rows, 0, $limit)),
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
            $this->db->executeStatement('UPDATE accounts SET role = ? WHERE id = ?', [$role, $accountId]);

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
            $this->db->executeStatement("UPDATE accounts SET status = 'inactive' WHERE id = ?", [$accountId]);
            $this->db->executeStatement('DELETE FROM tokens WHERE account_id = ?', [$accountId]);
            RecordStore::touchSharesOf($this->db, $accountId);

            return null;
        });
    }

    public function activate(string $accountId): void
    {
        $this->inTransaction(function () use ($accountId): null {
            $this->lockedAccount($accountId);
            $this->db->executeStatement("UPDATE accounts SET status = 'active' WHERE id = ?", [$accountId]);
            RecordStore::touchSharesOf($this->db, $accountId);

            return null;
        });
    }

    /** @return array<string, mixed> an AccountSummary with status invited */
    public function invite(string $invitedBy, string $name, string $email, string $role): array
    {
        $id = Tokens::uuid();
        $token = Tokens::generate();

        $this->db->beginTransaction();
        try {
            // First a write: two invitations for one address wait for each other, and SQLite wants it before a read.
            Locks::named($this->db, 'registration');
            if ($this->db->fetchOne('SELECT 1 FROM accounts WHERE email_key = ?', [Text::key($email)]) !== false) {
                throw new ProblemException(409, 'already_exists', 'There is already an account with this email address');
            }
            $insert = 'INSERT INTO invitations (id, email, email_key, open_email_key, name, name_key, role, token_hash, invited_by, created_at, expires_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            $createdAt = Time::at();
            try {
                $this->db->executeStatement($insert, [
                    $id, $email, Text::key($email), Text::key($email), $name, Text::key($name), $role, Tokens::hash($token), $invitedBy,
                    $createdAt, Time::at(self::INVITATION_DAYS * 86400),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ProblemException(409, 'already_exists', 'This email address already has an open invitation');
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->mailInvitation($email, $name, $token);

        return self::summary(['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role, 'status' => 'invited', 'invited_at' => $createdAt, 'last_login_at' => null]);
    }

    public function cancelInvitation(string $invitationId): void
    {
        $statement = $this->db->executeStatement('DELETE FROM invitations WHERE id = ? AND accepted_at IS NULL', [$invitationId]);
        if ($statement !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
    }

    /** A new token and a new week. The old token stops working. */
    public function resendInvitation(string $invitationId): void
    {
        $token = Tokens::generate();
        $updated = $this->db->executeStatement(
            'UPDATE invitations SET token_hash = ?, expires_at = ? WHERE id = ? AND accepted_at IS NULL',
            [Tokens::hash($token), Time::at(self::INVITATION_DAYS * 86400), $invitationId],
        );
        $row = $this->db->fetchAssociative('SELECT email, name FROM invitations WHERE id = ?', [$invitationId]);
        if ((int) $updated !== 1 || $row === false) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        $this->mailInvitation((string) $row['email'], (string) $row['name'], $token);
    }

    /** @return list<array{id: string, name: string, enabled: bool}> */
    public function clients(): array
    {
        return array_map(self::client(...), $this->db->fetchAllAssociative('SELECT id, name, enabled FROM clients ORDER BY name'));
    }

    /**
     * A blocked client cannot log in, and the sessions it started end.
     *
     * @return array{id: string, name: string, enabled: bool}
     */
    public function setClientEnabled(string $clientId, bool $enabled): array
    {
        return $this->inTransaction(function () use ($clientId, $enabled): array {
            $this->db->executeStatement('UPDATE clients SET enabled = ? WHERE id = ?', [$enabled, $clientId], [ParameterType::BOOLEAN, ParameterType::STRING]);
            $row = $this->db->fetchAssociative('SELECT id, name, enabled FROM clients WHERE id = ?', [$clientId]);
            if (!is_array($row)) {
                throw new ProblemException(404, 'not_found', 'Not found');
            }
            if (!$enabled) {
                $this->db->executeStatement('DELETE FROM tokens WHERE client_id = ?', [$clientId]);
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
        // Serializes role and status changes, so two administrators cannot remove each other at the same time. It is the
        // records lock because deactivating and activating write change numbers too.
        Locks::records($this->db);
        $account = $this->db->fetchAssociative('SELECT id, name, email, role, status, last_login_at FROM accounts WHERE id = ?', [$accountId]);
        if (!is_array($account)) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return $account;
    }

    private function assertAnotherAdmin(string $accountId, string $message): void
    {
        if ((int) $this->db->fetchOne("SELECT count(*) FROM accounts WHERE role = 'admin' AND status = 'active' AND id <> ?", [$accountId]) === 0) {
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
        if ($row['status'] === 'invited') {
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
