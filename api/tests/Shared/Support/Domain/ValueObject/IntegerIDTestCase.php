<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Support\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

abstract class IntegerIDTestCase extends TestCase
{
    abstract protected function getValueObject(): string;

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

        new ($this->getValueObject())($id);
    }

    #[Test]
    #[DataProvider(methodName: 'validIds')]
    public function createsWithValidId(int $expectedId): void
    {
        $vo = new ($this->getValueObject())($expectedId);

        self::assertSame($expectedId, $vo->getValue());
        self::assertSame((string) $expectedId, (string) $vo);
    }

    #[Test]
    public function equalsReturnTrueForSameId(): void
    {
        $firstVo = new ($this->getValueObject())(1);
        $secondVo = new ($this->getValueObject())(1);

        self::assertTrue($firstVo->equals($secondVo));
    }

    #[Test]
    public function equalsReturnFalseForDifferentId(): void
    {
        $firstVo = new ($this->getValueObject())(1);
        $secondVo = new ($this->getValueObject())(2);

        self::assertFalse($firstVo->equals($secondVo));
    }
}
