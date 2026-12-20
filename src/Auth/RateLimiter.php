<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OwnPass\Http\ProblemException;

/** Fixed window counters in the database. Throws 429 with Retry-After once a key is over its limit. */
class RateLimiter
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function hit(string $key, int $max, int $windowSeconds): void
    {
        $now = time();
        $window = $now - $now % $windowSeconds;
        $hits = $this->count(hash('sha256', $key), $window);

        if ($hits > $max) {
            throw new ProblemException(
                429,
                'rate_limited',
                'Too many requests',
                headers: ['Retry-After' => (string) max(1, $window + $windowSeconds - $now)],
            );
        }
    }

    /** Adds one to the counter of a window and returns it. The update locks the row, so no hit gets lost. */
    private function count(string $bucket, int $window, bool $retry = true): int
    {
        try {
            return $this->db->transactional(function () use ($bucket, $window): int {
                $where = ' WHERE bucket = ? AND window_start = ?';
                if ((int) $this->db->executeStatement('UPDATE rate_limits SET hits = hits + 1' . $where, [$bucket, $window]) === 0) {
                    $this->db->executeStatement('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)', [$bucket, $window]);
                }

                return (int) $this->db->fetchOne('SELECT hits FROM rate_limits' . $where, [$bucket, $window]);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Another request made the window just now: count again, on its row.
            if (!$retry) {
                throw $e;
            }

            return $this->count($bucket, $window, false);
        }
    }

    /** Forgets old windows. Call now and then. */
    public function purge(): void
    {
        $this->db->executeStatement('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);
    }
}
