<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Folder\FolderService;

use OwnPass\Folder\FolderService;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(FolderService::class)]
#[CoversMethod(FolderService::class, 'replace')]
final class ReplaceTest extends RecordTestCase
{
    public function testStoresANewDocumentAtRevisionOne(): void
    {
        // Arrange
        $folders = new FolderService($this->db);

        // Act
        $revision = $folders->replace($this->access, 0, self::enc('F'));

        // Assert
        self::assertSame(1, $revision);
        self::assertSame(['data' => self::enc('F'), 'revision' => 1], $folders->get($this->access));
    }

    public function testReplacesTheDocumentAtTheCurrentRevision(): void
    {
        // Arrange
        $folders = new FolderService($this->db);
        $folders->replace($this->access, 0, self::enc('F'));

        // Act
        $revision = $folders->replace($this->access, 1, self::enc('G'));

        // Assert
        self::assertSame(2, $revision);
        self::assertSame(self::enc('G'), $folders->get($this->access)['data']);
    }

    public function testAStaleRevisionChangesNothing(): void
    {
        // Arrange
        $folders = new FolderService($this->db);
        $folders->replace($this->access, 0, self::enc('F'));
        $folders->replace($this->access, 1, self::enc('G'));

        // Act
        try {
            $folders->replace($this->access, 1, self::enc('H'));
            self::fail('Expected a conflict');
        } catch (ProblemException $e) {
            // Assert
            self::assertSame(412, $e->status);
        }
        self::assertSame(self::enc('G'), $folders->get($this->access)['data']);
    }

    public function testASecondFirstWriteIsAConflict(): void
    {
        // Arrange
        $folders = new FolderService($this->db);
        $folders->replace($this->access, 0, self::enc('F'));

        // Act & Assert
        $this->expectException(ProblemException::class);
        $folders->replace($this->access, 0, self::enc('G'));
    }
}
