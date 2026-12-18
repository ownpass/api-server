<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\RateLimiter;

use OwnPass\Auth\RateLimiter;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RateLimiter::class)]
#[CoversMethod(RateLimiter::class, 'hit')]
final class HitTest extends DatabaseTestCase
{
    public function testAllowsUpToTheLimitThenAnswers429WithRetryAfter(): void
    {
        // Arrange
        $limiter = new RateLimiter($this->pdo);
        $limiter->hit('k', 2, 60);
        $limiter->hit('k', 2, 60);

        // Act
        try {
            $limiter->hit('k', 2, 60);
            self::fail('Expected a 429');
        } catch (ProblemException $e) {
            // Assert
            self::assertSame(429, $e->status);
            self::assertGreaterThanOrEqual(1, (int) $e->headers['Retry-After']);
            self::assertLessThanOrEqual(60, (int) $e->headers['Retry-After']);
        }
    }

    public function testKeysDoNotShareACounter(): void
    {
        // Arrange
        $limiter = new RateLimiter($this->pdo);
        $limiter->hit('a', 1, 60);

        // Act
        $limiter->hit('b', 1, 60);

        // Assert
        $this->addToAssertionCount(1);
    }
}
