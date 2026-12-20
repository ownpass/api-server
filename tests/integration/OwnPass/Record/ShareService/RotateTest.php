<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\ShareService;

use OwnPass\Record\ShareService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ShareService::class)]
#[CoversMethod(ShareService::class, 'rotate')]
final class RotateTest extends RecordTestCase
{
    public function testReplacesKeyAndDataAndRewrapsTheRecipientsThatStay(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $record = $this->shares->rotate($this->access, self::RECORD, 1, self::enc('N'), self::enc('M'), [
            ['recipientId' => $this->bobId, 'access' => 'edit', 'key' => self::enc('T')],
        ]);

        // Assert
        self::assertSame(2, $record['revision']);
        self::assertSame([self::enc('N'), self::enc('M')], [$record['key'], $record['data']]);
        $forBob = $this->records->get($this->bob, self::RECORD);
        self::assertSame(self::enc('T'), $forBob['key']);
        self::assertSame('edit', $forBob['access']);
    }

    public function testRevokesEveryRecipientThatIsNotListed(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $record = $this->shares->rotate($this->access, self::RECORD, 1, self::enc('N'), self::enc('M'), []);

        // Assert
        self::assertSame([], $record['shares']);
        self::assertSame(404, $this->problemOf(fn () => $this->records->get($this->bob, self::RECORD))->status);
        self::assertNull($this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testTheRevokedRecipientLearnsOfItThroughTheirFeed(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $cursor = $this->cursorOf($this->bob);

        // Act
        $this->shares->rotate($this->access, self::RECORD, 1, self::enc('N'), self::enc('M'), []);

        // Assert
        $page = $this->records->list($this->bob, $cursor, 100);
        self::assertNotNull($page['records'][0]['deletedAt']);
        self::assertNull($page['records'][0]['data']);
    }

    public function testAStaleRevisionChangesNothing(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->rotate($this->access, self::RECORD, 7, self::enc('N'), self::enc('M'), []));

        // Assert
        self::assertSame(412, $problem->status);
        self::assertSame(self::enc('K'), $this->scalar("SELECT record_key FROM records WHERE id = '" . self::RECORD . "'"));
        self::assertSame(self::enc('S'), $this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testABadRecipientRollsBackTheWholeRotation(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->rotate($this->access, self::RECORD, 1, self::enc('N'), self::enc('M'), [
            ['recipientId' => $this->bobId, 'access' => 'view', 'key' => self::enc('T')],
            ['recipientId' => '0193a7c0-0000-7000-8000-00000000dead', 'access' => 'view', 'key' => self::enc('U')],
        ]));

        // Assert
        self::assertSame(400, $problem->status);
        self::assertSame('shares[1].recipientId', $problem->errors[0]['field']);
        self::assertSame(1, $this->scalar("SELECT revision FROM records WHERE id = '" . self::RECORD . "'"));
        self::assertSame(self::enc('S'), $this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testARecipientListedTwiceIsRejected(): void
    {
        // Arrange
        $this->create();
        $share = ['recipientId' => $this->bobId, 'access' => 'view', 'key' => self::enc('T')];

        // Act
        $problem = $this->problemOf(fn () => $this->shares->rotate($this->access, self::RECORD, 1, self::enc('N'), self::enc('M'), [$share, $share]));

        // Assert
        self::assertSame(400, $problem->status);
    }

    public function testARecipientCannotRotate(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $problem = $this->problemOf(fn () => $this->shares->rotate($this->bob, self::RECORD, 1, self::enc('N'), self::enc('M'), []));

        // Assert
        self::assertSame(403, $problem->status);
    }
}
