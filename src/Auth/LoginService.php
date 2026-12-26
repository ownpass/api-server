<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Doctrine\DBAL\Connection;
use OwnPass\Database\Text;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/** The login flow of openapi.yaml: credentials, then device, then second factor, then a session. */
final class LoginService
{
    private const ACCESS_SECONDS = 900;
    private const REFRESH_SECONDS = 2592000;
    private const PENDING_SECONDS = 600;

    public function __construct(private readonly Connection $db, private readonly RateLimiter $limiter)
    {
    }

    /** @return array<string, mixed> a LoginResult */
    public function login(string $email, string $authKey, string $clientId, ?string $deviceToken, string $remoteAddress): array
    {
        $this->limiter->hit('login:ip:' . $remoteAddress, 60, 900);
        $this->limiter->hit('login:email:' . strtolower($email), 10, 900);

        $account = $this->db->fetchAssociative('SELECT * FROM accounts WHERE email_key = ?', [Text::key($email)]);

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
            $row = $this->db->fetchAssociative('SELECT * FROM devices WHERE device_token_hash = ? AND account_id = ?', [Tokens::hash($deviceToken), $account['id']]);
            $device = is_array($row) ? $row : null;
        }

        if ($device === null || !$device['active']) {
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
        if ((bool) $account['mfa_enabled']) {
            return $this->pending($account, 'mfa_required', $clientId, $deviceId);
        }

        return $this->authenticated($account, $deviceId, $clientId);
    }

    /** @return array<string, mixed> */
    public function accountById(string $accountId): array
    {
        $account = $this->db->fetchAssociative('SELECT * FROM accounts WHERE id = ?', [$accountId]);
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
        $this->db->executeStatement('UPDATE accounts SET last_login_at = ? WHERE id = ?', [Time::at(), $account['id']]);
        $this->db->executeStatement('UPDATE devices SET last_seen_at = ? WHERE id = ?', [Time::at(), $deviceId]);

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
        $insert = 'INSERT INTO tokens (id, kind, token_hash, account_id, device_id, session_id, client_id, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
        $out = [];
        foreach ([['access', self::ACCESS_SECONDS], ['refresh', self::REFRESH_SECONDS]] as [$kind, $seconds]) {
            $token = Tokens::generate();
            $expiresAt = Time::at($seconds);
            $this->db->executeStatement($insert, [Tokens::uuid(), $kind, Tokens::hash($token), $accountId, $deviceId, $sessionId, $clientId, $expiresAt]);
            $out[$kind . 'Token'] = $token;
            $out[$kind . 'TokenExpiresAt'] = self::time((string) $expiresAt);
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
        $expiresAt = Time::at(self::PENDING_SECONDS);
        $this->db->executeStatement(
            'INSERT INTO tokens (id, kind, token_hash, account_id, device_id, session_id, step, client_id, expires_at)'
            . " VALUES (?, 'pending', ?, ?, ?, ?, ?, ?, ?)",
            [Tokens::uuid(), Tokens::hash($token), $account['id'], $deviceId, Tokens::uuid(), $step, $clientId, $expiresAt],
        );

        return ['status' => $step, 'pendingToken' => $token, 'pendingTokenExpiresAt' => self::time((string) $expiresAt)];
    }

    private function assertClientEnabled(string $clientId): void
    {
        if (!$this->db->fetchOne('SELECT enabled FROM clients WHERE id = ?', [$clientId])) {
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
            'mfaEnabled' => (bool) $account['mfa_enabled'],
            'websiteIcons' => (bool) $account['website_icons'],
            'publicKey' => $account['public_key'],
            'createdAt' => self::time((string) $account['created_at']),
        ];
    }

    public static function time(string $timestamp): string
    {
        return Time::read($timestamp)->format('Y-m-d\TH:i:s\Z');
    }

    private static function invalidCredentials(): ProblemException
    {
        return new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
    }
}
