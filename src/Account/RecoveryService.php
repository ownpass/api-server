<?php

declare(strict_types=1);

namespace OwnPass\Account;

use OwnPass\Auth\Mailer;
use OwnPass\Auth\MfaService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Http\ProblemException;
use PDO;

/** Getting back into an account with the recovery key (crypto-spec 5.6). */
class RecoveryService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly RateLimiter $limiter,
        private readonly MfaService $mfa,
        private readonly Mailer $mailer,
    ) {
    }

    /**
     * Step one: a right proof returns the vault key wrapped for the recovery key. A wrong proof, an unknown email and
     * an inactive account all answer the same 401, after the same amount of work.
     *
     * @return array{accountId: string, recoveryProtectedVaultKey: string}
     */
    public function start(string $email, string $recoveryAuthKey, string $remoteAddress): array
    {
        $this->hit($email, $remoteAddress);

        $account = $this->find($email);
        if (!$this->proves($account, $recoveryAuthKey) || $account === null) {
            throw self::invalid();
        }

        return ['accountId' => (string) $account['id'], 'recoveryProtectedVaultKey' => (string) $account['recovery_protected_vault_key']];
    }

    /**
     * Step two: replaces kdf, authKey and protectedVaultKey, ends every session and tells the owner. The recovery key
     * itself stays valid, because the vault key it wraps did not change.
     *
     * @param array{version: int, algorithm: string, memoryKiB: int, iterations: int, parallelism: int, salt: string} $kdf
     */
    public function reset(
        string $email,
        string $recoveryAuthKey,
        ?string $mfaCode,
        array $kdf,
        string $authKey,
        string $protectedVaultKey,
        string $remoteAddress,
    ): void {
        $this->hit($email, $remoteAddress);

        $account = $this->find($email);
        if (!$this->proves($account, $recoveryAuthKey) || $account === null) {
            throw self::invalid();
        }
        $verifier = password_hash($authKey, PASSWORD_ARGON2ID);

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare('SELECT * FROM accounts WHERE id = ? FOR UPDATE');
            $statement->execute([$account['id']]);
            $locked = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($locked) || $locked['recovery_auth_verifier'] !== $account['recovery_auth_verifier']) {
                throw self::invalid();
            }
            if ($locked['mfa_enabled'] === true && ($mfaCode === null || !$this->mfa->accepts($locked, trim($mfaCode)))) {
                throw self::invalid();
            }

            $this->pdo->prepare('UPDATE accounts SET kdf = ?::jsonb, auth_verifier = ?, protected_vault_key = ? WHERE id = ?')
                ->execute([json_encode($kdf, JSON_THROW_ON_ERROR), $verifier, $protectedVaultKey, $account['id']]);
            $this->pdo->prepare('DELETE FROM tokens WHERE account_id = ?')->execute([$account['id']]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->mailer->send(
            (string) $account['email'],
            'Your OwnPass password was reset',
            "The password of your OwnPass account was just reset with your recovery key.\n"
            . "All sessions were signed out. If this was not you, your recovery key is no longer safe: sign in and replace it.",
        );
    }

    private function hit(string $email, string $remoteAddress): void
    {
        $this->limiter->hit('recovery:ip:' . $remoteAddress, 30, 900);
        $this->limiter->hit('recovery:email:' . strtolower($email), 5, 900);
    }

    /** @return array<string, mixed>|null */
    private function find(string $email): ?array
    {
        $statement = $this->pdo->prepare("SELECT * FROM accounts WHERE email = ? AND status = 'active'");
        $statement->execute([$email]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($account) ? $account : null;
    }

    /** @param array<string, mixed>|null $account */
    private function proves(?array $account, string $recoveryAuthKey): bool
    {
        if ($account === null) {
            // The same work as a real check, so an unknown address costs the same time.
            $dummy = password_hash($recoveryAuthKey, PASSWORD_ARGON2ID);
            unset($dummy);

            return false;
        }

        return password_verify($recoveryAuthKey, (string) $account['recovery_auth_verifier']);
    }

    private static function invalid(): ProblemException
    {
        return new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
    }
}
