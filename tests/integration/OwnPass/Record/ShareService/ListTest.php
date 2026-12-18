<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\ShareService;

use OwnPass\Record\ShareService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ShareService::class)]
#[CoversMethod(ShareService::class, 'list')]
final class ListTest extends RecordTestCase
{
    public function testListsTheRecipientsWithoutTheirKeys(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $shares = $this->shares->list($this->access, self::RECORD);

        // Assert
        self::assertCount(1, $shares);
        self::assertSame($this->bobId, $shares[0]['recipientId']);
        self::assertSame('edit', $shares[0]['access']);
        self::assertArrayNotHasKey('key', $shares[0]);
    }

    public function testLeavesOutEndedShares(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $this->shares->leave($this->bob, self::RECORD, $this->bobId);

        // Act
        $shares = $this->shares->list($this->access, self::RECORD);

        // Assert
        self::assertSame([], $shares);
    }

    public function testARecipientIsForbiddenAndAStrangerGetsNotFound(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $carol = $this->asAccount('0193a7c0-0000-7000-8000-00000000c0c0');

        // Act
        $recipient = $this->problemOf(fn () => $this->shares->list($this->bob, self::RECORD));
        $stranger = $this->problemOf(fn () => $this->shares->list($carol, self::RECORD));

        // Assert
        self::assertSame(403, $recipient->status);
        self::assertSame(404, $stranger->status);
    }
}
