<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValueObjectTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidLeaseTokens(): iterable
    {
        $token = '0123456789abcdef0123456789abcdef';
        $emptyMessage = 'Lease token cannot be empty.';
        $invalidMessage = 'Lease token must contain exactly 32 lowercase hexadecimal characters.';

        yield 'empty string' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab only' => ["\t", $emptyMessage];
        yield 'newline only' => ["\n", $emptyMessage];
        yield 'carriage return only' => ["\r", $emptyMessage];
        yield 'null byte only' => ["\0", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield '31 characters' => [str_repeat('a', 31), $invalidMessage];
        yield '33 characters' => [str_repeat('a', 33), $invalidMessage];
        yield 'uppercase letters' => [str_repeat('A', 32), $invalidMessage];
        yield 'mixed case' => ['0123456789abcdeF0123456789abcdef', $invalidMessage];
        yield 'non-hexadecimal letter' => [str_repeat('a', 31) . 'g', $invalidMessage];
        yield 'hyphen' => [str_repeat('a', 15) . '-' . str_repeat('a', 16), $invalidMessage];
        yield 'underscore' => [str_repeat('a', 15) . '_' . str_repeat('a', 16), $invalidMessage];
        yield 'embedded space' => [str_repeat('a', 15) . ' ' . str_repeat('a', 16), $invalidMessage];
        yield 'embedded tab' => [str_repeat('a', 15) . "\t" . str_repeat('a', 16), $invalidMessage];
        yield 'embedded newline' => [str_repeat('a', 15) . "\n" . str_repeat('a', 16), $invalidMessage];
        yield 'embedded null byte' => [str_repeat('a', 15) . "\0" . str_repeat('a', 16), $invalidMessage];
        yield 'multibyte characters' => [str_repeat('я', 32), $invalidMessage];
        yield 'leading space' => [' ' . $token, $invalidMessage];
        yield 'trailing space' => [$token . ' ', $invalidMessage];
        yield 'trailing newline' => [$token . "\n", $invalidMessage];
        yield 'trailing null byte' => [$token . "\0", $invalidMessage];
        yield 'hexadecimal prefix' => ['0x' . $token, $invalidMessage];
        yield 'UUID representation' => ['0190b185-5d43-7d40-b3c8-9f6bdecedec4', $invalidMessage];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validLeaseTokens(): iterable
    {
        yield 'zeros only' => [str_repeat('0', 32)];
        yield 'digits only' => [str_repeat('12345678', 4)];
        yield 'first hexadecimal letter' => [str_repeat('a', 32)];
        yield 'last hexadecimal letter' => [str_repeat('f', 32)];
        yield 'lowercase letters only' => [str_repeat('abcdefab', 4)];
        yield 'all hexadecimal characters' => ['0123456789abcdef0123456789abcdef'];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidLeaseTokens')]
    public function throwsExceptionOnInvalidLeaseToken(string $leaseToken, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new LeaseToken($leaseToken);
    }

    #[Test]
    #[DataProvider(methodName: 'validLeaseTokens')]
    public function createsWithValidLeaseToken(string $expectedLeaseToken): void
    {
        $leaseToken = new LeaseToken($expectedLeaseToken);

        self::assertSame($expectedLeaseToken, $leaseToken->getValue());
        self::assertSame($expectedLeaseToken, (string) $leaseToken);
    }

    #[Test]
    public function equalsReturnTrueForSameLeaseToken(): void
    {
        $firstLeaseToken = new LeaseToken('0123456789abcdef0123456789abcdef');
        $secondLeaseToken = new LeaseToken('0123456789abcdef0123456789abcdef');

        self::assertTrue($firstLeaseToken->equals($secondLeaseToken));
    }

    #[Test]
    public function equalsReturnFalseForDifferentLeaseToken(): void
    {
        $firstLeaseToken = new LeaseToken('0123456789abcdef0123456789abcdef');
        $secondLeaseToken = new LeaseToken('0123456789abcdef0123456789abcdec');

        self::assertFalse($firstLeaseToken->equals($secondLeaseToken));
    }
}
