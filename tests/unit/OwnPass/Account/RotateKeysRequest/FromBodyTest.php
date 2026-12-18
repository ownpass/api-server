<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Account\RotateKeysRequest;

use OwnPass\Account\RotateKeysRequest;
use OwnPass\Http\ProblemException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(RotateKeysRequest::class)]
#[CoversMethod(RotateKeysRequest::class, 'fromBody')]
final class FromBodyTest extends TestCase
{
    private const ID = '0193a7c0-0000-7000-8000-000000000a01';

    private static function enc(string $c): string
    {
        return '1.' . str_repeat($c, 16) . '.' . str_repeat($c, 22);
    }

    /**
     * @param list<array<string, mixed>> $records
     * @return array<string, mixed>
     */
    private static function body(array $records): array
    {
        return [
            'currentAuthKey' => str_repeat('A', 43),
            'protectedVaultKey' => self::enc('V'),
            'recoveryProtectedVaultKey' => self::enc('R'),
            'encryptedPrivateKey' => self::enc('E'),
            'records' => $records,
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array{field: string, message: string}>
     */
    private function errorsOf(array $body): array
    {
        try {
            RotateKeysRequest::fromBody($body);
        } catch (ProblemException $e) {
            return $e->errors;
        }
        self::fail('A ProblemException was expected');
    }

    public function testReadsALightAndAFullRotation(): void
    {
        // Arrange
        $other = '0193a7c0-0000-7000-8000-000000000a02';
        $body = self::body([
            ['id' => self::ID, 'expectedRevision' => 3, 'key' => self::enc('N')],
            ['id' => $other, 'expectedRevision' => 1, 'key' => self::enc('N'), 'data' => self::enc('D'),
                'shares' => [['recipientId' => self::ID, 'access' => 'edit', 'key' => self::enc('S')]]],
        ]);

        // Act
        $request = RotateKeysRequest::fromBody($body);

        // Assert
        self::assertCount(2, $request->records);
        self::assertNull($request->records[0]->data);
        self::assertSame('edit', $request->records[1]->shares[0]['access'] ?? null);
    }

    public function testNamesTheNestedFieldOfABadRecord(): void
    {
        // Arrange
        $body = self::body([
            ['id' => self::ID, 'expectedRevision' => 1, 'key' => self::enc('N')],
            ['id' => self::ID . 'x', 'expectedRevision' => 1, 'key' => 'nope'],
        ]);

        // Act
        $fields = array_column($this->errorsOf($body), 'field');

        // Assert
        self::assertSame(['records[1].id', 'records[1].key'], $fields);
    }

    public function testRefusesTheSameRecordTwice(): void
    {
        // Arrange
        $record = ['id' => self::ID, 'expectedRevision' => 1, 'key' => self::enc('N')];

        // Act
        $errors = $this->errorsOf(self::body([$record, $record]));

        // Assert
        self::assertSame([['field' => 'records[1].id', 'message' => 'Duplicate record']], $errors);
    }

    public function testRefusesSharesWithoutData(): void
    {
        // Arrange
        $record = ['id' => self::ID, 'expectedRevision' => 1, 'key' => self::enc('N'), 'shares' => []];

        // Act
        $fields = array_column($this->errorsOf(self::body([$record])), 'field');

        // Assert
        self::assertSame(['records[0].shares'], $fields);
    }

    public function testNamesAFieldOfAShare(): void
    {
        // Arrange
        $record = ['id' => self::ID, 'expectedRevision' => 1, 'key' => self::enc('N'), 'data' => self::enc('D'),
            'shares' => [['recipientId' => self::ID, 'access' => 'own', 'key' => self::enc('S')]]];

        // Act
        $fields = array_column($this->errorsOf(self::body([$record])), 'field');

        // Assert
        self::assertSame(['records[0].shares[0].access'], $fields);
    }

    public function testRefusesAnUnknownFieldAtTheTopAndInARecord(): void
    {
        // Arrange
        $body = self::body([['id' => self::ID, 'expectedRevision' => 1, 'key' => self::enc('N'), 'extra' => 1]]);
        $body['surprise'] = true;

        // Act
        $fields = array_column($this->errorsOf($body), 'field');

        // Assert
        self::assertSame(['surprise', 'records[0].extra'], $fields);
    }
}
