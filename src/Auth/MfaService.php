<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Doctrine\DBAL\Connection;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/** TOTP as a second login factor: setting it up and turning it off, and finishing a login with a code. */
class MfaService
{
    private const BACKUP_CODES = 10;

    public function __construct(
        private readonly Connection $db,
        private readonly LoginService $login,
        private readonly RateLimiter $limiter,
        private readonly SecurityNotices $notices,
        private readonly string $issuer = 'OwnPass',
        private readonly ?SecretBox $box = null,
    ) {
    }

    /**
     * Takes the password: whoever only holds a session must not add their own authenticator and lock the owner out.
     *
     * @return array{secret: string, otpauthUri: string}
     */
    public function begin(AuthContext $auth, string $currentAuthKey): array
    {
        $this->limiter->hit('mfa-begin:account:' . $auth->accountId, 10, 900);
        if (!password_verify($currentAuthKey, (string) $this->login->accountById($auth->accountId)['auth_verifier'])) {
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }

        $account = $this->lockedAccount($auth->accountId);
        if ((bool) $account['mfa_enabled']) {
            $this->db->rollBack();
            throw new ProblemException(409, 'already_exists', 'A second factor is already on');
        }

        $secret = Totp::generateSecret();
        $this->db->executeStatement('UPDATE accounts SET totp_pending_secret = ? WHERE id = ?', [$this->box?->seal($secret) ?? $secret, $auth->accountId]);
        $this->db->commit();

        return ['secret' => $secret, 'otpauthUri' => Totp::uri($secret, (string) $account['email'], $this->issuer)];
    }

    /**
     * Turns the factor on when the code matches the pending secret.
     *
     * @return array{backupCodes: list<string>}
     */
    public function confirm(AuthContext $auth, string $code): array
    {
        $this->limiter->hit('mfa:account:' . $auth->accountId, 10, 900);

        $account = $this->lockedAccount($auth->accountId);
        $pending = $account['totp_pending_secret'];
        if ((bool) $account['mfa_enabled'] || $pending === null) {
            $this->db->rollBack();
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'code', 'message' => 'No setup in progress']]);
        }
        $step = Totp::verify($this->plain((string) $pending), $code, time(), null);
        if ($step === null) {
            $this->db->rollBack();
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'code', 'message' => 'The code is not right']]);
        }

        $codes = [];
        $this->db->executeStatement('DELETE FROM totp_backup_codes WHERE account_id = ?', [$auth->accountId]);
        for ($i = 0; $i < self::BACKUP_CODES; $i++) {
            $plain = substr(Totp::base32Encode(random_bytes(7)), 0, 10);
            $this->db->executeStatement('INSERT INTO totp_backup_codes (account_id, code_hash) VALUES (?, ?)', [$auth->accountId, Tokens::hash($plain)]);
            $codes[] = substr($plain, 0, 5) . '-' . substr($plain, 5);
        }
        $this->db->executeStatement(
            'UPDATE accounts SET totp_secret = totp_pending_secret, totp_pending_secret = NULL, mfa_enabled = true,'
            . ' totp_last_step = ? WHERE id = ?',
            [$step, $auth->accountId],
        );
        $this->db->commit();
        $this->notices->tell((string) $account['email'], 'Two-factor authentication was turned on', 'Logging in to your OwnPass account now takes a code from an authenticator app.');

        return ['backupCodes' => $codes];
    }

    /** Turns the factor off. The password has to be proven again. */
    public function disable(AuthContext $auth, string $currentAuthKey): void
    {
        $this->limiter->hit('mfa-disable:account:' . $auth->accountId, 10, 900);

        $account = $this->login->accountById($auth->accountId);
        if (!password_verify($currentAuthKey, (string) $account['auth_verifier'])) {
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }

        $this->db->beginTransaction();
        $this->db->executeStatement(
            'UPDATE accounts SET totp_secret = NULL, totp_pending_secret = NULL, mfa_enabled = false, totp_last_step = NULL WHERE id = ?',
            [$auth->accountId],
        );
        $this->db->executeStatement('DELETE FROM totp_backup_codes WHERE account_id = ?', [$auth->accountId]);
        $this->db->commit();
        $this->notices->tell((string) $account['email'], 'Two-factor authentication was turned off', 'Logging in to your OwnPass account no longer takes a code from an authenticator app.');
    }

    /**
     * Finishes a login that returned mfa_required. A wrong code is always the same 401.
     *
     * @return array<string, mixed> a LoginResult
     */
    public function verifyLogin(AuthContext $auth, string $code, string $remoteAddress): array
    {
        if ($auth->kind !== 'pending' || $auth->step !== 'mfa_required' || $auth->deviceId === null) {
            throw new ProblemException(401, 'unauthorized', 'Unauthorized', headers: ['WWW-Authenticate' => 'Bearer']);
        }
        $this->limiter->hit('mfa:ip:' . $remoteAddress, 60, 900);
        $this->limiter->hit('mfa:account:' . $auth->accountId, 10, 900);

        $account = $this->lockedAccount($auth->accountId);
        $accepted = $this->accepts($account, trim($code));
        if (!$accepted) {
            $this->db->rollBack();
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }
        $this->db->executeStatement('DELETE FROM tokens WHERE id = ?', [$auth->tokenId]);
        $this->db->commit();

        return $this->login->authenticated($account, $auth->deviceId, (string) $auth->clientId);
    }

    /**
     * Checks a TOTP code or a backup code and records its use. Runs inside the open transaction.
     *
     * @param array<string, mixed> $account
     */
    public function accepts(array $account, string $code): bool
    {
        if (preg_match('/^[0-9]{6}$/', $code) === 1) {
            if (!is_string($account['totp_secret'])) {
                return false;
            }
            $last = $account['totp_last_step'] === null ? null : (int) $account['totp_last_step'];
            $step = Totp::verify($this->plain($account['totp_secret']), $code, time(), $last);
            if ($step === null) {
                return false;
            }
            $this->db->executeStatement('UPDATE accounts SET totp_last_step = ? WHERE id = ?', [$step, $account['id']]);

            return true;
        }

        $plain = strtoupper(str_replace(['-', ' '], '', $code));
        $used = $this->db->executeStatement('UPDATE totp_backup_codes SET used_at = ? WHERE account_id = ? AND code_hash = ? AND used_at IS NULL', [Time::at(), $account['id'], Tokens::hash($plain)]);
        return $used === 1;
    }

    private function plain(string $stored): string
    {
        return $this->box?->open($stored) ?? $stored;
    }

    /**
     * Opens a transaction and locks the account row, so two requests cannot both use one code.
     *
     * @return array<string, mixed>
     */
    private function lockedAccount(string $accountId): array
    {
        $this->db->beginTransaction();
        Locks::account($this->db, $accountId);
        $account = $this->db->fetchAssociative('SELECT * FROM accounts WHERE id = ?', [$accountId]);
        if (!is_array($account)) {
            $this->db->rollBack();
            throw new ProblemException(401, 'unauthorized', 'Unauthorized', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        return $account;
    }
}
