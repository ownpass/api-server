<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use OwnPass\Auth\AuthContext;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\ProblemException;
use PDO;
use Psr\Http\Message\ServerRequestInterface;

/** Signs a request in and checks that the account is an administrator right now (the role is read on every call). */
class AdminGuard
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly PDO $pdo)
    {
    }

    public function authenticate(ServerRequestInterface $request): AuthContext
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $statement = $this->pdo->prepare("SELECT 1 FROM accounts WHERE id = ? AND role = 'admin' AND status = 'active'");
        $statement->execute([$auth->accountId]);
        if ($statement->fetchColumn() === false) {
            throw new ProblemException(403, 'forbidden', 'Administrators only');
        }

        return $auth;
    }
}
