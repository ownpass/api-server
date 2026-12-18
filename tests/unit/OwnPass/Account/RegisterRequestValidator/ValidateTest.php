<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator;

use OwnPass\Account\RegisterRequestValidator;
use OwnPass\Http\ProblemException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RegisterRequestValidator::class)]
#[CoversMethod(RegisterRequestValidator::class, 'validate')]
final class ValidateTest extends TestCase
{
    /** @return array<string, mixed> */
    public static function validBody(): array
    {
        $enc = '1.oKGio6Slpqeoqaqr.rAG2SHRv6ytojrESSE0SrJMlW789p7eqalSyrAsq80N-VBXUDJpfZKxuDV4XEB6s';
        $key = 'ST6C_HRGSlkmiBdiPSBTxeuOLMSpiLT-4XnsawENUx0';

        return [
            'accountId' => '0193a7c0-0000-7000-8000-000000000001',
            'email' => 'alice@example.com',
            'name' => 'Alice',
            'kdf' => [
                'version' => 1, 'algorithm' => 'argon2id', 'memoryKiB' => 65536, 'iterations' => 3,
                'parallelism' => 1, 'salt' => '000102030405060708090a0b0c0d0e0f',
            ],
            'authKey' => $key,
            'protectedVaultKey' => $enc,
            'publicKey' => $key,
            'encryptedPrivateKey' => $enc,
            'recoveryAuthKey' => $key,
            'recoveryProtectedVaultKey' => $enc,
        ];
    }

    public function testAcceptsAValidRequest(): void
    {
        // Arrange
        $validator = new RegisterRequestValidator();

        // Act
        $data = $validator->validate(self::validBody());

        // Assert
        self::assertSame('alice@example.com', $data->email);
        self::assertSame(65536, $data->kdf['memoryKiB']);
        self::assertNull($data->invitationToken);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function kdfCases(): iterable
    {
        $kdf = self::validBody()['kdf'];
        foreach ([
            'memory below' => ['memoryKiB', 19455], 'memory above' => ['memoryKiB', 262145],
            'iterations below' => ['iterations', 1], 'iterations above' => ['iterations', 11],
            'parallelism 2' => ['parallelism', 2], 'version 2' => ['version', 2],
            'algorithm' => ['algorithm', 'argon2i'], 'short salt' => ['salt', '00ff'],
        ] as $name => [$field, $value]) {
            yield $name => [[$field => $value] + $kdf, 'kdf.' . $field];
        }
    }

    /**
     * @param array<string, mixed> $kdf
     */
    #[DataProvider('kdfCases')]
    public function testRefusesKdfOutsideTheRanges(array $kdf, string $field): void
    {
        // Arrange
        $body = ['kdf' => $kdf] + self::validBody();

        // Act
        $problem = $this->problemOf($body);

        // Assert
        self::assertSame(400, $problem->status);
        self::assertSame('kdf_out_of_range', $problem->problemCode);
        self::assertSame($field, $problem->errors[0]['field']);
    }

    public function testAcceptsKdfExactlyOnTheBounds(): void
    {
        // Arrange
        $body = self::validBody();
        $body['kdf']['memoryKiB'] = 19456;
        $body['kdf']['iterations'] = 10;

        // Act
        $data = (new RegisterRequestValidator())->validate($body);

        // Assert
        self::assertSame(19456, $data->kdf['memoryKiB']);
        self::assertSame(10, $data->kdf['iterations']);
    }

    public function testRefusesAnotherEncStringSuiteAsUnsupported(): void
    {
        // Arrange
        $body = ['protectedVaultKey' => '2.oKGio6Slpqeoqaqr.rAG2SHRv6ytojrESSE0SrJMlW789p7'] + self::validBody();

        // Act
        $problem = $this->problemOf($body);

        // Assert
        self::assertSame('unsupported_suite', $problem->problemCode);
    }

    public function testRefusesMissingAndUnknownFieldsAndListsEachOne(): void
    {
        // Arrange
        $body = self::validBody();
        unset($body['name']);
        $body['admin'] = true;

        // Act
        $problem = $this->problemOf($body);

        // Assert
        self::assertSame('validation_failed', $problem->problemCode);
        self::assertSame(['admin', 'name'], array_column($this->sorted($problem->errors), 'field'));
    }

    public function testRefusesABadEmailAndAKeyOfTheWrongLength(): void
    {
        // Arrange
        $body = ['email' => 'not-an-email', 'authKey' => 'short'] + self::validBody();

        // Act
        $problem = $this->problemOf($body);

        // Assert
        self::assertSame(['authKey', 'email'], array_column($this->sorted($problem->errors), 'field'));
    }

    /** @param array<string, mixed> $body */
    private function problemOf(array $body): ProblemException
    {
        try {
            (new RegisterRequestValidator())->validate($body);
        } catch (ProblemException $e) {
            return $e;
        }
        self::fail('A ProblemException was expected');
    }

    /**
     * @param list<array{field: string, message: string}> $errors
     * @return list<array{field: string, message: string}>
     */
    private function sorted(array $errors): array
    {
        usort($errors, static fn (array $a, array $b): int => $a['field'] <=> $b['field']);

        return $errors;
    }
}
