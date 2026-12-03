<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use Movioza\Shared\Domain\ValueObject\CountryCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CountryCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validCodes(): iterable
    {
        yield 'two-letter ISO code' => ['GE'];
        yield 'three-letter ISO code' => ['GEO'];
        yield 'single character' => ['A'];
        yield 'three multibyte characters' => ['АБВ'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidCodes(): iterable
    {
        $emptyMessage = 'Country code cannot be empty.';
        $tooLongMessage = 'Country code cannot be longer than 3 characters.';

        yield 'empty string' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab' => ["\t", $emptyMessage];
        yield 'newline' => ["\n", $emptyMessage];
        yield 'carriage return' => ["\r", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield 'four ASCII characters' => ['USAA', $tooLongMessage];
        yield 'four multibyte characters' => ['АБВГ', $tooLongMessage];
    }

    #[Test]
    #[DataProvider(methodName: 'validCodes')]
    public function createsWithValidCode(string $expectedCode): void
    {
        $countryCode = new CountryCode($expectedCode);

        self::assertSame($expectedCode, $countryCode->getValue());
        self::assertSame($expectedCode, (string) $countryCode);
    }

    #[Test]
    #[DataProvider(methodName: 'invalidCodes')]
    public function throwsExceptionOnInvalidCode(string $expectedCode, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new CountryCode($expectedCode);
    }

    #[Test]
    public function equalsReturnsTrueForSameCode(): void
    {
        $code1 = new CountryCode('GE');
        $code2 = new CountryCode('GE');

        self::assertTrue($code1->equals($code2));
    }

    #[Test]
    public function equalsReturnsFalseForDifferentCode(): void
    {
        $code1 = new CountryCode('GE');
        $code2 = new CountryCode('US');

        self::assertFalse($code1->equals($code2));
    }
}
