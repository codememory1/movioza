<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Slug;

use Movioza\Shared\Infrastructure\Slug\CocurSlugGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CocurSlugGeneratorTest extends TestCase
{
    private CocurSlugGenerator $slugify;

    protected function setUp(): void
    {
        parent::setUp();

        $this->slugify = new CocurSlugGenerator();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cases(): iterable
    {
        yield 'uppercase letters' => ['MOVIE', 'movie'];
        yield 'spaces between words' => ['The Dark Knight', 'the-dark-knight'];
        yield 'punctuation' => ['Hello, World!', 'hello-world'];
        yield 'surrounding whitespace' => ['  Hello World  ', 'hello-world'];
        yield 'repeated separators' => ['hello---world', 'hello-world'];
        yield 'underscore' => ['hello_world', 'hello-world'];
        yield 'digits' => ['Movie 2026', 'movie-2026'];
        yield 'diacritics' => ['Crème brûlée', 'creme-brulee'];
        yield 'Cyrillic' => ['Привет, мир!', 'privet-mir'];
        yield 'default German transliteration' => ['Fähre', 'faehre'];
        yield 'emoji' => ['Movie 😀 Trailer', 'movie-trailer'];
        yield 'existing slug' => ['my-movie-2026', 'my-movie-2026'];
        yield 'empty string' => ['', ''];
        yield 'whitespace only' => [" \t\r\n ", ''];
        yield 'punctuation only' => ['!!!', ''];
    }

    #[Test]
    #[DataProvider(methodName: 'cases')]
    public function generatedWithExpectedSlug(string $text, string $expectedSlug): void
    {
        self::assertSame($expectedSlug, $this->slugify->generate($text));
    }
}
