<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/**
 * Encrypts values the server has to read back, such as TOTP secrets, under a key derived from SERVER_SECRET. A database
 * dump alone then does not hand out second factor secrets. A value without the `enc1:` prefix is plaintext from before
 * encryption was on, and is read as it is.
 */
final class SecretBox
{
    private const PREFIX = 'enc1:';

    private readonly string $key;

    public function __construct(string $serverSecret)
    {
        $this->key = hash_hkdf('sha256', $serverSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'ownpass/server/secret-box');
    }

    public function seal(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . rtrim(strtr(base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key)), '+/', '-_'), '=');
    }

    public function open(string $stored): string
    {
        if (!str_starts_with($stored, self::PREFIX)) {
            return $stored;
        }
        $raw = base64_decode(strtr(substr($stored, strlen(self::PREFIX)), '-_', '+/'), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('The stored secret is damaged');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($plain === false) {
            throw new \RuntimeException('The stored secret cannot be opened: has SERVER_SECRET changed?');
        }

        return $plain;
    }
}
