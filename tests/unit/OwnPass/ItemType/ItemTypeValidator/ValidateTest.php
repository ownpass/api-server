<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\ItemType\ItemTypeValidator;

use OwnPass\Http\ProblemException;
use OwnPass\ItemType\ItemTypeValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ItemTypeValidator::class)]
#[CoversMethod(ItemTypeValidator::class, 'validate')]
final class ValidateTest extends TestCase
{
    /** @return array<string, mixed> */
    public static function valid(): array
    {
        return [
            'id' => 'login',
            'label' => 'Login',
            'plural' => 'Logins',
            'subtitle' => 'username',
            'fields' => [
                ['name' => 'username', 'label' => 'Username', 'copy' => true],
                ['name' => 'password', 'label' => 'Password', 'secret' => true, 'password' => true, 'primary' => true],
                ['name' => 'site', 'label' => 'Website', 'type' => 'url', 'open' => true, 'optional' => true],
                ['name' => 'kind', 'label' => 'Kind', 'choices' => ['a', 'b']],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array{field: string, message: string}>
     */
    private function errorsOf(array $body): array
    {
        try {
            ItemTypeValidator::validate($body);
        } catch (ProblemException $e) {
            self::assertSame(400, $e->status);

            return $e->errors;
        }
        self::fail('A ProblemException was expected');
    }

    public function testAcceptsAWellFormedDefinitionAndReturnsItAsGiven(): void
    {
        // Arrange
        $body = self::valid();

        // Act
        $definition = ItemTypeValidator::validate($body);

        // Assert
        self::assertEquals($body, $definition);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalid(): array
    {
        return [
            'unknown property' => [['extra' => 1] + self::valid(), 'extra'],
            'bad id' => [['id' => 'Login'] + self::valid(), 'id'],
            'empty label' => [['label' => ''] + self::valid(), 'label'],
            'label too long' => [['label' => str_repeat('x', 61)] + self::valid(), 'label'],
            'control character in label' => [['label' => "a\x07b"] + self::valid(), 'label'],
            'no fields' => [['fields' => []] + self::valid(), 'fields'],
            'too many fields' => [['fields' => array_fill(0, 41, ['name' => 'a', 'label' => 'A'])] + self::valid(), 'fields'],
            'subtitle of no field' => [['subtitle' => 'nothing'] + self::valid(), 'subtitle'],
            'unknown field property' => [['fields' => [['name' => 'a', 'label' => 'A', 'onclick' => 'x']]] + self::valid(), 'fields[0].onclick'],
            'bad field name' => [['fields' => [['name' => 'A b', 'label' => 'A']]] + self::valid(), 'fields[0].name'],
            'unknown kind' => [['fields' => [['name' => 'a', 'label' => 'A', 'type' => 'html']]] + self::valid(), 'fields[0].type'],
            'flag that is not a boolean' => [['fields' => [['name' => 'a', 'label' => 'A', 'secret' => 'yes']]] + self::valid(), 'fields[0].secret'],
            'choices that are not texts' => [['fields' => [['name' => 'a', 'label' => 'A', 'choices' => [1]]]] + self::valid(), 'fields[0].choices'],
            'a field name used twice' => [['fields' => [['name' => 'a', 'label' => 'A'], ['name' => 'a', 'label' => 'B']]] + self::valid(), 'fields[1].name'],
            'a field that is not an object' => [['fields' => ['a']] + self::valid(), 'fields[0]'],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('invalid')]
    public function testRejectsADefinitionThatDoesNotValidateAndNamesTheField(array $body, string $field): void
    {
        // Arrange

        // Act
        $errors = $this->errorsOf($body);

        // Assert
        self::assertContains($field, array_column($errors, 'field'));
    }
}
