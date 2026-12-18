<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\SecretBox;

use OwnPass\Auth\SecretBox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecretBox::class)]
#[CoversMethod(SecretBox::class, 'seal')]
#[CoversMethod(SecretBox::class, 'open')]
final class SealTest extends TestCase
{
    private const SECRET = 'a-server-secret-of-at-least-32-characters';

    public function testASealedValueOpensAgain(): void
    {
        // Arrange
        $box = new SecretBox(self::SECRET);

        // Act
        $plain = $box->open($box->seal('JBSWY3DPEHPK3PXP'));

        // Assert
        self::assertSame('JBSWY3DPEHPK3PXP', $plain);
    }

    public function testTheStoredFormDoesNotContainThePlainValueAndDiffersEachTime(): void
    {
        // Arrange
        $box = new SecretBox(self::SECRET);

        // Act
        $first = $box->seal('JBSWY3DPEHPK3PXP');
        $second = $box->seal('JBSWY3DPEHPK3PXP');

        // Assert
        self::assertStringNotContainsString('JBSWY3DPEHPK3PXP', $first);
        self::assertNotSame($first, $second);
    }

    public function testAValueWithoutThePrefixIsReadAsPlaintext(): void
    {
        // Arrange
        $box = new SecretBox(self::SECRET);

        // Act
        $plain = $box->open('JBSWY3DPEHPK3PXP');

        // Assert
        self::assertSame('JBSWY3DPEHPK3PXP', $plain);
    }

    public function testAnotherServerSecretCannotOpenIt(): void
    {
        // Arrange
        $sealed = (new SecretBox(self::SECRET))->seal('JBSWY3DPEHPK3PXP');

        // Act
        $this->expectException(\RuntimeException::class);
        (new SecretBox('another-server-secret-of-32-characters!'))->open($sealed);

        // Assert
    }

    public function testATamperedValueIsRefused(): void
    {
        // Arrange
        $box = new SecretBox(self::SECRET);
        $sealed = $box->seal('JBSWY3DPEHPK3PXP');
        $tampered = substr($sealed, 0, -2) . (str_ends_with($sealed, 'AA') ? 'BB' : 'AA');

        // Act
        $this->expectException(\RuntimeException::class);
        $box->open($tampered);

        // Assert
    }
}
