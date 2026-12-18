<?php

declare(strict_types=1);

namespace OwnPass\Http;

/** An error that becomes an RFC 9457 problem response (see Router). */
final class ProblemException extends \RuntimeException
{
    /**
     * @param list<array{field: string, message: string}> $errors
     * @param array<non-empty-string, string> $headers extra response headers, such as Allow or Retry-After
     * @param array<string, mixed> $extra extra members of the problem body, such as conflictingIds
     */
    public function __construct(
        public readonly int $status,
        public readonly string $problemCode,
        public readonly string $title,
        public readonly array $errors = [],
        public readonly array $headers = [],
        public readonly array $extra = [],
    ) {
        parent::__construct($title);
    }
}
