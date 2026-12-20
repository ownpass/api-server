<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Doctrine\DBAL\Connection;
use OwnPass\Database\Locks;
use OwnPass\Database\Time;
use OwnPass\Http\ProblemException;

/** Refresh token rotation and logout. */
final class SessionService
{
    public function __construct(private readonly Connection $db, private readonly LoginService $login)
    {
    }

    /** @return array<string, string> a Session */
    public function refresh(string $refreshToken): array
    {
        $this->db->beginTransaction();
        try {
            $hash = Tokens::hash($refreshToken);
            Locks::token($this->db, $hash);
            $row = $this->db->fetchAssociative(
                "SELECT id, account_id, device_id, session_id, client_id, used_at, expires_at FROM tokens WHERE kind = 'refresh' AND token_hash = ?",
                [$hash],
            );

            if (!is_array($row)) {
                $this->db->commit();
                throw self::invalid();
            }
            if ($row['used_at'] !== null) {
                // A rotated token came back: it was copied. End the whole session family.
                $this->revokeSession((string) $row['session_id']);
                $this->db->commit();
                throw self::invalid();
            }
            if ((string) $row['expires_at'] <= Time::at()) {
                $this->db->commit();
                throw self::invalid();
            }

            if ($this->db->fetchOne(
                "SELECT 1 FROM accounts a JOIN devices d ON d.account_id = a.id"
                . " WHERE a.id = ? AND a.status = 'active' AND d.id = ? AND d.active",
                [$row['account_id'], $row['device_id']],
            ) === false) {
                $this->revokeSession((string) $row['session_id']);
                $this->db->commit();
                throw self::invalid();
            }

            $this->db->executeStatement('UPDATE tokens SET used_at = ? WHERE id = ?', [Time::at(), $row['id']]);
            $this->db->executeStatement("DELETE FROM tokens WHERE session_id = ? AND kind = 'access'", [$row['session_id']]);
            $session = $this->login->issueSession(
                (string) $row['account_id'],
                (string) $row['device_id'],
                (string) $row['client_id'],
                (string) $row['session_id'],
            );
            $this->db->commit();

            return $session;
        } catch (ProblemException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function revokeSession(string $sessionId): void
    {
        $this->db->executeStatement('DELETE FROM tokens WHERE session_id = ?', [$sessionId]);
    }

    private static function invalid(): ProblemException
    {
        return new ProblemException(401, 'invalid_credentials', 'Invalid credentials');
    }
}
