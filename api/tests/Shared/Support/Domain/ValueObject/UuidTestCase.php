<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Support\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

abstract class UuidTestCase extends TestCase
{
    abstract protected function valueObject(): string;

    protected static function emptyMessage(): string
    {
        return 'UUID cannot be empty.';
    }

    protected static function invalidMessage(): string
    {
        return 'Invalid UUID.';
    }

    protected static function controlMessage(): string
    {
        return 'UUID cannot contain control characters.';
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidIds(): iterable
    {
        $uuid = '0190b185-5d43-7d40-b3c8-9f6bdecedec4';
        $emptyMessage = static::emptyMessage();
        $invalidMessage = static::invalidMessage();
        $controlMessage = self::controlMessage();

        yield 'empty string' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab' => ["\t", $emptyMessage];
        yield 'newline' => ["\n", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield 'arbitrary string' => ['image-123', $invalidMessage];

        // Other fields remain valid to isolate the version restriction.
        foreach ([0, 1, 2, 3, 4, 5, 6, 8, 9] as $version) {
            yield "unsupported version $version" => [
                sprintf('0190b185-5d43-%sd40-b3c8-9f6bdecedec4', $version),
                $invalidMessage
            ];
        }

        yield 'reserved version f' => ['0190b185-5d43-fd40-b3c8-9f6bdecedec4', $invalidMessage];

        yield 'Nil UUID' => ['00000000-0000-0000-0000-000000000000', $invalidMessage];
        yield 'Max UUID' => ['ffffffff-ffff-ffff-ffff-ffffffffffff', $invalidMessage];
        yield 'uppercase Max UUID' => ['FFFFFFFF-FFFF-FFFF-FFFF-FFFFFFFFFFFF', $invalidMessage];

        // Malformed inputs also use version 7 to isolate format validation.
        yield 'missing hyphens' => [str_replace('-', '', $uuid), $invalidMessage];
        yield 'short group' => ['0190b185-5d43-7d4-b3c8-9f6bdecedec4', $invalidMessage];
        yield 'long group' => ['0190b185-5d43-7d400-b3c8-9f6bdecedec4', $invalidMessage];
        yield 'non-hexadecimal character' => ['g190b185-5d43-7d40-b3c8-9f6bdecedec4', $invalidMessage];
        yield 'unsupported variant 7' => ['0190b185-5d43-7d40-73c8-9f6bdecedec4', $invalidMessage];
        yield 'unsupported variant c' => ['0190b185-5d43-7d40-c3c8-9f6bdecedec4', $invalidMessage];
        yield 'unsupported variant f' => ['0190b185-5d43-7d40-f3c8-9f6bdecedec4', $invalidMessage];

        yield 'leading space' => [" $uuid", $invalidMessage];
        yield 'trailing space' => ["$uuid ", $invalidMessage];
        yield 'trailing newline' => ["$uuid\n", $controlMessage];
        yield 'trailing null byte' => ["$uuid\0", $controlMessage];
        yield 'extra character' => [sprintf('%s0', $uuid), $invalidMessage];
        yield 'braces' => [sprintf('{%s}', $uuid), $invalidMessage];
        yield 'URN representation' => ["urn:uuid:$uuid", $invalidMessage];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validIds(): iterable
    {
        yield 'v7 variant digit 8' => ['0190b185-5d43-7d40-83c8-9f6bdecedec4'];
        yield 'v7 variant digit 9' => ['0190b185-5d43-7d40-93c8-9f6bdecedec4'];
        yield 'v7 variant digit a' => ['0190b185-5d43-7d40-a3c8-9f6bdecedec4'];
        yield 'v7 variant digit b' => ['0190b185-5d43-7d40-b3c8-9f6bdecedec4'];
        yield 'uppercase v7' => ['0190B185-5D43-7D40-B3C8-9F6BDECEDEC4'];
        yield 'mixed-case v7' => ['0190b185-5D43-7d40-b3C8-9F6bdecedEc4'];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidIds')]
    public function throwsExceptionOnInvalidId(string $id, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new ($this->valueObject())($id);
    }

    #[Test]
    #[DataProvider(methodName: 'validIds')]
    public function createsWithValidId(string $id): void
    {
        $vo = new ($this->valueObject())($id);
        $expectedId = strtolower($id);

        self::assertSame($expectedId, $vo->getValue());
        self::assertSame($expectedId, (string) $vo);
    }

    #[Test]
    public function equalsReturnTrueForSameId(): void
    {
        $firstVo = new ($this->valueObject())('0190b185-5d43-7d40-83c8-9f6bdecedec4');
        $secondsVo = new ($this->valueObject())('0190b185-5d43-7d40-83c8-9f6bdecedec4');

        self::assertTrue($firstVo->equals($secondsVo));
    }

    public function equalsReturnTrueForIdsWithDifferentCase(): void
    {
        $firstVo = new ($this->valueObject())('0190b185-5d43-7d40-83c8-9f6bdecedec4');
        $secondsVo = new ($this->valueObject())('0190b185-5D43-7d40-b3C8-9F6bdecedEc4');

        self::assertTrue($firstVo->equals($secondsVo));
    }

    #[Test]
    public function equalsReturnFalseForDifferentIds(): void
    {
        $firstVo = new ($this->valueObject())('0190b185-5d43-7d40-83c8-9f6bdecedec4');
        $secondsVo = new ($this->valueObject())('0190b185-5D43-7d40-b3C8-9F6bdecedEc3');

        self::assertFalse($firstVo->equals($secondsVo));
    }
}
