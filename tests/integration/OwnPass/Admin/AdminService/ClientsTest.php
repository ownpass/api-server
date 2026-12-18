<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Admin\AdminService;

use OwnPass\Admin\AdminService;
use OwnPass\Tests\Integration\AdminTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AdminService::class)]
#[CoversMethod(AdminService::class, 'clients')]
#[CoversMethod(AdminService::class, 'setClientEnabled')]
final class ClientsTest extends AdminTestCase
{
    public function testListsTheRegisteredClients(): void
    {
        // Arrange

        // Act
        $clients = $this->admin->clients();

        // Assert
        self::assertContains('control-panel', array_column($clients, 'id'));
        self::assertSame(['id', 'name', 'enabled'], array_keys($clients[0]));
    }

    public function testBlockingAClientEndsItsSessionsAndStopsNewLogins(): void
    {
        // Arrange
        $token = $this->accessToken;

        // Act
        $client = $this->admin->setClientEnabled('control-panel', false);

        // Assert
        self::assertFalse($client['enabled']);
        self::assertSame(401, $this->problemOf(fn () => $this->authenticate($token, 'access'))->status);
        $problem = $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1'));
        self::assertSame('client_disabled', $problem->problemCode);
    }

    public function testBlockingOneClientLeavesTheSessionsOfAnotherAlone(): void
    {
        // Arrange
        $token = $this->accessToken;

        // Act
        $this->admin->setClientEnabled('android-app', false);

        // Assert
        self::assertSame($this->access->accountId, $this->authenticate($token, 'access')->accountId);
    }

    public function testAllowingAClientAgainWorks(): void
    {
        // Arrange
        $this->admin->setClientEnabled('android-app', false);

        // Act
        $client = $this->admin->setClientEnabled('android-app', true);

        // Assert
        self::assertTrue($client['enabled']);
    }

    public function testAnUnknownClientIsNotFound(): void
    {
        // Arrange

        // Act
        $problem = $this->problemOf(fn () => $this->admin->setClientEnabled('nothing-here', false));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
