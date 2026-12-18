<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\ProblemException;
use PDO;
use Psr\Http\Message\ServerRequestInterface;

final class TokenAuthenticator
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param list<string> $kinds the token kinds this endpoint accepts: access and/or pending */
    public function authenticate(ServerRequestInterface $request, array $kinds): AuthContext
    {
        if (preg_match('/^Bearer ([A-Za-z0-9_-]{32,256})$/', $request->getHeaderLine('Authorization'), $m) !== 1) {
            throw self::unauthorized();
        }

        $statement = $this->pdo->prepare(
            'SELECT t.id, t.kind, t.account_id, t.device_id, t.session_id, t.step, t.client_id'
            . ' FROM tokens t JOIN accounts a ON a.id = t.account_id'
            . " WHERE t.token_hash = ? AND t.expires_at > now() AND t.used_at IS NULL AND a.status = 'active'",
        );
        $statement->execute([Tokens::hash($m[1])]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !in_array($row['kind'], $kinds, true)) {
            throw self::unauthorized();
        }

        return new AuthContext(
            (string) $row['kind'],
            (string) $row['id'],
            (string) $row['account_id'],
            $row['device_id'] === null ? null : (string) $row['device_id'],
            (string) $row['session_id'],
            $row['step'] === null ? null : (string) $row['step'],
            $row['client_id'] === null ? null : (string) $row['client_id'],
        );
    }

    private static function unauthorized(): ProblemException
    {
        return new ProblemException(401, 'unauthorized', 'Unauthorized', headers: ['WWW-Authenticate' => 'Bearer']);
    }
}
