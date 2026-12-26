<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Admin\AdminService;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Account\AccountService;
use OwnPass\Admin\AdminService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\AdminTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AdminService::class)]
#[CoversMethod(AdminService::class, 'invite')]
#[CoversMethod(AdminService::class, 'cancelInvitation')]
#[CoversMethod(AdminService::class, 'resendInvitation')]
final class InvitationsTest extends AdminTestCase
{
    private function tokenInLastMail(): string
    {
        preg_match('#/register\?invitation=([A-Za-z0-9_-]+)#', (string) end($this->mails), $m);

        return $m[1] ?? '';
    }

    /** @return array<string, string>|null */
    private function invitationFor(string $token): ?array
    {
        $accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
        try {
            return $accounts->invitation($token, '10.0.0.1');
        } catch (\OwnPass\Http\ProblemException) {
            return null;
        }
    }

    public function testInvitingMailsALinkWithATokenThatOpensTheInvitation(): void
    {
        // Arrange

        // Act
        $summary = $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');

        // Assert
        self::assertSame('invited', $summary['status']);
        self::assertStringStartsWith('https://vault.example.com/register?invitation=', (string) preg_replace('/^.*(https:\S+).*$/s', '$1', (string) end($this->mails)));
        self::assertSame(['name' => 'Carol', 'email' => 'carol@example.com', 'role' => 'user'], $this->invitationFor($this->tokenInLastMail()));
    }

    public function testTheTokenIsStoredOnlyAsAHash(): void
    {
        // Arrange
        $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');

        // Act
        $stored = (string) $this->scalar('SELECT token_hash FROM invitations');

        // Assert
        self::assertNotSame($this->tokenInLastMail(), $stored);
        self::assertSame(hash('sha256', $this->tokenInLastMail()), $stored);
    }

    public function testAnEmailThatHasAnAccountIsAConflict(): void
    {
        // Arrange
        $admin = $this->access->accountId;

        // Act
        $problem = $this->problemOf(fn () => $this->admin->invite($admin, 'Bob again', 'bob@example.com', 'user'));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame([], $this->mails);
    }

    public function testAnOpenInvitationForTheSameEmailIsAConflict(): void
    {
        // Arrange
        $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');

        // Act
        $problem = $this->problemOf(fn () => $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user'));

        // Assert
        self::assertSame(409, $problem->status);
    }

    public function testCancellingMakesTheTokenUseless(): void
    {
        // Arrange
        $summary = $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');
        $token = $this->tokenInLastMail();

        // Act
        $this->admin->cancelInvitation($summary['id']);

        // Assert
        self::assertNull($this->invitationFor($token));
    }

    public function testCancellingAnUnknownInvitationIsNotFound(): void
    {
        // Arrange
        $unknown = '0193a7c0-0000-7000-8000-00000000dead';

        // Act
        $problem = $this->problemOf(fn () => $this->admin->cancelInvitation($unknown));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testResendingIssuesANewTokenAndKillsTheOldOne(): void
    {
        // Arrange
        $summary = $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');
        $old = $this->tokenInLastMail();

        // Act
        $this->admin->resendInvitation($summary['id']);

        // Assert
        $new = $this->tokenInLastMail();
        self::assertNotSame($old, $new);
        self::assertNull($this->invitationFor($old));
        self::assertNotNull($this->invitationFor($new));
        self::assertCount(2, $this->mails);
    }

    public function testResendingAnAcceptedInvitationIsNotFound(): void
    {
        // Arrange
        $summary = $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');
        $this->db->executeStatement('UPDATE invitations SET accepted_at = CURRENT_TIMESTAMP');

        // Act
        $problem = $this->problemOf(fn () => $this->admin->resendInvitation($summary['id']));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
