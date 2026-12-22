<?php

declare(strict_types=1);

namespace OwnPass\Emergency;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use OwnPass\Account\AccountService;
use OwnPass\Auth\AuthContext;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\Mailer;
use OwnPass\Auth\MailLink;
use OwnPass\Auth\RateLimiter;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/**
 * Trusted contacts (crypto-spec 7.10). The server holds the owner's vault key wrapped for the contact, and hands it out
 * only after the waiting period. It can never open it itself.
 */
class EmergencyService
{
    public const MAX_CONTACTS = 5;
    public const MIN_WAIT_DAYS = 1;
    public const MAX_WAIT_DAYS = 90;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountService $accounts,
        private readonly RateLimiter $limiter,
        private readonly Mailer $mailer,
        private readonly string $publicUrl,
        private readonly bool $enabled = true,
    ) {
    }

    /** @return array{granted: list<array<string, mixed>>, received: list<array<string, mixed>>} */
    public function list(AuthContext $auth): array
    {
        $of = fn (string $column): array => $this->db->fetchAllAssociative(self::SELECT . " WHERE g.$column = ? ORDER BY g.created_at, g.id", [$auth->accountId]);

        return [
            // The owner gets the wrapped key back, to check the contact's public key at a vault key rotation.
            'granted' => array_map(fn (array $row): array => $this->json($row) + ['key' => $row['grant_key']], $of('owner_id')),
            'received' => array_map(fn (array $row): array => $this->json($row), $of('contact_id')),
        ];
    }

    /** @return array<string, mixed> an EmergencyGrant */
    public function create(AuthContext $auth, string $currentAuthKey, string $id, string $contactId, int $waitDays, string $key): array
    {
        $this->assertEnabled();
        $this->accounts->prove($auth, $currentAuthKey);
        if ($contactId === $auth->accountId) {
            throw new ProblemException(400, 'validation_failed', 'Validation failed', [['field' => 'contactId', 'message' => 'You cannot be your own contact']]);
        }

        $this->db->beginTransaction();
        try {
            // Keeps a vault key rotation out, and two requests from going over the limit.
            Locks::account($this->db, $auth->accountId);
            if ($this->db->fetchOne("SELECT 1 FROM accounts WHERE id = ? AND status = 'active'", [$contactId]) === false) {
                throw new ProblemException(404, 'not_found', 'Not found');
            }
            if ((int) $this->db->fetchOne('SELECT COUNT(*) FROM emergency_grants WHERE owner_id = ?', [$auth->accountId]) >= self::MAX_CONTACTS) {
                throw new ProblemException(409, 'conflict', 'An account has at most ' . self::MAX_CONTACTS . ' trusted contacts');
            }
            $this->db->executeStatement(
                'INSERT INTO emergency_grants (id, owner_id, contact_id, wait_days, grant_key) VALUES (?, ?, ?, ?, ?)',
                [$id, $auth->accountId, $contactId, $waitDays, $key],
            );
            $this->db->commit();
        } catch (UniqueConstraintViolationException) {
            $this->abort();
            throw new ProblemException(409, 'already_exists', 'This person is already a trusted contact');
        } catch (\Throwable $e) {
            $this->abort();
            throw $e;
        }

        $row = $this->row($auth, $id);
        $this->tell(
            (string) $row['contact_email'],
            'You are a trusted contact in OwnPass',
            "{$row['owner_name']} ({$row['owner_email']}) made you their trusted contact. If something happens to them, you can\n"
            . "ask for access to their passwords. You get it when they do not refuse within {$waitDays} days.",
        );

        return $this->json($row);
    }

    /** @return array<string, mixed> an EmergencyGrant */
    public function update(AuthContext $auth, string $id, string $currentAuthKey, int $waitDays): array
    {
        $this->assertEnabled();
        $this->owned($auth, $id);
        $this->accounts->prove($auth, $currentAuthKey);

        // Not while requested: a shorter period would release at once, without the owner hearing of it.
        $changed = $this->db->executeStatement('UPDATE emergency_grants SET wait_days = ? WHERE id = ? AND requested_at IS NULL', [$waitDays, $id]);
        $row = $this->row($auth, $id);
        if ($changed === 0 && $row['requested_at'] !== null) {
            throw new ProblemException(409, 'conflict', 'Access is requested: refuse the request first');
        }

        return $this->json($row);
    }

    public function delete(AuthContext $auth, string $id): void
    {
        $row = $this->row($auth, $id);
        $this->db->executeStatement('DELETE FROM emergency_grants WHERE id = ?', [$id]);

        $byOwner = $row['owner_id'] === $auth->accountId;
        $this->tell(
            (string) $row[$byOwner ? 'contact_email' : 'owner_email'],
            'A trusted contact was removed',
            $byOwner
                ? "{$row['owner_name']} removed you as their trusted contact."
                : "{$row['contact_name']} is no longer your trusted contact. You may want to choose somebody else.",
        );
    }

    /** @return array<string, mixed> an EmergencyGrant */
    public function request(AuthContext $auth, string $id): array
    {
        $this->assertEnabled();
        $row = $this->received($auth, $id);
        $this->limiter->hit('emergency-request:account:' . $auth->accountId, 5, Grant::DAY);
        if ($row['requested_at'] !== null) {
            throw new ProblemException(409, 'conflict', 'Access is already requested');
        }

        // Mail first: a waiting period the owner never hears about protects nothing.
        try {
            $this->mailer->send(
                (string) $row['owner_email'],
                'Emergency access to your OwnPass vault was requested',
                "{$row['contact_name']} ({$row['contact_email']}) asked for access to your passwords. They get it in {$row['wait_days']} days.\n"
                . "If you are fine and do not want this, sign in and refuse the request.",
                link: $this->link('Refuse the request'),
            );
        } catch (\Throwable $e) {
            error_log('Emergency access request mail failed: ' . $e->getMessage());
            throw new ProblemException(503, 'mail_unavailable', 'The owner could not be mailed, try again later');
        }
        $this->db->executeStatement(
            'UPDATE emergency_grants SET requested_at = ?, notice_stage = 0, vault_read_at = NULL WHERE id = ? AND requested_at IS NULL',
            [Time::at(), $id],
        );

        return $this->json($this->row($auth, $id));
    }

    /**
     * The contact withdraws.
     *
     * @return array<string, mixed> an EmergencyGrant
     */
    public function cancel(AuthContext $auth, string $id): array
    {
        $row = $this->received($auth, $id);
        if ($this->reset($id)) {
            $this->tell((string) $row['owner_email'], 'The emergency access request was withdrawn', "{$row['contact_name']} withdrew their request for access to your passwords.");
        }

        return $this->json($this->row($auth, $id));
    }

    /**
     * The owner says no, or takes access back.
     *
     * @return array<string, mixed> an EmergencyGrant
     */
    public function refuse(AuthContext $auth, string $id): array
    {
        $row = $this->owned($auth, $id);
        if ($this->reset($id)) {
            $this->tell((string) $row['contact_email'], 'Your emergency access request was refused', "{$row['owner_name']} refused your request for access to their passwords.");
        }

        return $this->json($this->row($auth, $id));
    }

    /**
     * A page of the owner's own live records, with the vault key wrapped for the contact.
     *
     * @return array<string, mixed> an EmergencyVault
     */
    public function vault(AuthContext $auth, string $id, ?string $after, int $limit): array
    {
        $this->assertEnabled();
        $row = $this->received($auth, $id);
        if (Grant::status(self::nullable($row['requested_at']), (int) $row['wait_days'], time()) !== 'released') {
            throw new ProblemException(403, 'not_released', 'The waiting period is not over');
        }

        $records = $this->db->fetchAllAssociative(
            'SELECT id, revision, record_key, data, updated_at FROM records WHERE owner_id = ? AND deleted_at IS NULL AND id > ? ORDER BY id LIMIT ?',
            [$row['owner_id'], $after ?? '00000000-0000-0000-0000-000000000000', $limit + 1],
            [2 => ParameterType::INTEGER],
        );
        $more = count($records) > $limit;
        $records = array_slice($records, 0, $limit);

        $first = $this->db->executeStatement('UPDATE emergency_grants SET vault_read_at = ? WHERE id = ? AND vault_read_at IS NULL', [Time::at(), $id]);
        if ($first === 1) {
            $this->tell((string) $row['owner_email'], 'Your OwnPass vault was opened through emergency access', "{$row['contact_name']} has now read your passwords.");
        }

        return [
            'ownerId' => $row['owner_id'],
            'ownerPublicKey' => $row['owner_public_key'],
            'key' => $row['grant_key'],
            'records' => array_map(static fn (array $record): array => [
                'id' => $record['id'],
                'revision' => (int) $record['revision'],
                'key' => $record['record_key'],
                'data' => $record['data'],
                'updatedAt' => LoginService::time((string) $record['updated_at']),
            ], $records),
            'next' => $more ? (string) $records[count($records) - 1]['id'] : null,
        ];
    }

    private function reset(string $id): bool
    {
        return $this->db->executeStatement('UPDATE emergency_grants SET requested_at = NULL, notice_stage = 0, vault_read_at = NULL WHERE id = ? AND requested_at IS NOT NULL', [$id]) === 1;
    }

    private function assertEnabled(): void
    {
        if (!$this->enabled) {
            throw new ProblemException(403, 'emergency_access_disabled', 'Emergency access is turned off on this server');
        }
    }

    /**
     * A grant the account gave or received. Anything else does not exist for it.
     *
     * @return array<string, mixed>
     */
    private function row(AuthContext $auth, string $id): array
    {
        $row = $this->db->fetchAssociative(self::SELECT . ' WHERE g.id = ? AND (g.owner_id = ? OR g.contact_id = ?)', [$id, $auth->accountId, $auth->accountId]);

        return $row === false ? throw new ProblemException(404, 'not_found', 'Not found') : $row;
    }

    /** @return array<string, mixed> */
    private function owned(AuthContext $auth, string $id): array
    {
        $row = $this->row($auth, $id);

        return $row['owner_id'] === $auth->accountId ? $row : throw new ProblemException(404, 'not_found', 'Not found');
    }

    /** @return array<string, mixed> */
    private function received(AuthContext $auth, string $id): array
    {
        $row = $this->row($auth, $id);

        return $row['contact_id'] === $auth->accountId ? $row : throw new ProblemException(404, 'not_found', 'Not found');
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed> an EmergencyGrant
     */
    private function json(array $row): array
    {
        $requested = self::nullable($row['requested_at']);
        $available = Grant::availableAt($requested, (int) $row['wait_days']);
        $person = static fn (string $role): array => [
            'id' => $row[$role . '_id'],
            'name' => $row[$role . '_name'],
            'email' => $row[$role . '_email'],
            'publicKey' => $row[$role . '_public_key'],
        ];

        return [
            'id' => $row['id'],
            'owner' => $person('owner'),
            'contact' => $person('contact'),
            'waitDays' => (int) $row['wait_days'],
            'status' => Grant::status($requested, (int) $row['wait_days'], time()),
            'requestedAt' => $requested === null ? null : LoginService::time($requested),
            'availableAt' => $available === null ? null : LoginService::time(gmdate('Y-m-d H:i:s', $available)),
            'createdAt' => LoginService::time((string) $row['created_at']),
        ];
    }

    private static function nullable(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /** A notice that must not fail the action it tells about. */
    private function tell(string $to, string $subject, string $body): void
    {
        try {
            $this->mailer->send($to, $subject, $body, link: $this->link('Open OwnPass'));
        } catch (\Throwable $e) {
            error_log('Emergency access mail failed: ' . $e->getMessage());
        }
    }

    private function link(string $label): MailLink
    {
        return new MailLink($label, rtrim($this->publicUrl, '/') . '/#/emergency');
    }

    private function abort(): void
    {
        if ($this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
    }

    private const SELECT = 'SELECT g.id, g.owner_id, g.contact_id, g.wait_days, g.grant_key, g.requested_at, g.created_at,'
        . ' o.name AS owner_name, o.email AS owner_email, o.public_key AS owner_public_key,'
        . ' c.name AS contact_name, c.email AS contact_email, c.public_key AS contact_public_key'
        . ' FROM emergency_grants g JOIN accounts o ON o.id = g.owner_id JOIN accounts c ON c.id = g.contact_id';
}
