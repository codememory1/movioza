<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\ValueObject;

use Faker\Factory;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use Movioza\Shared\Domain\ValueObject\CountryName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CountryNameTest extends TestCase
{
    public static function invalidNames(): iterable
    {
        $faker = Factory::create();
        $emptyMessage = 'Country name cannot be empty.';
        $tooLongMessage = 'Country name cannot be longer than 120 characters.';
        $invalidEncodingMessage = 'Country name can only contain UTF-8 characters.';
        $controlMessage = 'Country name cannot contain control characters.';

        yield 'empty' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab' => ["\t", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield 'carriage return' => ["\r", $emptyMessage];
        yield 'new line' => ["\n", $emptyMessage];
        yield 'nul symbol' => ["\0", $emptyMessage];
        yield 'exists nul symbol' => ["Geo\0rgia", $controlMessage];
        yield 'to long' => [$faker->regexify('[a-z]{122}'), $tooLongMessage];
        yield 'invalid UTF-8' => ["\xC3\x28", $invalidEncodingMessage];
    }

    public static function validNames(): iterable
    {
        $faker = Factory::create();

        yield 'one symbol' => ['A'];
        yield 'full length' => [$faker->regexify('[a-z]{120}')];
        yield 'multiple symbols' => ['Burkina Faso'];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidNames')]
    public function throwsExceptionOnInvalidName(string $expectedName, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new CountryName($expectedName);
    }

    #[Test]
    #[DataProvider(methodName: 'validNames')]
    public function createsWithValidName(string $expectedName): void
    {
        $countryName = new CountryName($expectedName);

        self::assertSame($expectedName, $countryName->getValue());
        self::assertSame($expectedName, (string) $countryName);
    }

    #[Test]
    public function equalsReturnTrueForSameName(): void
    {
        $countryName1 = new CountryName("Burkina Faso");
        $countryName2 = new CountryName("Burkina Faso");

        self::assertTrue($countryName1->equals($countryName2));
    }

    #[Test]
    public function equalsReturnFalseForDifferentName(): void
    {
        $countryName1 = new CountryName("Burkina Faso");
        $countryName2 = new CountryName("Costa Rica");

        self::assertFalse($countryName1->equals($countryName2));
    }
}
