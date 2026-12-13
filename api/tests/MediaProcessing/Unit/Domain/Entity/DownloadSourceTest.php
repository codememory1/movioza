<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\Entity;

use DateTimeImmutable;
use InvalidArgumentException;
use Movioza\MediaProcessing\Domain\Entity\DownloadSource;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Enum\DownloadSourceType;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DownloadSourceTest extends TestCase
{
    private MediaSource $mediaSource;
    private DateTimeImmutable $createdAt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createdAt = new DateTimeImmutable('2026-12-13T00:00:00+00:00');

        $this->mediaSource = new MediaSource(
            new MediaSourceID(1),
            new MediaID(2),
            new PageUrl('https://example.com/torrent/1'),
            $this->createdAt
        );
    }

    /**
     * @return iterable<string, array{DownloadSourceType, string}>
     */
    public static function validSources(): iterable
    {
        yield 'magnet link' => [
            DownloadSourceType::MAGNET,
            'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567',
        ];

        yield 'torrent file path' => [
            DownloadSourceType::TORRENT,
            '/var/torrents/movie.torrent',
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSources(): iterable
    {
        yield 'empty string' => [''];
        yield 'spaces' => ['   '];
        yield 'tab' => ["\t"];
        yield 'newline' => ["\n"];
        yield 'carriage return' => ["\r"];
        yield 'null byte' => ["\0"];
        yield 'vertical tab' => ["\v"];
        yield 'mixed whitespace' => [" \t\r\n\0\v "];
    }

    #[Test]
    #[DataProvider('validSources')]
    public function createsDownloadSourceAndPreservesArguments(DownloadSourceType $type, string $source): void
    {
        $id = new DownloadSourceID(10);

        $downloadSource = new DownloadSource(
            $id,
            $this->mediaSource,
            $type,
            $source,
            $this->createdAt
        );

        self::assertSame($id, $downloadSource->getId());
        self::assertSame($this->mediaSource, $downloadSource->getMediaSource());
        self::assertSame($type, $downloadSource->getType());
        self::assertSame($source, $downloadSource->getSource());
        self::assertSame($this->createdAt, $downloadSource->getCreatedAt());
    }

    #[Test]
    #[DataProvider('invalidSources')]
    public function throwsExceptionWhenSourceIsBlank(string $source): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Download source cannot be empty.');

        new DownloadSource(
            new DownloadSourceID(10),
            $this->mediaSource,
            DownloadSourceType::MAGNET,
            $source,
            $this->createdAt
        );
    }
}
