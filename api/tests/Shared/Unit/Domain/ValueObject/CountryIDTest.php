<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use Movioza\Shared\Domain\ValueObject\CountryID;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CountryIDTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function invalidIds(): iterable
    {
        $message = 'ID must be greater or equal to 1';

        yield 'zero' => [0, $message];
        yield 'negative ID' => [-1, $message];
        yield 'minimum PHP int' => [PHP_INT_MIN, $message];
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function validIds(): iterable
    {
        yield 'minimum valid ID' => [1];
        yield 'positive ID' => [42];
        yield 'maximum PHP integer' => [PHP_INT_MAX];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidIds')]
    public function throwsExceptionsOnInvalidId(int $expectedId, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new CountryID($expectedId);
    }

    #[Test]
    #[DataProvider(methodName: 'validIds')]
    public function createsWithValidId(int $expectedId): void
    {
        $countryId = new CountryID($expectedId);

        self::assertSame($expectedId, $countryId->getValue());
        self::assertSame((string) $expectedId, (string) $countryId);
    }

    #[Test]
    public function equalsReturnTrueForSameId(): void
    {
        $countryId1 = new CountryID(1);
        $countryId2 = new CountryID(1);

        self::assertTrue($countryId1->equals($countryId2));
    }

    #[Test]
    public function equalsReturnFalseForDifferentId(): void
    {
        $countryId1 = new CountryID(1);
        $countryId2 = new CountryID(2);

        self::assertFalse($countryId1->equals($countryId2));
    }
}
