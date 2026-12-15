<?php

declare(strict_types = 1);

namespace Movioza\Tests\People\Unit\Domain\ValueObject;

use Movioza\People\Domain\ValueObject\PersonID;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonIDTest extends TestCase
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
    public function throwsExceptionsOnInvalidId(int $id, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new PersonID($id);
    }

    #[Test]
    #[DataProvider(methodName: 'validIds')]
    public function createsWithValidId(int $expectedId): void
    {
        $personId = new PersonID($expectedId);

        self::assertSame($expectedId, $personId->getValue());
        self::assertSame((string) $expectedId, (string) $personId);
    }

    #[Test]
    public function equalsReturnTrueForSameId(): void
    {
        $personId1 = new PersonID(1);
        $personId2 = new PersonID(1);

        self::assertTrue($personId1->equals($personId2));
    }

    #[Test]
    public function equalsReturnFalseForDifferentId(): void
    {
        $personId1 = new PersonID(1);
        $personId2 = new PersonID(2);

        self::assertFalse($personId1->equals($personId2));
    }
}
