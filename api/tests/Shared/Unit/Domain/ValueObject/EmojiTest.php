<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use Movioza\Shared\Domain\ValueObject\Emoji;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EmojiTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidEmojis(): iterable
    {
        $emptyMessage = 'Emoji cannot be empty.';
        $formatMessage = 'Value must contain exactly one valid emoji.';
        $tooLongMessage = 'Emoji cannot be longer than 32 characters.';

        yield 'empty string' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab only' => ["\t", $emptyMessage];
        yield 'newline only' => ["\n", $emptyMessage];
        yield 'carriage return only' => ["\r", $emptyMessage];
        yield 'null byte only' => ["\0", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield 'plain text' => ['movie', $formatMessage];
        yield 'ASCII emoticon' => [':)', $formatMessage];
        yield 'single letter' => ['A', $formatMessage];
        yield 'single digit' => ['1', $formatMessage];
        yield 'two emojis' => ['😀😀', $formatMessage];
        yield 'emojis separated by space' => ['😀 😃', $formatMessage];
        yield 'text before emoji' => ['text😀', $formatMessage];
        yield 'text after emoji' => ['😀text', $formatMessage];
        yield 'leading space' => [' 😀', $formatMessage];
        yield 'trailing space' => ['😀 ', $formatMessage];
        yield 'tab before emoji' => ["\t😀", $formatMessage];
        yield 'trailing newline' => ["😀\n", $formatMessage];
        yield 'null byte after emoji' => ["😀\0", $formatMessage];
        yield 'incomplete ZWJ sequence' => ["👩\u{200D}", $formatMessage];
        yield 'invalid UTF-8' => ["\xC3\x28", $formatMessage];
        yield 'length boundary with multiple emojis' => [str_repeat('😀', 32), $formatMessage];
        yield 'exceeds maximum length' => [str_repeat('😀', 33), $tooLongMessage];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validEmojis(): iterable
    {
        yield 'single emoji' => ['😀'];
        yield 'skin tone modifier' => ['👍🏽'];
        yield 'variation selector' => ['❤️'];
        yield 'country flag' => ['🇬🇪'];
        yield 'ZWJ family' => ['👨‍👩‍👧‍👦'];
        yield 'profession with skin tone' => ['👩🏽‍💻'];
        yield 'keycap sequence' => ['1️⃣'];
        yield 'rainbow flag' => ['🏳️‍🌈'];
        yield 'sequence longer than 32 bytes' => ['👩🏽‍❤️‍💋‍👨🏻'];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidEmojis')]
    public function throwExceptionForInvalidEmojis(string $expectedEmoji, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new Emoji($expectedEmoji);
    }

    #[Test]
    #[DataProvider(methodName: 'validEmojis')]
    public function createsValidEmojis(string $expectedEmoji): void
    {
        $emoji = new Emoji($expectedEmoji);

        self::assertSame($expectedEmoji, $emoji->getValue());
        self::assertSame($expectedEmoji, (string) $emoji);
    }

    #[Test]
    public function equalsReturnTrueForSameEmoji(): void
    {
        $emoji1 = new Emoji('😀');
        $emoji2 = new Emoji('😀');

        self::assertTrue($emoji1->equals($emoji2));
    }

    #[Test]
    public function equalsReturnFalseForDifferentEmoji(): void
    {
        $emoji1 = new Emoji('😀');
        $emoji2 = new Emoji('👍🏽');

        self::assertFalse($emoji1->equals($emoji2));
    }
}
