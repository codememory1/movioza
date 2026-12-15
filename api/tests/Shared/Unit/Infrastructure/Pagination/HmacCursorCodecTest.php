<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Pagination;

use InvalidArgumentException;
use JsonException;
use Movioza\Shared\Application\Exception\InvalidCursorPaginationException;
use Movioza\Shared\Infrastructure\Pagination\HmacCursorCodec;
use Movioza\Tests\Shared\Support\OtherScopeTestCursorPosition;
use Movioza\Tests\Shared\Support\TestCursorPosition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HmacCursorCodecTest extends TestCase
{
    private const string SECRET = 'test_secret';

    private HmacCursorCodec $cursorCodec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cursorCodec = new HmacCursorCodec(self::SECRET);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCursors(): iterable
    {
        yield 'empty string' => [''];
        yield 'spaces' => ['   '];
        yield 'NUL symbol' => ["\0"];
        yield 'missing separator' => ['abc'];
        yield 'empty payload' => ['.YWJj'];
        yield 'empty signature' => ['YWJj.'];
        yield 'extra separator' => ['YWJj.YWJj.YWJj'];
        yield 'invalid payload characters' => ['*.YWJj'];
        yield 'invalid signature characters' => ['YWJj.*'];
        yield 'padded payload' => ['YWJj=.YWJj'];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidCursors')]
    public function throwsExceptionOnInvalidCursor(string $cursor): void
    {
        $this->expectException(InvalidCursorPaginationException::class);

        $this->cursorCodec->decode($cursor, TestCursorPosition::class);
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function encodeReturnRequiredFormat(): void
    {
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $parts = explode('.', $cursor);

        self::assertCount(2, $parts);

        $decodedPayload = $this->decodeBase64($parts[0]);
        $decodedSignature = $this->decodeBase64($parts[1]);

        self::assertSame($parts[0], $this->encodeBase64($decodedPayload));
        self::assertSame($parts[1], $this->encodeBase64($decodedSignature));
        self::assertIsArray(json_decode($decodedPayload, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function encodePayloadContainsCorrectData(): void
    {
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $parts = explode('.', $cursor);

        $payload = json_decode($this->decodeBase64($parts[0]), true);

        self::assertArrayHasKey('scope', $payload);
        self::assertArrayHasKey('position', $payload);
        self::assertArrayHasKey('last_id', $payload['position']);
        self::assertSame('tests', $payload['scope']);
        self::assertSame(1, $payload['position']['last_id']);
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function encodeContainsValidSignature(): void
    {
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $parts = explode('.', $cursor);
        $expectedSignature = hash_hmac('sha256', $this->decodeBase64($parts[0]), self::SECRET, true);

        self::assertTrue(hash_equals($expectedSignature, $this->decodeBase64($parts[1])));
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function throwsExceptionWhenPositionIsNotClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected a concrete class implementing CursorPositionInterface.');

        $this->cursorCodec->decode(
            $this->cursorCodec->encode(new TestCursorPosition(1)),
            'Failed position'
        );
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function throwsExceptionWhenPositionClassDoesNotImplementRequiredInterface(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected a concrete class implementing CursorPositionInterface.');

        $position = new class {};

        $this->cursorCodec->decode(
            $this->cursorCodec->encode(new TestCursorPosition(1)),
            $position::class
        );
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function decodeReturnCorrectPosition(): void
    {
        $inputPosition = new TestCursorPosition(1);
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $outputPosition = $this->cursorCodec->decode($cursor, TestCursorPosition::class);

        self::assertInstanceOf(TestCursorPosition::class, $outputPosition);
        self::assertSame($inputPosition->toArray(), $outputPosition->toArray());
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function throwsExceptionIfInvalidSignature(): void
    {
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $parts = explode('.', $cursor);

        $this->expectException(InvalidCursorPaginationException::class);

        $this->cursorCodec->decode(sprintf('%s.invalid_signature', $parts[0]), TestCursorPosition::class);
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function throwsExceptionIfSignatureFromAnotherCursor(): void
    {
        $firstCursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $secondCursor = $this->cursorCodec->encode(new TestCursorPosition(2));

        $firstCursorParts = explode('.', $firstCursor);
        $secondCursorParts = explode('.', $secondCursor);

        $this->expectException(InvalidCursorPaginationException::class);

        $this->cursorCodec->decode(
            sprintf('%s.%s', $firstCursorParts[0], $secondCursorParts[1]),
            TestCursorPosition::class
        );
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function throwsExceptionIfInvalidScope(): void
    {
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));

        $this->expectException(InvalidCursorPaginationException::class);

        $this->cursorCodec->decode($cursor, OtherScopeTestCursorPosition::class);
    }

    /**
     * @throws JsonException
     */
    #[Test]
    public function throwExceptionIfPayloadChanged(): void
    {
        $cursor = $this->cursorCodec->encode(new TestCursorPosition(1));
        $signature = explode('.', $cursor)[1];
        $encodedPayload = $this->encodeBase64(json_encode([
            'scope' => 'tests',
            'position' => [
                'last_id' => 2
            ]
        ]));

        $this->expectException(InvalidCursorPaginationException::class);

        $this->cursorCodec->decode(
            sprintf('%s.%s', $encodedPayload, $signature),
            TestCursorPosition::class
        );
    }

    private function encodeBase64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decodeBase64(string $base64): string
    {
        return base64_decode(strtr($base64, '-_', '+/'), true);
    }
}
