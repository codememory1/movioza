<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Tracker;

use Movioza\MediaProcessing\Application\Exception\TrackerParsingFailedException;
use Movioza\MediaProcessing\Application\Tracker\TrackerParserInterface;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\MediaProcessing\Infrastructure\Tracker\TrackerParserRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TrackerParserRegistryTest extends TestCase
{
    #[Test]
    public function throwsExceptionWhenNoSupportedParser(): void
    {
        self::expectException(TrackerParsingFailedException::class);
        self::expectExceptionMessage('Tracker page contains no supported download source.');

        new TrackerParserRegistry([])->get(new PageUrl('https://example.com/torrent/184627/movie'));
    }

    #[Test]
    public function getReturnCorrectParser(): void
    {
        $trackerPageUrl = new PageUrl('https://example.com/torrent/184627/movie');

        $firstParser = $this->createMock(TrackerParserInterface::class);
        $secondParser = $this->createMock(TrackerParserInterface::class);
        $thirdParser = $this->createMock(TrackerParserInterface::class);

        $firstParser
            ->expects(self::once())
            ->method('supports')
            ->with($trackerPageUrl)
            ->willReturn(false);

        $secondParser
            ->expects(self::once())
            ->method('supports')
            ->with($trackerPageUrl)
            ->willReturn(true);

        $thirdParser
            ->expects(self::never())
            ->method('supports');

        $registry = new TrackerParserRegistry([
            $firstParser,
            $secondParser,
            $thirdParser
        ]);

        self::assertSame($secondParser, $registry->get($trackerPageUrl));
    }
}
