<?php

declare(strict_types = 1);

namespace Movioza\Tests\People\Unit\Domain\ValueObject;

use Faker\Factory;
use Movioza\People\Domain\ValueObject\PersonName;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNames(): iterable
    {
        $faker = Factory::create();
        $emptyMessage = 'Person name cannot be empty.';
        $invalidEncodingMessage = 'Person name can only contain UTF-8 characters.';
        $controlMessage = 'Person name cannot contain control characters.';
        $tooLongMessage = 'Person name cannot exceed 120 characters.';

        yield 'empty' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'NUL symbol' => ["\0", $emptyMessage];
        yield 'with NUL symbol' => ["Ale\0x", $controlMessage];
        yield 'tab' => ["\t", $emptyMessage];
        yield 'mixed whitespace' => [" \r\t\n ", $emptyMessage];
        yield "carriage return" => ["\r", $emptyMessage];
        yield 'new line' => ["\n", $emptyMessage];
        yield 'invalid UTF-8' => ["\xC3\x28", $invalidEncodingMessage];
        yield 'too long' => [$faker->regexify('[a-z]{122}'), $tooLongMessage];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validNames(): iterable
    {
        yield 'single ASCII character' => ['A'];
        yield 'single multibyte character' => ['Я'];
        yield 'first name' => ['John'];
        yield 'full name' => ['John Doe'];
        yield 'Cyrillic' => ['Дмитрий Миронов'];
        yield 'Georgian' => ['გიორგი მაისურაძე'];
        yield 'Chinese' => ['张伟'];
        yield 'diacritics' => ['José Álvarez'];
        yield 'hyphen' => ['Jean-Luc Picard'];
        yield 'apostrophe' => ["Sean O'Connor"];
        yield 'multiple spaces between words' => ['John  Doe'];
        yield 'leading space' => [' John Doe'];
        yield 'trailing space' => ['John Doe '];
        yield '119 ASCII characters' => [str_repeat('A', 119)];
        yield '120 ASCII characters' => [str_repeat('A', 120)];
        yield '120 multibyte characters' => [str_repeat('Я', 120)];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidNames')]
    public function throwsExceptionOnInvalidName(string $name, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new PersonName($name);
    }

    #[Test]
    #[DataProvider(methodName: 'validNames')]
    public function createsWithValidName(string $expectedName): void
    {
        $personName = new PersonName($expectedName);

        self::assertSame($expectedName, $personName->getValue());
        self::assertSame($expectedName, (string) $personName);
    }

    #[Test]
    public function equalsReturnTrueForSameName(): void
    {
        $personName1 = new PersonName('John');
        $personName2 = new PersonName('John');

        self::assertTrue($personName1->equals($personName2));
    }

    #[Test]
    public function equalsReturnFalseForDifferentName(): void
    {
        $personName1 = new PersonName('John');
        $personName2 = new PersonName('Doe');

        self::assertFalse($personName1->equals($personName2));
    }
}
