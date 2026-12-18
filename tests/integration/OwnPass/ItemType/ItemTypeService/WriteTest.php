<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\ItemType\ItemTypeService;

use OwnPass\ItemType\ItemTypeService;
use OwnPass\Tests\Integration\SessionTestCase;
use OwnPass\Tests\Unit\OwnPass\ItemType\ItemTypeValidator\ValidateTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ItemTypeService::class)]
#[CoversMethod(ItemTypeService::class, 'create')]
#[CoversMethod(ItemTypeService::class, 'replace')]
#[CoversMethod(ItemTypeService::class, 'delete')]
#[CoversMethod(ItemTypeService::class, 'list')]
final class WriteTest extends SessionTestCase
{
    private ItemTypeService $types;

    protected function setUp(): void
    {
        parent::setUp();
        $this->types = new ItemTypeService($this->pdo);
    }

    public function testACreatedTypeIsListed(): void
    {
        // Arrange
        $definition = ValidateTest::valid();

        // Act
        $this->types->create($definition);

        // Assert
        self::assertEquals([$definition], $this->types->list());
    }

    public function testCreatingTheSameIdTwiceIsAConflict(): void
    {
        // Arrange
        $this->types->create(ValidateTest::valid());

        // Act
        $problem = $this->problemOf(fn () => $this->types->create(ValidateTest::valid()));

        // Assert
        self::assertSame(409, $problem->status);
    }

    public function testReplaceSwapsTheDefinition(): void
    {
        // Arrange
        $this->types->create(ValidateTest::valid());
        $changed = ['label' => 'Sign-in'] + ValidateTest::valid();

        // Act
        $this->types->replace('login', $changed);

        // Assert
        self::assertSame('Sign-in', $this->types->list()[0]['label']);
    }

    public function testReplaceNeedsTheIdOfThePath(): void
    {
        // Arrange
        $this->types->create(ValidateTest::valid());

        // Act
        $problem = $this->problemOf(fn () => $this->types->replace('other', ValidateTest::valid()));

        // Assert
        self::assertSame(400, $problem->status);
    }

    public function testReplacingAnUnknownTypeIsNotFound(): void
    {
        // Arrange
        $definition = ValidateTest::valid();

        // Act
        $problem = $this->problemOf(fn () => $this->types->replace('login', $definition));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testDeleteRemovesItAndAGoneTypeIsNotFound(): void
    {
        // Arrange
        $this->types->create(ValidateTest::valid());

        // Act
        $this->types->delete('login');

        // Assert
        self::assertSame([], $this->types->list());
        self::assertSame(404, $this->problemOf(fn () => $this->types->delete('login'))->status);
    }

    public function testTheEtagChangesWithTheContent(): void
    {
        // Arrange
        $before = ItemTypeService::etag($this->types->list());
        $this->types->create(ValidateTest::valid());

        // Act
        $after = ItemTypeService::etag($this->types->list());

        // Assert
        self::assertNotSame($before, $after);
        self::assertSame($after, ItemTypeService::etag($this->types->list()));
    }
}
