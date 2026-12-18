<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Crypto;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/** Conformance with docs/test-vectors/crypto-v1.json (crypto-spec section 14), using the stack of the server. */
#[CoversNothing]
final class KeyDerivationVectorsTest extends TestCase
{
    /** @var array{input: array<string, mixed>, output: array<string, string>} */
    private array $vectors;

    protected function setUp(): void
    {
        $path = is_file('/docs/test-vectors/crypto-v1.json')
            ? '/docs/test-vectors/crypto-v1.json'
            : __DIR__ . '/../../../../../docs/test-vectors/crypto-v1.json';
        $this->vectors = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testRootKeyMatchesArgon2idOfThePassword(): void
    {
        // Arrange
        $input = $this->vectors['input'];
        $kdf = $input['kdf'];

        // Act
        $rootKey = sodium_crypto_pwhash(
            32,
            $input['password'],
            (string) hex2bin($kdf['salt']),
            $kdf['iterations'],
            $kdf['memoryKiB'] * 1024,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );

        // Assert
        self::assertSame($this->vectors['output']['rootKey'], bin2hex($rootKey));
    }

    public function testAuthKeyAndKekComeFromSeparateHkdfInfoStrings(): void
    {
        // Arrange
        $rootKey = (string) hex2bin($this->vectors['output']['rootKey']);

        // Act
        $authKey = hash_hkdf('sha256', $rootKey, 32, 'ownpass/v1/auth');
        $kek = hash_hkdf('sha256', $rootKey, 32, 'ownpass/v1/kek');

        // Assert
        self::assertSame($this->vectors['output']['authKey'], bin2hex($authKey));
        self::assertSame($this->vectors['output']['kek'], bin2hex($kek));
    }
}
