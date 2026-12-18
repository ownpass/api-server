<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Admin\AdminService;

use OwnPass\Admin\AdminService;
use OwnPass\Tests\Integration\AdminTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AdminService::class)]
#[CoversMethod(AdminService::class, 'listAccounts')]
#[CoversMethod(AdminService::class, 'setRole')]
#[CoversMethod(AdminService::class, 'deactivate')]
#[CoversMethod(AdminService::class, 'activate')]
final class AccountsTest extends AdminTestCase
{
    public function testListsAccountsAndOpenInvitationsTogether(): void
    {
        // Arrange
        $this->admin->invite($this->access->accountId, 'Carol', 'carol@example.com', 'user');

        // Act
        $page = $this->admin->listAccounts(50, null);

        // Assert
        self::assertSame(['Alice', 'Bob', 'Carol'], array_column($page['items'], 'name'));
        self::assertSame(['active', 'active', 'invited'], array_column($page['items'], 'status'));
        self::assertArrayHasKey('invitedAt', $page['items'][2]);
        self::assertArrayNotHasKey('lastLoginAt', $page['items'][2]);
    }

    public function testNeverShowsKeysOrVerifiers(): void
    {
        // Arrange

        // Act
        $page = $this->admin->listAccounts(50, null);

        // Assert
        self::assertSame(['id', 'name', 'email', 'role', 'status', 'lastLoginAt'], array_keys($page['items'][0]));
    }

    public function testPages(): void
    {
        // Arrange

        // Act
        $first = $this->admin->listAccounts(1, null);
        $second = $this->admin->listAccounts(1, $first['nextCursor']);

        // Assert
        self::assertCount(1, $first['items']);
        self::assertNotNull($first['nextCursor']);
        self::assertSame('Bob', $second['items'][0]['name']);
        self::assertNull($second['nextCursor']);
    }

    public function testChangesARole(): void
    {
        // Arrange
        $bob = $this->bobId;

        // Act
        $summary = $this->admin->setRole($bob, 'admin');

        // Assert
        self::assertSame('admin', $summary['role']);
        self::assertSame('admin', $this->scalar("SELECT role FROM accounts WHERE id = '$bob'"));
    }

    public function testTheLastAdministratorCannotBeDemoted(): void
    {
        // Arrange
        $alice = $this->access->accountId;

        // Act
        $problem = $this->problemOf(fn () => $this->admin->setRole($alice, 'user'));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('admin', $this->scalar("SELECT role FROM accounts WHERE id = '$alice'"));
    }

    public function testAnAdministratorCanBeDemotedWhenAnotherOneRemains(): void
    {
        // Arrange
        $this->admin->setRole($this->bobId, 'admin');

        // Act
        $summary = $this->admin->setRole($this->access->accountId, 'user');

        // Assert
        self::assertSame('user', $summary['role']);
    }

    public function testAnUnknownAccountIsNotFound(): void
    {
        // Arrange
        $unknown = '0193a7c0-0000-7000-8000-00000000dead';

        // Act
        $problem = $this->problemOf(fn () => $this->admin->setRole($unknown, 'user'));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testDeactivatingEndsTheSessionsAndBlocksTheLogin(): void
    {
        // Arrange
        $token = $this->accessToken;
        $this->admin->setRole($this->bobId, 'admin');

        // Act
        $this->admin->deactivate($this->access->accountId);

        // Assert
        self::assertSame(401, $this->problemOf(fn () => $this->authenticate($token, 'access'))->status);
        self::assertSame(403, $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1'))->status);
    }

    public function testTheLastActiveAdministratorCannotBeDeactivated(): void
    {
        // Arrange
        $alice = $this->access->accountId;

        // Act
        $problem = $this->problemOf(fn () => $this->admin->deactivate($alice));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('active', $this->scalar("SELECT status FROM accounts WHERE id = '$alice'"));
    }

    public function testAnInactiveAdministratorDoesNotCountAsAnotherOne(): void
    {
        // Arrange
        $this->admin->setRole($this->bobId, 'admin');
        $this->admin->deactivate($this->bobId);

        // Act
        $problem = $this->problemOf(fn () => $this->admin->deactivate($this->access->accountId));

        // Assert
        self::assertSame(409, $problem->status);
    }

    public function testDeactivatingTwiceIsFine(): void
    {
        // Arrange
        $this->admin->deactivate($this->bobId);

        // Act
        $this->admin->deactivate($this->bobId);

        // Assert
        self::assertSame('inactive', $this->scalar("SELECT status FROM accounts WHERE id = '{$this->bobId}'"));
    }

    public function testActivatingLetsTheAccountLogInAgain(): void
    {
        // Arrange
        $this->admin->deactivate($this->bobId);

        // Act
        $this->admin->activate($this->bobId);

        // Assert
        self::assertSame('active', $this->scalar("SELECT status FROM accounts WHERE id = '{$this->bobId}'"));
    }

    public function testActivatingAnUnknownAccountIsNotFound(): void
    {
        // Arrange
        $unknown = '0193a7c0-0000-7000-8000-00000000dead';

        // Act
        $problem = $this->problemOf(fn () => $this->admin->activate($unknown));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
