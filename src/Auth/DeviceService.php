<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\ProblemException;
use Doctrine\DBAL\Connection;

/** Registering a device, and activating it with the code that was emailed. */
final class DeviceService
{
    private const CODE_SECONDS = 900;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly Connection $db,
        private readonly Mailer $mailer,
        private readonly LoginService $login,
        private readonly RateLimiter $limiter,
    ) {
    }

    /** @return array{device: array<string, mixed>, deviceToken: string} */
    public function register(AuthContext $auth, string $name, ?string $description, string $remoteAddress, string $userAgent): array
    {
        $this->limiter->hit('device:account:' . $auth->accountId, 10, 3600);
        if ($auth->kind === 'pending' && $auth->step !== 'device_required') {
            throw new ProblemException(401, 'unauthorized', 'Unauthorized', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        $clientId = $auth->clientId;
        if ($clientId === null) {
            throw new ProblemException(401, 'unauthorized', 'Unauthorized', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        $id = Tokens::uuid();
        $deviceToken = Tokens::generate();
        $code = $this->newCode();

        $this->db->beginTransaction();
        try {
            $this->db->executeStatement(
                'INSERT INTO devices (id, account_id, client_id, name, description, remote_address, user_agent,'
                . ' device_token_hash, activation_code_hash, activation_code_expires_at)'
                . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, now() + (? || ' seconds')::interval)",
                [
                    $id, $auth->accountId, $clientId, $name, $description, $remoteAddress, mb_substr($userAgent, 0, 255),
                    Tokens::hash($deviceToken), Tokens::hash($code), self::CODE_SECONDS,
                ],
            );
            if ($auth->kind === 'pending') {
                $this->db->executeStatement('UPDATE tokens SET device_id = ? WHERE id = ?', [$id, $auth->tokenId]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        $this->mailCode($auth->accountId, $code);

        return ['device' => $this->deviceJson($id, $auth->deviceId), 'deviceToken' => $deviceToken];
    }

    /**
     * Activates a device. With a pending token the login continues and a LoginResult is returned. With an access token
     * another device of the account is activated and null is returned.
     *
     * @return array<string, mixed>|null
     */
    public function activate(AuthContext $auth, string $deviceId, string $code): ?array
    {
        $this->limiter->hit('activate:device:' . $deviceId, 20, 3600);
        $device = $this->ownDevice($auth, $deviceId);

        $expired = $device['activation_code_hash'] === null
            || strtotime((string) $device['activation_code_expires_at']) < time()
            || (int) $device['activation_attempts'] >= self::MAX_ATTEMPTS;
        if ($expired) {
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }

        if (!hash_equals((string) $device['activation_code_hash'], Tokens::hash(trim($code)))) {
            $this->db->executeStatement('UPDATE devices SET activation_attempts = activation_attempts + 1 WHERE id = ?', [$deviceId]);
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }

        $this->db->executeStatement(
            'UPDATE devices SET active = true, activation_code_hash = NULL, activation_code_expires_at = NULL,'
            . ' activation_attempts = 0 WHERE id = ?',
            [$deviceId],
        );

        if ($auth->kind === 'access') {
            return null;
        }

        $this->db->executeStatement('DELETE FROM tokens WHERE id = ?', [$auth->tokenId]);

        return $this->login->afterDevice($this->login->accountById($auth->accountId), $deviceId, (string) $auth->clientId);
    }

    /** @return list<array<string, mixed>> the devices of the account, oldest first */
    public function list(AuthContext $auth): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM devices WHERE account_id = ? ORDER BY created_at, id', [$auth->accountId]) as $row) {
            $out[] = self::rowJson($row, $auth->deviceId);
        }

        return $out;
    }

    /** Forgets a device. Its tokens go with it, and it needs a new activation by email to log in again. */
    public function forget(AuthContext $auth, string $deviceId): void
    {
        $delete = $this->db->executeStatement('DELETE FROM devices WHERE id = ? AND account_id = ?', [$deviceId, $auth->accountId]);
        if ($delete !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
    }

    public function resendCode(AuthContext $auth, string $deviceId): void
    {
        $this->limiter->hit('device-code:account:' . $auth->accountId, 10, 3600);
        $this->ownDevice($auth, $deviceId);

        $code = $this->newCode();
        $this->db->executeStatement(
            "UPDATE devices SET activation_code_hash = ?, activation_code_expires_at = now() + (? || ' seconds')::interval,"
            . ' activation_attempts = 0 WHERE id = ?',
            [Tokens::hash($code), self::CODE_SECONDS, $deviceId],
        );

        $this->mailCode($auth->accountId, $code);
    }

    /** @return array<string, mixed> */
    private function ownDevice(AuthContext $auth, string $deviceId): array
    {
        if ($auth->kind === 'pending' && ($auth->step !== 'device_required' || $auth->deviceId !== $deviceId)) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        $device = $this->db->fetchAssociative('SELECT * FROM devices WHERE id = ? AND account_id = ?', [$deviceId, $auth->accountId]);
        if (!is_array($device)) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return $device;
    }

    /** @return array<string, mixed> */
    private function deviceJson(string $id, ?string $currentDeviceId): array
    {
        $d = $this->db->fetchAssociative('SELECT * FROM devices WHERE id = ?', [$id]);
        \assert(is_array($d));

        return self::rowJson($d, $currentDeviceId);
    }

    /**
     * @param array<string, mixed> $d a devices row
     * @return array<string, mixed>
     */
    private static function rowJson(array $d, ?string $currentDeviceId): array
    {
        $id = (string) $d['id'];
        $json = [
            'id' => $d['id'],
            'name' => $d['name'],
            'clientId' => $d['client_id'],
            'active' => $d['active'],
            'current' => $id === $currentDeviceId,
            'createdAt' => LoginService::time((string) $d['created_at']),
            'lastSeenAt' => $d['last_seen_at'] === null ? null : LoginService::time((string) $d['last_seen_at']),
        ];
        foreach (['description' => 'description', 'remoteAddress' => 'remote_address', 'userAgent' => 'user_agent'] as $key => $column) {
            if ($d[$column] !== null) {
                $json[$key] = $d[$column];
            }
        }

        return $json;
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function mailCode(string $accountId, string $code): void
    {
        $this->mailer->send(
            (string) $this->db->fetchOne('SELECT email FROM accounts WHERE id = ?', [$accountId]),
            'Your OwnPass activation code',
            "Your activation code is {$code}. It is valid for 15 minutes.",
            $code,
        );
    }
}
