<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Auth\AuthContext;
use OwnPass\Auth\DeviceService;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\MfaService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\Totp;
use OwnPass\Http\ProblemException;

/** An account with one active device, a signed in session, and the services around the second factor. */
abstract class SessionTestCase extends DatabaseTestCase
{
    protected MfaService $mfa;
    protected LoginService $login;
    protected AuthContext $access;
    protected string $deviceToken;
    protected string $accessToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAccount();
        $limiter = new RateLimiter($this->db);
        $this->login = new LoginService($this->db, $limiter);
        $this->mfa = new MfaService($this->db, $this->login, $limiter, new SecurityNotices($this->recordingMailer()));
        $devices = new DeviceService($this->db, $this->recordingMailer(), $this->login, $limiter);

        $pending = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1');
        $registered = $devices->register($this->authenticate($pending['pendingToken'], 'pending'), 'Laptop', null, '10.0.0.1', 'test');
        $this->deviceToken = $registered['deviceToken'];
        $session = $devices->activate($this->authenticate($pending['pendingToken'], 'pending'), $registered['device']['id'], $this->lastCode());
        \assert(is_array($session));
        $this->accessToken = $session['session']['accessToken'];
        $this->access = $this->authenticate($this->accessToken, 'access');
    }

    /** @return array{secret: string, backupCodes: list<string>} */
    protected function enableMfa(): array
    {
        $begin = $this->mfa->begin($this->access, self::AUTH_KEY);
        $confirmed = $this->mfa->confirm($this->access, Totp::code($begin['secret'], intdiv(time(), Totp::PERIOD)));

        return ['secret' => $begin['secret'], 'backupCodes' => $confirmed['backupCodes']];
    }

    /** A login of the signed in device on an account with a second factor: the pending token it returns. */
    protected function pendingMfa(): AuthContext
    {
        $result = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1');
        self::assertSame('mfa_required', $result['status']);

        return $this->authenticate($result['pendingToken'], 'pending');
    }

    /** The code of the next time step: valid through the drift window and newer than the one confirm used. */
    protected function nextCode(string $secret): string
    {
        return Totp::code($secret, intdiv(time(), Totp::PERIOD) + 1);
    }

    protected const FOREIGN_ACCOUNT = '0193a7c0-0000-7000-8000-00000000a0a0';

    /** A second account, bob@example.com, made directly in the database (registration needs an invitation). */
    protected function foreignAccount(): string
    {
        $accountId = self::FOREIGN_ACCOUNT;
        $this->db->executeStatement(
            'INSERT INTO accounts (id, name, name_key, email, email_key, role, status, kdf, auth_verifier, protected_vault_key, public_key,'
            . " encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)"
            . " SELECT ?, 'Bob', 'bob', 'bob@example.com', 'bob@example.com', 'user', status, kdf, auth_verifier, protected_vault_key, public_key,"
            . ' encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key FROM accounts LIMIT 1',
            [$accountId],
        );

        return $accountId;
    }

    /** A valid looking EncString made of one repeated character. */
    protected static function enc(string $char): string
    {
        return '1.' . str_repeat($char, 16) . '.' . str_repeat($char, 22);
    }

    /** The context of a signed in session of another account, without going through the login. */
    protected function asAccount(string $accountId): AuthContext
    {
        return new AuthContext('access', 'token-of-' . $accountId, $accountId, null, 'session-of-' . $accountId, null, 'control-panel');
    }

    /** A device of another account, which the signed in account must never see or touch. Returns its id. */
    protected function foreignDevice(): string
    {
        $accountId = $this->foreignAccount();
        $deviceId = '0193a7c0-0000-7000-8000-00000000b0b0';
        $this->db->executeStatement(
            "INSERT INTO devices (id, account_id, client_id, name, device_token_hash, active) VALUES (?, ?, 'control-panel', 'Bob', 'x', true)",
            [$deviceId, $accountId],
        );

        return $deviceId;
    }

    /** @return array<string, mixed> */
    protected function row(string $sql): array
    {
        return $this->db->fetchAssociative($sql) ?: [];
    }

    protected function scalar(string $sql): mixed
    {
        return $this->db->fetchOne($sql);
    }

    /** @return list<string> */
    protected function hashes(): array
    {
        return array_map('strval', $this->db->fetchFirstColumn('SELECT code_hash FROM totp_backup_codes'));
    }

    protected function problemOf(callable $call): ProblemException
    {
        try {
            $call();
        } catch (ProblemException $e) {
            return $e;
        }
        self::fail('A ProblemException was expected');
    }
}
