<?php

declare(strict_types=1);

namespace OwnPass\Account;

use OwnPass\Http\ProblemException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class PdoAccountRegistrar implements AccountRegistrar
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function register(RegisterData $data): array
    {
        $this->db->beginTransaction();
        try {
            // Serializes registrations, so two requests cannot both become the first administrator.
            $this->db->executeQuery('SELECT pg_advisory_xact_lock(7001)');

            [$email, $name, $role] = $this->identity($data);

            $insert = 'INSERT INTO accounts (id, email, name, role, status, kdf, auth_verifier, protected_vault_key, public_key,'
                . ' encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)'
                . " VALUES (?, ?, ?, ?, 'active', ?::jsonb, ?, ?, ?, ?, ?, ?) RETURNING created_at";
            try {
                $createdAt = (string) $this->db->fetchOne($insert, [
                    $data->accountId, $email, $name, $role, json_encode($data->kdf, JSON_THROW_ON_ERROR),
                    password_hash($data->authKey, PASSWORD_ARGON2ID), $data->protectedVaultKey, $data->publicKey,
                    $data->encryptedPrivateKey, password_hash($data->recoveryAuthKey, PASSWORD_ARGON2ID),
                    $data->recoveryProtectedVaultKey,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new ProblemException(409, 'already_exists', 'The account already exists');
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return [
            'id' => $data->accountId,
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'status' => 'active',
            'mfaEnabled' => false,
            'publicKey' => $data->publicKey,
            'createdAt' => (new \DateTimeImmutable($createdAt))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /** @return array{string, string, string} email, name and role of the new account */
    private function identity(RegisterData $data): array
    {
        if ($data->invitationToken === null) {
            if ((int) $this->db->fetchOne('SELECT count(*) FROM accounts') > 0) {
                throw new ProblemException(403, 'registration_closed', 'Registration is by invitation only');
            }

            return [$data->email, $data->name, 'admin'];
        }

        $invitation = $this->db->fetchAssociative(
            'UPDATE invitations SET accepted_at = now()'
            . ' WHERE token_hash = ? AND accepted_at IS NULL AND expires_at > now() RETURNING email, name, role',
            [hash('sha256', $data->invitationToken)],
        );
        if (!is_array($invitation)) {
            throw new ProblemException(403, 'registration_closed', 'The invitation is not valid');
        }

        return [(string) $invitation['email'], (string) $invitation['name'], (string) $invitation['role']];
    }
}
