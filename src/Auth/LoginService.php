<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\ProblemException;
use PDO;

/** The login flow of openapi.yaml: credentials, then device, then second factor, then a session. */
final class LoginService
{
    private const ACCESS_SECONDS = 900;
    private const REFRESH_SECONDS = 2592000;
    private const PENDING_SECONDS = 600;

    public function __construct(private readonly PDO $pdo, private readonly RateLimiter $limiter)
    {
    }

    /** @return array<string, mixed> a LoginResult */
    public function login(string $email, string $authKey, string $clientId, ?string $deviceToken, string $remoteAddress): array
    {
        $this->limiter->hit('login:ip:' . $remoteAddress, 60, 900);
        $this->limiter->hit('login:email:' . strtolower($email), 10, 900);

        $statement = $this->pdo->prepare('SELECT * FROM accounts WHERE email = ?');
        $statement->execute([$email]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($account)) {
            // Same work as a real check, so an unknown address costs the same time.
            $dummy = password_hash($authKey, PASSWORD_ARGON2ID);
            unset($dummy);
            throw self::invalidCredentials();
        }
        if (!password_verify($authKey, (string) $account['auth_verifier'])) {
            throw self::invalidCredentials();
        }
        if ($account['status'] !== 'active') {
            throw new ProblemException(403, 'account_inactive', 'The account is not active');
        }
        $this->assertClientEnabled($clientId);

        $device = null;
        if ($deviceToken !== null) {
            $found = $this->pdo->prepare('SELECT * FROM devices WHERE device_token_hash = ? AND account_id = ?');
            $found->execute([Tokens::hash($deviceToken), $account['id']]);
            $row = $found->fetch(PDO::FETCH_ASSOC);
            $device = is_array($row) ? $row : null;
        }

        if ($device === null || $device['active'] !== true) {
            return $this->pending($account, 'device_required', $clientId, $device === null ? null : (string) $device['id']);
        }

        return $this->afterDevice($account, (string) $device['id'], $clientId);
    }

    /**
     * The step after a device is known and active: a second factor when the account has one, else a session.
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    public function afterDevice(array $account, string $deviceId, string $clientId): array
    {
        if ($account['mfa_enabled'] === true) {
            return $this->pending($account, 'mfa_required', $clientId, $deviceId);
        }

        return $this->authenticated($account, $deviceId, $clientId);
    }

    /** @return array<string, mixed> */
    public function accountById(string $accountId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM accounts WHERE id = ?');
        $statement->execute([$accountId]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($account)) {
            throw self::invalidCredentials();
        }

        return $account;
    }

    /**
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    public function authenticated(array $account, string $deviceId, string $clientId): array
    {
        $this->pdo->prepare('UPDATE accounts SET last_login_at = now() WHERE id = ?')->execute([$account['id']]);
        $this->pdo->prepare('UPDATE devices SET last_seen_at = now() WHERE id = ?')->execute([$deviceId]);

        return [
            'status' => 'authenticated',
            'session' => $this->issueSession((string) $account['id'], $deviceId, $clientId, Tokens::uuid()),
            'account' => self::accountJson($account),
            'keys' => [
                'accountId' => $account['id'],
                'kdf' => PreloginHandler::ordered(json_decode((string) $account['kdf'], true, flags: JSON_THROW_ON_ERROR)),
                'protectedVaultKey' => $account['protected_vault_key'],
                'publicKey' => $account['public_key'],
                'encryptedPrivateKey' => $account['encrypted_private_key'],
            ],
        ];
    }

    /**
     * Creates an access and a refresh token of one session family.
     *
     * @return array<string, string>
     */
    public function issueSession(string $accountId, string $deviceId, string $clientId, string $sessionId): array
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO tokens (id, kind, token_hash, account_id, device_id, session_id, client_id, expires_at)'
            . " VALUES (?, ?, ?, ?, ?, ?, ?, now() + (? || ' seconds')::interval) RETURNING expires_at",
        );
        $out = [];
        foreach ([['access', self::ACCESS_SECONDS], ['refresh', self::REFRESH_SECONDS]] as [$kind, $seconds]) {
            $token = Tokens::generate();
            $insert->execute([Tokens::uuid(), $kind, Tokens::hash($token), $accountId, $deviceId, $sessionId, $clientId, $seconds]);
            $out[$kind . 'Token'] = $token;
            $out[$kind . 'TokenExpiresAt'] = self::time((string) $insert->fetchColumn());
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    private function pending(array $account, string $step, string $clientId, ?string $deviceId): array
    {
        $token = Tokens::generate();
        $insert = $this->pdo->prepare(
            "INSERT INTO tokens (id, kind, token_hash, account_id, device_id, session_id, step, client_id, expires_at)"
            . " VALUES (?, 'pending', ?, ?, ?, ?, ?, ?, now() + (? || ' seconds')::interval) RETURNING expires_at",
        );
        $insert->execute([Tokens::uuid(), Tokens::hash($token), $account['id'], $deviceId, Tokens::uuid(), $step, $clientId, self::PENDING_SECONDS]);

        return ['status' => $step, 'pendingToken' => $token, 'pendingTokenExpiresAt' => self::time((string) $insert->fetchColumn())];
    }

    private function assertClientEnabled(string $clientId): void
    {
        $statement = $this->pdo->prepare('SELECT enabled FROM clients WHERE id = ?');
        $statement->execute([$clientId]);
        if (!$statement->fetchColumn()) {
            throw new ProblemException(403, 'client_disabled', 'The client is not enabled');
        }
    }

    /**
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    public static function accountJson(array $account): array
    {
        return [
            'id' => $account['id'],
            'name' => $account['name'],
            'email' => $account['email'],
            'role' => $account['role'],
            'status' => $account['status'],
            'mfaEnabled' => $account['mfa_enabled'],
            'publicKey' => $account['public_key'],
            'createdAt' => self::time((string) $account['created_at']),
        ];
    }

    public static function time(string $timestamp): string
    {
        return (new \DateTimeImmutable($timestamp))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private static function invalidCredentials(): ProblemException
    {
        return new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
    }
}
