<?php

declare(strict_types=1);

namespace OwnPass\Account;

use OwnPass\Http\ProblemException;
use PDO;

final class PdoAccountRegistrar implements AccountRegistrar
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function register(RegisterData $data): array
    {
        $this->pdo->beginTransaction();
        try {
            // Serializes registrations, so two requests cannot both become the first administrator.
            $this->pdo->exec('SELECT pg_advisory_xact_lock(7001)');

            [$email, $name, $role] = $this->identity($data);

            $insert = $this->pdo->prepare(
                'INSERT INTO accounts (id, email, name, role, status, kdf, auth_verifier, protected_vault_key, public_key,'
                . ' encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)'
                . " VALUES (?, ?, ?, ?, 'active', ?::jsonb, ?, ?, ?, ?, ?, ?) RETURNING created_at",
            );
            try {
                $insert->execute([
                    $data->accountId, $email, $name, $role, json_encode($data->kdf, JSON_THROW_ON_ERROR),
                    password_hash($data->authKey, PASSWORD_ARGON2ID), $data->protectedVaultKey, $data->publicKey,
                    $data->encryptedPrivateKey, password_hash($data->recoveryAuthKey, PASSWORD_ARGON2ID),
                    $data->recoveryProtectedVaultKey,
                ]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23505') {
                    throw new ProblemException(409, 'already_exists', 'The account already exists');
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
            $count = $this->pdo->query('SELECT count(*) FROM accounts');
            \assert($count !== false);
            if ((int) $count->fetchColumn() > 0) {
                throw new ProblemException(403, 'registration_closed', 'Registration is by invitation only');
            }

            return [$data->email, $data->name, 'admin'];
        }

        $select = $this->pdo->prepare(
            'UPDATE invitations SET accepted_at = now()'
            . ' WHERE token_hash = ? AND accepted_at IS NULL AND expires_at > now() RETURNING email, name, role',
        );
        $select->execute([hash('sha256', $data->invitationToken)]);
        $invitation = $select->fetch(PDO::FETCH_ASSOC);
        if (!is_array($invitation)) {
            throw new ProblemException(403, 'registration_closed', 'The invitation is not valid');
        }

        return [(string) $invitation['email'], (string) $invitation['name'], (string) $invitation['role']];
    }
}
