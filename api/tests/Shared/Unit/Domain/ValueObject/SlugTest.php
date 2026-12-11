<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use Movioza\Shared\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSlugs(): iterable
    {
        $emptyMessage = 'Slug cannot be empty';
        $tooLongMessage = 'Slug must not exceed 280 characters.';
        $formatMessage = 'Slug must contain lowercase Latin letters, digits and single hyphens between parts.';

        yield 'empty string' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab only' => ["\t", $emptyMessage];
        yield 'newline only' => ["\n", $emptyMessage];
        yield 'carriage return only' => ["\r", $emptyMessage];
        yield 'null byte only' => ["\0", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield 'exceeds maximum length' => [str_repeat('a', 281), $tooLongMessage];
        yield 'uppercase letter' => ['Movie', $formatMessage];
        yield 'non-Latin letters' => ['фильм', $formatMessage];
        yield 'leading space' => [' movie', $formatMessage];
        yield 'trailing space' => ['movie ', $formatMessage];
        yield 'space between parts' => ['my movie', $formatMessage];
        yield 'leading hyphen' => ['-movie', $formatMessage];
        yield 'trailing hyphen' => ['movie-', $formatMessage];
        yield 'consecutive hyphens' => ['my--movie', $formatMessage];
        yield 'hyphen only' => ['-', $formatMessage];
        yield 'underscore' => ['my_movie', $formatMessage];
        yield 'punctuation' => ['movie!', $formatMessage];
        yield 'path separator' => ['my/movie', $formatMessage];
        yield 'tab inside slug' => ["my\tmovie", $formatMessage];
        yield 'newline inside slug' => ["my\nmovie", $formatMessage];
        yield 'carriage return inside slug' => ["my\rmovie", $formatMessage];
        yield 'null byte inside slug' => ["my\0movie", $formatMessage];
        yield 'trailing newline' => ["movie\n", $formatMessage];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validSlugs(): iterable
    {
        yield 'single letter' => ['a'];
        yield 'single digit' => ['1'];
        yield 'lowercase letters' => ['movie'];
        yield 'digits only' => ['123'];
        yield 'letters and digits' => ['movie2026'];
        yield 'hyphen between parts' => ['my-movie'];
        yield 'multiple parts' => ['my-movie-2026'];
        yield 'maximum length' => [str_repeat('a', 280)];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidSlugs')]
    public function throwsExceptionOnInvalidSlug(string $expectedSlug, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new Slug($expectedSlug);
    }

    #[Test]
    #[DataProvider(methodName: 'validSlugs')]
    public function createsValidSlug(string $expectedSlug): void
    {
        $slug = new Slug($expectedSlug);

        self::assertSame($expectedSlug, $slug->getValue());
        self::assertSame($expectedSlug, (string) $slug);
    }

    #[Test]
    public function equalsReturnTrueForSameSlug(): void
    {
        $slug1 = new Slug('movie');
        $slug2 = new Slug('movie');

        self::assertTrue($slug1->equals($slug2));
    }

    #[Test]
    public function equalsReturnFalseForDifferentSlug(): void
    {
        $slug1 = new Slug('movie');
        $slug2 = new Slug('series');

        self::assertFalse($slug1->equals($slug2));
    }
}
