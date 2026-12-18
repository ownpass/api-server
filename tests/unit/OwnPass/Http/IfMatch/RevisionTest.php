<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Http\IfMatch;

use Laminas\Diactoros\ServerRequest;
use OwnPass\Http\IfMatch;
use OwnPass\Http\ProblemException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IfMatch::class)]
#[CoversMethod(IfMatch::class, 'revision')]
final class RevisionTest extends TestCase
{
    public function testReadsTheQuotedRevision(): void
    {
        // Arrange
        $request = (new ServerRequest())->withHeader('If-Match', '"12"');

        // Act
        $revision = IfMatch::revision($request);

        // Assert
        self::assertSame(12, $revision);
    }

    public function testAMissingHeaderIs428(): void
    {
        // Arrange
        $request = new ServerRequest();

        // Act
        $problem = $this->problemOf($request);

        // Assert
        self::assertSame(428, $problem->status);
        self::assertSame('precondition_required', $problem->problemCode);
    }

    /** @return array<string, array{string}> */
    public static function malformed(): array
    {
        return ['no quotes' => ['3'], 'a star' => ['*'], 'weak' => ['W/"3"'], 'zero' => ['"0"'], 'text' => ['"abc"'], 'too long' => ['"12345678901"']];
    }

    #[DataProvider('malformed')]
    public function testAMalformedHeaderIs400(string $header): void
    {
        // Arrange
        $request = (new ServerRequest())->withHeader('If-Match', $header);

        // Act
        $problem = $this->problemOf($request);

        // Assert
        self::assertSame(400, $problem->status);
    }

    private function problemOf(ServerRequest $request): ProblemException
    {
        try {
            IfMatch::revision($request);
        } catch (ProblemException $e) {
            return $e;
        }
        self::fail('A ProblemException was expected');
    }
}
