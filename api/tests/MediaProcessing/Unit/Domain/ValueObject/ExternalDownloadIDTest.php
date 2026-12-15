<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\ValueObject\ExternalDownloadID;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExternalDownloadIDTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidExternalDownloadIds(): iterable
    {
        $blankMessage = 'The external download identifier must not be blank.';
        $encodingMessage = 'The external download identifier must be valid UTF-8 without null bytes.';
        $tooLongMessage = 'The external download identifier must not exceed 255 characters.';

        yield 'empty string' => ['', $blankMessage];
        yield 'spaces' => ['   ', $blankMessage];
        yield 'tab only' => ["\t", $blankMessage];
        yield 'newline only' => ["\n", $blankMessage];
        yield 'carriage return only' => ["\r", $blankMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $blankMessage];
        yield 'null byte only' => ["\0", $blankMessage];

        $cases = [
            'invalid UTF-8 byte' => "\xFF",
            'unexpected continuation byte' => "\x80",
            'truncated two-byte sequence' => "\xC3",
            'truncated three-byte sequence' => "\xE2\x82",
            'invalid continuation byte' => "\xC3\x28",
            'overlong UTF-8 sequence' => "\xC0\xAF",
            'UTF-8 encoded surrogate' => "\xED\xA0\x80",
            'code point above Unicode maximum' => "\xF4\x90\x80\x80",
        ];

        foreach ($cases as $name => $value) {
            yield $name => [$value, $encodingMessage];
        }

        yield 'leading null byte' => ["\0download-123", $encodingMessage];
        yield 'embedded null byte' => ["download\0-123", $encodingMessage];
        yield 'trailing null byte' => ["download-123\0", $encodingMessage];
        yield '256 ASCII characters' => [
            str_repeat('a', 256),
            $tooLongMessage,
        ];
        yield '256 multibyte characters' => [
            str_repeat('я', 256),
            $tooLongMessage,
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validExternalDownloadIds(): iterable
    {
        yield 'zero' => ['0'];
        yield 'single character' => ['a'];
        yield 'numeric identifier' => ['123456789'];
        yield 'hexadecimal identifier' => ['0123456789abcdef'];
        yield 'uppercase identifier' => ['DOWNLOAD-123'];
        yield 'hyphens and underscores' => ['download_job-123'];
        yield 'multibyte identifier' => ['загрузка-123'];
        yield 'spaces inside' => ['download 123'];
        yield 'surrounding spaces' => [' download-123 '];
        yield '254 ASCII characters' => [str_repeat('a', 254)];
        yield '255 ASCII characters' => [str_repeat('a', 255)];
        yield '255 multibyte characters' => [str_repeat('я', 255)];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidExternalDownloadIds')]
    public function throwsExceptionOnInvalidExternalDownloadId(string $externalDownloadId, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new ExternalDownloadID($externalDownloadId);
    }

    #[Test]
    #[DataProvider(methodName: 'validExternalDownloadIds')]
    public function createsWithValidExternalDownloadId(string $expectedExternalDownloadId): void
    {
        $externalDownloadId = new ExternalDownloadID($expectedExternalDownloadId);

        self::assertSame($expectedExternalDownloadId, $externalDownloadId->getValue());
        self::assertSame($expectedExternalDownloadId, (string) $externalDownloadId);
    }

    #[Test]
    public function equalsReturnTrueForSameExternalDownloadId(): void
    {
        $firstExternalDownloadId = new ExternalDownloadID('123456789');
        $secondExternalDownloadId = new ExternalDownloadID('123456789');

        self::assertTrue($firstExternalDownloadId->equals($secondExternalDownloadId));
    }

    #[Test]
    public function equalsReturnFalseForDifferentExternalDownloadId(): void
    {
        $firstExternalDownloadId = new ExternalDownloadID('123456789');
        $secondExternalDownloadId = new ExternalDownloadID('1234567890');

        self::assertFalse($firstExternalDownloadId->equals($secondExternalDownloadId));
    }
}
