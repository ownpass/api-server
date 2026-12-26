<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\AccountService;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Database\Time;
use OwnPass\Account\AccountService;
use OwnPass\Auth\Tokens;
use OwnPass\Http\ProblemException;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AccountService::class)]
#[CoversMethod(AccountService::class, 'invitation')]
final class InvitationTest extends SessionTestCase
{
    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
    }

    private function invite(string $sql = ''): string
    {
        $token = Tokens::generate();
        $this->db->executeStatement(
            "INSERT INTO invitations (id, email, email_key, name, name_key, role, token_hash, expires_at, accepted_at)"
            . " VALUES (?, 'carol@example.com', 'carol@example.com', 'Carol', 'carol', 'user', ?, ?, NULL)",
            [Tokens::uuid(), Tokens::hash($token), Time::at(86400)],
        );
        if ($sql !== '') {
            $this->db->executeStatement($sql);
        }

        return $token;
    }

    public function testAValidTokenReturnsNameEmailAndRole(): void
    {
        // Arrange
        $token = $this->invite();

        // Act
        $result = $this->accounts->invitation($token, '10.0.0.1');

        // Assert
        self::assertSame(['name' => 'Carol', 'email' => 'carol@example.com', 'role' => 'user'], $result);
    }

    public function testAnUnknownTokenIsNotFound(): void
    {
        // Arrange
        $this->invite();

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->invitation(Tokens::generate(), '10.0.0.1'));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testAnAcceptedInvitationIsNotFound(): void
    {
        // Arrange
        $token = $this->invite('UPDATE invitations SET accepted_at = CURRENT_TIMESTAMP');

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->invitation($token, '10.0.0.1'));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testAnExpiredInvitationIsNotFound(): void
    {
        // Arrange
        $token = $this->invite("UPDATE invitations SET expires_at = '" . Time::at(-60) . "'");

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->invitation($token, '10.0.0.1'));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
