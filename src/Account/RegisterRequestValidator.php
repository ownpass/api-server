<?php

declare(strict_types=1);

namespace OwnPass\Account;

use OwnPass\Crypto\KeyMaterial;

/** Checks the shape of every field of POST /v1/auth/register and the KDF ranges of crypto-spec 5.1. */
final class RegisterRequestValidator
{
    private const FIELDS = [
        'invitationToken', 'accountId', 'email', 'name', 'kdf', 'authKey', 'protectedVaultKey', 'publicKey',
        'encryptedPrivateKey', 'recoveryAuthKey', 'recoveryProtectedVaultKey',
    ];

    /** @param array<string, mixed> $body */
    public function validate(array $body): RegisterData
    {
        $errors = [];
        foreach (array_diff(array_keys($body), self::FIELDS) as $unknown) {
            $errors[] = ['field' => (string) $unknown, 'message' => 'Unknown field'];
        }

        $token = $body['invitationToken'] ?? null;
        if ($token !== null && !(is_string($token) && strlen($token) >= 32 && strlen($token) <= 256)) {
            $errors[] = ['field' => 'invitationToken', 'message' => 'Must be a string of 32 to 256 characters'];
        }

        $accountId = $this->string($body, 'accountId', $errors);
        if ($accountId !== null && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $accountId)) {
            $errors[] = ['field' => 'accountId', 'message' => 'Must be a lowercase UUID'];
        }

        $email = $this->string($body, 'email', $errors);
        if ($email !== null && (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors[] = ['field' => 'email', 'message' => 'Must be an email address'];
        }

        $name = $this->string($body, 'name', $errors);
        if ($name !== null && (mb_strlen($name) < 1 || mb_strlen($name) > 100)) {
            $errors[] = ['field' => 'name', 'message' => 'Must be 1 to 100 characters'];
        }

        $kdf = KeyMaterial::kdf($body['kdf'] ?? null, $errors);
        $keys = [];
        foreach (['authKey', 'publicKey', 'recoveryAuthKey'] as $field) {
            $value = $this->string($body, $field, $errors);
            if ($value !== null && !preg_match('/^[A-Za-z0-9_-]{43}$/', $value)) {
                $errors[] = ['field' => $field, 'message' => '32 bytes as base64url without padding'];
            }
            $keys[$field] = $value;
        }

        $enc = [];
        foreach (['protectedVaultKey', 'encryptedPrivateKey', 'recoveryProtectedVaultKey'] as $field) {
            $value = $this->string($body, $field, $errors);
            if ($value !== null) {
                KeyMaterial::encString($field, $value, $errors);
            }
            $enc[$field] = $value;
        }

        if ($errors !== []) {
            throw KeyMaterial::problem($errors);
        }

        \assert($accountId !== null && $email !== null && $name !== null && $kdf !== null);

        return new RegisterData(
            $token,
            $accountId,
            $email,
            $name,
            $kdf,
            (string) $keys['authKey'],
            (string) $enc['protectedVaultKey'],
            (string) $keys['publicKey'],
            (string) $enc['encryptedPrivateKey'],
            (string) $keys['recoveryAuthKey'],
            (string) $enc['recoveryProtectedVaultKey'],
        );
    }

    /**
     * @param array<string, mixed> $body
     * @param list<array{field: string, message: string}> $errors
     */
    private function string(array $body, string $field, array &$errors): ?string
    {
        $value = $body[$field] ?? null;
        if (!is_string($value)) {
            $errors[] = ['field' => $field, 'message' => 'Required, and must be a string'];

            return null;
        }

        return $value;
    }
}
