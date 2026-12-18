<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\ProblemException;
use PDO;

/** Fixed window counters in the database. Throws 429 with Retry-After once a key is over its limit. */
class RateLimiter
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function hit(string $key, int $max, int $windowSeconds): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO rate_limits (key, window_start, hits)'
            . ' VALUES (?, to_timestamp(floor(extract(epoch FROM now()) / ?) * ?), 1)'
            . ' ON CONFLICT (key, window_start) DO UPDATE SET hits = rate_limits.hits + 1'
            . ' RETURNING hits, extract(epoch FROM window_start) + ? - extract(epoch FROM now())',
        );
        $statement->execute([hash('sha256', $key), $windowSeconds, $windowSeconds, $windowSeconds]);
        $row = $statement->fetch(PDO::FETCH_NUM);
        \assert(is_array($row));

        if ((int) $row[0] > $max) {
            throw new ProblemException(
                429,
                'rate_limited',
                'Too many requests',
                headers: ['Retry-After' => (string) max(1, (int) ceil((float) $row[1]))],
            );
        }
    }

    /** Forgets old windows. Call now and then. */
    public function purge(): void
    {
        $this->pdo->exec("DELETE FROM rate_limits WHERE window_start < now() - interval '1 day'");
    }
}
