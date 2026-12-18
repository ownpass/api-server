<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\ProblemException;
use PDO;

/** TOTP as a second login factor: setting it up and turning it off, and finishing a login with a code. */
class MfaService
{
    private const BACKUP_CODES = 10;

    public function __construct(
        private readonly PDO $pdo,
        private readonly LoginService $login,
        private readonly RateLimiter $limiter,
        private readonly string $issuer = 'OwnPass',
        private readonly ?SecretBox $box = null,
    ) {
    }

    /** @return array{secret: string, otpauthUri: string} */
    public function begin(AuthContext $auth): array
    {
        $account = $this->lockedAccount($auth->accountId);
        if ($account['mfa_enabled'] === true) {
            throw new ProblemException(409, 'already_exists', 'A second factor is already on');
        }

        $secret = Totp::generateSecret();
        $this->pdo->prepare('UPDATE accounts SET totp_pending_secret = ? WHERE id = ?')->execute([$this->box?->seal($secret) ?? $secret, $auth->accountId]);
        $this->pdo->commit();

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
        if ($account['mfa_enabled'] === true || $pending === null) {
            $this->pdo->rollBack();
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'code', 'message' => 'No setup in progress']]);
        }
        $step = Totp::verify($this->plain((string) $pending), $code, time(), null);
        if ($step === null) {
            $this->pdo->rollBack();
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'code', 'message' => 'The code is not right']]);
        }

        $codes = [];
        $insert = $this->pdo->prepare('INSERT INTO totp_backup_codes (account_id, code_hash) VALUES (?, ?)');
        $this->pdo->prepare('DELETE FROM totp_backup_codes WHERE account_id = ?')->execute([$auth->accountId]);
        for ($i = 0; $i < self::BACKUP_CODES; $i++) {
            $plain = substr(Totp::base32Encode(random_bytes(7)), 0, 10);
            $insert->execute([$auth->accountId, Tokens::hash($plain)]);
            $codes[] = substr($plain, 0, 5) . '-' . substr($plain, 5);
        }
        $this->pdo->prepare(
            'UPDATE accounts SET totp_secret = totp_pending_secret, totp_pending_secret = NULL, mfa_enabled = true,'
            . ' totp_last_step = ? WHERE id = ?',
        )->execute([$step, $auth->accountId]);
        $this->pdo->commit();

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

        $this->pdo->beginTransaction();
        $this->pdo->prepare(
            'UPDATE accounts SET totp_secret = NULL, totp_pending_secret = NULL, mfa_enabled = false, totp_last_step = NULL WHERE id = ?',
        )->execute([$auth->accountId]);
        $this->pdo->prepare('DELETE FROM totp_backup_codes WHERE account_id = ?')->execute([$auth->accountId]);
        $this->pdo->commit();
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
            $this->pdo->rollBack();
            throw new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
        }
        $this->pdo->prepare('DELETE FROM tokens WHERE id = ?')->execute([$auth->tokenId]);
        $this->pdo->commit();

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
            $this->pdo->prepare('UPDATE accounts SET totp_last_step = ? WHERE id = ?')->execute([$step, $account['id']]);

            return true;
        }

        $plain = strtoupper(str_replace(['-', ' '], '', $code));
        $used = $this->pdo->prepare('UPDATE totp_backup_codes SET used_at = now() WHERE account_id = ? AND code_hash = ? AND used_at IS NULL');
        $used->execute([$account['id'], Tokens::hash($plain)]);

        return $used->rowCount() === 1;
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
        $this->pdo->beginTransaction();
        $statement = $this->pdo->prepare('SELECT * FROM accounts WHERE id = ? FOR UPDATE');
        $statement->execute([$accountId]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($account)) {
            $this->pdo->rollBack();
            throw new ProblemException(401, 'unauthorized', 'Unauthorized', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        return $account;
    }
}
