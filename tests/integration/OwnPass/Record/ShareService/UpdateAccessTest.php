<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\ShareService;

use OwnPass\Record\ShareService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ShareService::class)]
#[CoversMethod(ShareService::class, 'updateAccess')]
final class UpdateAccessTest extends RecordTestCase
{
    public function testChangesTheAccessAndLeavesTheKeyAlone(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('view');

        // Act
        $share = $this->shares->updateAccess($this->access, self::RECORD, $this->bobId, 'edit');

        // Assert
        self::assertSame('edit', $share['access']);
        self::assertSame(self::enc('S'), $this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testTheRecipientSeesTheNewAccessInTheirFeed(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('view');
        $cursor = $this->cursorOf($this->bob);

        // Act
        $this->shares->updateAccess($this->access, self::RECORD, $this->bobId, 'edit');

        // Assert
        $page = $this->records->list($this->bob, $cursor, 100);
        self::assertSame('edit', $page['records'][0]['access']);
    }

    public function testAnUnknownRecipientIsNotFound(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->updateAccess($this->access, self::RECORD, $this->bobId, 'edit'));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testARecipientCannotRaiseTheirOwnAccess(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('view');

        // Act
        $problem = $this->problemOf(fn () => $this->shares->updateAccess($this->bob, self::RECORD, $this->bobId, 'edit'));

        // Assert
        self::assertSame(403, $problem->status);
        self::assertSame('view', $this->scalar('SELECT access FROM record_shares'));
    }
}
