<?php

declare(strict_types=1);

namespace OwnPass\Account;

/** A validated registration request (crypto-spec 5.2, step 10). */
final class RegisterData
{
    /** @param array{version: int, algorithm: string, memoryKiB: int, iterations: int, parallelism: int, salt: string} $kdf */
    public function __construct(
        public readonly ?string $invitationToken,
        public readonly string $accountId,
        public readonly string $email,
        public readonly string $name,
        public readonly array $kdf,
        public readonly string $authKey,
        public readonly string $protectedVaultKey,
        public readonly string $publicKey,
        public readonly string $encryptedPrivateKey,
        public readonly string $recoveryAuthKey,
        public readonly string $recoveryProtectedVaultKey,
    ) {
    }
}
