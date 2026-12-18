<?php

declare(strict_types=1);

namespace OwnPass\Account;

interface AccountRegistrar
{
    /**
     * Creates the account. Throws a ProblemException: 403 registration_closed, 409 already_exists.
     *
     * @return array<string, mixed> the Account of the API
     */
    public function register(RegisterData $data): array;
}
