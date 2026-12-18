<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\MfaService;

use OwnPass\Auth\MfaService;
use OwnPass\Auth\Totp;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(MfaService::class)]
#[CoversMethod(MfaService::class, 'verifyLogin')]
final class VerifyLoginTest extends SessionTestCase
{
    public function testATotpCodeFinishesTheLoginWithASession(): void
    {
        // Arrange
        $secret = $this->enableMfa()['secret'];
        $pending = $this->pendingMfa();

        // Act
        $result = $this->mfa->verifyLogin($pending, $this->nextCode($secret), '10.0.0.1');

        // Assert
        self::assertSame('authenticated', $result['status']);
        self::assertArrayHasKey('accessToken', $result['session']);
    }

    public function testAWrongCodeIsRefusedWithTheSameAnswerAsAnyOther(): void
    {
        // Arrange
        $this->enableMfa();
        $pending = $this->pendingMfa();

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->verifyLogin($pending, '000000', '10.0.0.1'));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertSame('invalid_credentials', $problem->problemCode);
    }

    public function testACodeWorksOnlyOnce(): void
    {
        // Arrange
        $secret = $this->enableMfa()['secret'];
        $code = $this->nextCode($secret);
        $this->mfa->verifyLogin($this->pendingMfa(), $code, '10.0.0.1');
        $second = $this->pendingMfa();

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->verifyLogin($second, $code, '10.0.0.1'));

        // Assert
        self::assertSame(401, $problem->status);
    }

    public function testABackupCodeWorksOnceAndAcceptsLowerCaseWithoutTheDash(): void
    {
        // Arrange
        $backup = $this->enableMfa()['backupCodes'][0];
        $typed = strtolower(str_replace('-', '', $backup));
        $first = $this->mfa->verifyLogin($this->pendingMfa(), $typed, '10.0.0.1');
        $again = $this->pendingMfa();

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->verifyLogin($again, $backup, '10.0.0.1'));

        // Assert
        self::assertSame('authenticated', $first['status']);
        self::assertSame(401, $problem->status);
    }

    public function testAPendingTokenOfTheDeviceStepIsRefused(): void
    {
        // Arrange
        $secret = $this->enableMfa()['secret'];
        $result = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1');
        $deviceStep = $this->authenticate($result['pendingToken'], 'pending');

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->verifyLogin($deviceStep, $this->nextCode($secret), '10.0.0.1'));

        // Assert
        self::assertSame(401, $problem->status);
    }

    public function testThePendingTokenIsGoneAfterASuccess(): void
    {
        // Arrange
        $secret = $this->enableMfa()['secret'];
        $pending = $this->pendingMfa();

        // Act
        $this->mfa->verifyLogin($pending, $this->nextCode($secret), '10.0.0.1');

        // Assert
        $left = $this->pdo->prepare('SELECT count(*) FROM tokens WHERE id = ?');
        $left->execute([$pending->tokenId]);
        self::assertSame(0, $left->fetchColumn());
    }

    public function testTheTenthWrongTryInAWindowIsRateLimited(): void
    {
        // Arrange
        $this->enableMfa();
        $pending = $this->pendingMfa();
        for ($i = 0; $i < 10; $i++) {
            $this->problemOf(fn () => $this->mfa->verifyLogin($pending, '000000', '10.0.0.1'));
        }

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->verifyLogin($pending, '000000', '10.0.0.1'));

        // Assert
        self::assertSame(429, $problem->status);
    }
}
