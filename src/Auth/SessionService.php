<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\ProblemException;
use PDO;

/** Refresh token rotation and logout. */
final class SessionService
{
    public function __construct(private readonly PDO $pdo, private readonly LoginService $login)
    {
    }

    /** @return array<string, string> a Session */
    public function refresh(string $refreshToken): array
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                "SELECT t.id, t.account_id, t.device_id, t.session_id, t.client_id, t.used_at, t.expires_at > now() AS live"
                . " FROM tokens t WHERE t.kind = 'refresh' AND t.token_hash = ? FOR UPDATE",
            );
            $statement->execute([Tokens::hash($refreshToken)]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                $this->pdo->commit();
                throw self::invalid();
            }
            if ($row['used_at'] !== null) {
                // A rotated token came back: it was copied. End the whole session family.
                $this->revokeSession((string) $row['session_id']);
                $this->pdo->commit();
                throw self::invalid();
            }
            if ($row['live'] !== true) {
                $this->pdo->commit();
                throw self::invalid();
            }

            $check = $this->pdo->prepare(
                "SELECT 1 FROM accounts a JOIN devices d ON d.account_id = a.id"
                . " WHERE a.id = ? AND a.status = 'active' AND d.id = ? AND d.active",
            );
            $check->execute([$row['account_id'], $row['device_id']]);
            if ($check->fetchColumn() === false) {
                $this->revokeSession((string) $row['session_id']);
                $this->pdo->commit();
                throw self::invalid();
            }

            $this->pdo->prepare('UPDATE tokens SET used_at = now() WHERE id = ?')->execute([$row['id']]);
            $this->pdo->prepare("DELETE FROM tokens WHERE session_id = ? AND kind = 'access'")->execute([$row['session_id']]);
            $session = $this->login->issueSession(
                (string) $row['account_id'],
                (string) $row['device_id'],
                (string) $row['client_id'],
                (string) $row['session_id'],
            );
            $this->pdo->commit();

            return $session;
        } catch (ProblemException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function revokeSession(string $sessionId): void
    {
        $this->pdo->prepare('DELETE FROM tokens WHERE session_id = ?')->execute([$sessionId]);
    }

    private static function invalid(): ProblemException
    {
        return new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
    }
}
