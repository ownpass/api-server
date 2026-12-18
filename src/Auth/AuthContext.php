<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/** Who a bearer token belongs to. */
final class AuthContext
{
    public function __construct(
        public readonly string $kind,
        public readonly string $tokenId,
        public readonly string $accountId,
        public readonly ?string $deviceId,
        public readonly string $sessionId,
        public readonly ?string $step,
        public readonly ?string $clientId,
    ) {
    }
}
