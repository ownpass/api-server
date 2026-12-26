<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Folder\FolderService;

use OwnPass\Folder\FolderService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(FolderService::class)]
#[CoversMethod(FolderService::class, 'get')]
final class GetTest extends RecordTestCase
{
    public function testAnAccountWithoutFoldersHasRevisionZero(): void
    {
        // Arrange
        $folders = new FolderService($this->db);

        // Act
        $document = $folders->get($this->access);

        // Assert
        self::assertSame(['data' => null, 'revision' => 0], $document);
    }

    public function testAnotherAccountDoesNotSeeTheDocument(): void
    {
        // Arrange
        $folders = new FolderService($this->db);
        $folders->replace($this->access, 0, self::enc('F'));

        // Act
        $document = $folders->get($this->bob);

        // Assert
        self::assertNull($document['data']);
    }
}
