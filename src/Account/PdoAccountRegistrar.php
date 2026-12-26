<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OwnPass\Database\Locks;
use OwnPass\Database\Text;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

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
            Locks::named($this->db, 'registration');

            [$email, $name, $role] = $this->identity($data);

            $insert = 'INSERT INTO accounts (id, email, email_key, name, name_key, role, status, kdf, auth_verifier, protected_vault_key,'
                . ' public_key, encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key, created_at)'
                . " VALUES (?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?, ?, ?, ?)";
            $createdAt = Time::at();
            try {
                $this->db->executeStatement($insert, [
                    $data->accountId, $email, Text::key($email), $name, Text::key($name), $role, json_encode($data->kdf, JSON_THROW_ON_ERROR),
                    password_hash($data->authKey, PASSWORD_ARGON2ID), $data->protectedVaultKey, $data->publicKey,
                    $data->encryptedPrivateKey, password_hash($data->recoveryAuthKey, PASSWORD_ARGON2ID),
                    $data->recoveryProtectedVaultKey, $createdAt,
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
            'websiteIcons' => true,
            'publicKey' => $data->publicKey,
            'createdAt' => Time::read($createdAt)->format('Y-m-d\TH:i:s\Z'),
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

        // Under the registration lock, so nobody else can accept it between the two statements.
        $now = Time::at();
        $hash = hash('sha256', $data->invitationToken);
        $invitation = $this->db->fetchAssociative(
            'SELECT email, name, role FROM invitations WHERE token_hash = ? AND accepted_at IS NULL AND expires_at > ?',
            [$hash, $now],
        );
        if (!is_array($invitation)) {
            throw new ProblemException(403, 'registration_closed', 'The invitation is not valid');
        }

        $this->db->executeStatement('UPDATE invitations SET accepted_at = ?, open_email_key = NULL WHERE token_hash = ?', [$now, $hash]);

        return [(string) $invitation['email'], (string) $invitation['name'], (string) $invitation['role']];
    }
}
