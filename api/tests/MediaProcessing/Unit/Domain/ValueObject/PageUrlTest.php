<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPageUrls(): iterable
    {
        $emptyMessage = 'Page url cannot be empty';
        $invalidMessage = 'Page URL must be a valid URL.';
        $tooLongMessage = 'Page URL cannot be longer than 1024 characters.';
        $prefix = 'https://example.com/';

        yield 'empty string' => ['', $emptyMessage];
        yield 'spaces' => ['   ', $emptyMessage];
        yield 'tab' => ["\t", $emptyMessage];
        yield 'newline' => ["\n", $emptyMessage];
        yield 'carriage return' => ["\r", $emptyMessage];
        yield 'null byte' => ["\0", $emptyMessage];
        yield 'mixed whitespace' => [" \t\r\n ", $emptyMessage];
        yield 'arbitrary string' => ['not-a-url', $invalidMessage];
        yield 'missing scheme' => ['example.com/page', $invalidMessage];
        yield 'relative URL' => ['/page/123', $invalidMessage];
        yield 'scheme-relative URL' => ['//example.com/page', $invalidMessage];
        yield 'missing scheme slashes' => ['http:example.com', $invalidMessage];
        yield 'missing host' => ['https:///page', $invalidMessage];
        yield 'empty host' => ['https://', $invalidMessage];
        yield 'space in host' => ['https://exam ple.com/page', $invalidMessage];
        yield 'space in path' => ['https://example.com/some page', $invalidMessage];
        yield 'leading space' => [' https://example.com/page', $invalidMessage];
        yield 'trailing space' => ['https://example.com/page ', $invalidMessage];
        yield 'trailing newline' => ["https://example.com/page\n", $invalidMessage];
        yield 'embedded null byte' => ["https://example.com/pa\0ge", $invalidMessage];
        yield 'invalid port' => ['https://example.com:abc/page', $invalidMessage];
        yield 'port above maximum' => ['https://example.com:65536/page', $invalidMessage];
        yield 'unencoded IDN hostname' => ['https://пример.рф/page', $invalidMessage];
        yield '1025 characters' => [
            $prefix . str_repeat('a', 1025 - strlen($prefix)),
            $tooLongMessage,
        ];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validPageUrls(): iterable
    {
        $prefix = 'https://example.com/';

        yield 'HTTP' => ['http://example.com'];
        yield 'HTTPS' => ['https://example.com'];
        yield 'trailing slash' => ['https://example.com/'];
        yield 'page path' => ['https://example.com/page/123'];
        yield 'subdomain' => ['https://tracker.example.com/page/123'];
        yield 'query string' => ['https://example.com/viewtopic.php?t=123'];
        yield 'multiple query parameters' => ['https://example.com/search?q=movie&page=2'];
        yield 'fragment' => ['https://example.com/page/123#details'];
        yield 'explicit port' => ['https://example.com:8443/page/123'];
        yield 'IPv4 host' => ['http://192.0.2.1/page/123'];
        yield 'IPv6 host' => ['http://[2001:db8::1]/page/123'];
        yield 'percent-encoded space' => ['https://example.com/some%20page'];
        yield 'punycode hostname' => ['https://xn--e1afmkfd.xn--p1ai/page'];
        yield '1023 characters' => [
            $prefix . str_repeat('a', 1023 - strlen($prefix)),
        ];
        yield '1024 characters' => [
            $prefix . str_repeat('a', 1024 - strlen($prefix)),
        ];
    }

    #[Test]
    #[DataProvider(methodName: 'invalidPageUrls')]
    public function throwsExceptionOnInvalidPageUrl(string $pageUrl, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidValueObjectException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        new PageUrl($pageUrl);
    }

    #[Test]
    #[DataProvider(methodName: 'validPageUrls')]
    public function createsWithValidPageUrl(string $expectedPageUrl): void
    {
        $pageUrl = new PageUrl($expectedPageUrl);

        self::assertSame($expectedPageUrl, $pageUrl->getValue());
        self::assertSame($expectedPageUrl, (string) $pageUrl);
    }

    #[Test]
    public function equalsReturnTrueForSamePageUrl(): void
    {
        $firstPageUrl = new PageUrl('https://example.com/test');
        $secondPageUrl = new PageUrl('https://example.com/test');

        self::assertTrue($firstPageUrl->equals($secondPageUrl));
    }

    #[Test]
    public function equalsReturnFalseForDifferentPageUrl(): void
    {
        $firstPageUrl = new PageUrl('https://example.com/frist');
        $secondPageUrl = new PageUrl('https://example.com/second');

        self::assertFalse($firstPageUrl->equals($secondPageUrl));
    }
}
