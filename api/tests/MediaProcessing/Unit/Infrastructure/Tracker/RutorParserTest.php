<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Tracker;

use Movioza\MediaProcessing\Application\Exception\TrackerParsingFailedException;
use Movioza\MediaProcessing\Domain\Enum\DownloadSourceType;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\MediaProcessing\Infrastructure\Tracker\RutorParser;
use Movioza\MediaProcessing\Infrastructure\Tracker\Storage\TorrentFileStorageInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class RutorParserTest extends TestCase
{
    #[Test]
    public function supportsReturnTrueIfHostIsSupported(): void
    {
        $httpClient = $this->createStub(HttpClientInterface::class);
        $torrentFileStorage = $this->createStub(TorrentFileStorageInterface::class);
        $rutorParser = new RutorParser($httpClient, $torrentFileStorage, [
            'rutor.info',
            'rutor.is'
        ]);

        self::assertTrue($rutorParser->supports(new PageUrl('https://rutor.info')));
        self::assertTrue($rutorParser->supports(new PageUrl('https://rutor.is')));
    }

    #[Test]
    public function supportsReturnFalseIfHostNotSupported(): void
    {
        $httpClient = $this->createStub(HttpClientInterface::class);
        $torrentFileStorage = $this->createStub(TorrentFileStorageInterface::class);
        $rutorParser = new RutorParser($httpClient, $torrentFileStorage, [
            'rutor.info',
            'rutor.is'
        ]);

        self::assertFalse($rutorParser->supports(new PageUrl('https://rutor.com')));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function prefersMagnetLinkOverTorrentFile(): void
    {
        $trackerPageUrl = 'https://rutor.info/torrent/184627/movie';
        $magnetLink = 'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567';

        $httpClient = $this->createMock(HttpClientInterface::class);
        $torrentFileStorage = $this->createMock(TorrentFileStorageInterface::class);
        $rutorParser = new RutorParser($httpClient, $torrentFileStorage, [
            'rutor.info'
        ]);

        $response = $this->createMock(ResponseInterface::class);

        $httpClient
            ->expects(self::once())
            ->method('request')
            ->with(Request::METHOD_GET, $trackerPageUrl, [])
            ->willReturn($response);

        $response
            ->expects(self::once())
            ->method('getContent')
            ->willReturn(<<<HTML
            <div id="download">
                <a href="$magnetLink">magnet</a>
            </div>
            HTML);

        $torrentFileStorage
            ->expects(self::never())
            ->method('save');

        $parsedDownloadSource = $rutorParser->parse(new PageUrl($trackerPageUrl));

        self::assertSame(DownloadSourceType::MAGNET, $parsedDownloadSource->type);
        self::assertSame($magnetLink, $parsedDownloadSource->source);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function downloadsTorrentFileWhenMagnetLinkIsMissing(): void
    {
        $trackerPageUrl = 'https://rutor.info/torrent/184627/movie';
        $torrentFileContent = 'test-torrent-content';
        $storedPath = '/tmp/614489.torrent';

        $httpClient = $this->createMock(HttpClientInterface::class);
        $trackerPageResponse = $this->createMock(ResponseInterface::class);
        $torrentFileResponse = $this->createMock(ResponseInterface::class);
        $torrentFileStorage = $this->createMock(TorrentFileStorageInterface::class);

        $httpClient
            ->expects(self::exactly(2))
            ->method('request')
            ->willReturnMap([
                [Request::METHOD_GET, $trackerPageUrl, [], $trackerPageResponse],
                [Request::METHOD_GET, 'https://rutor.info/download/1234', [], $torrentFileResponse]
            ]);

        $trackerPageResponse
            ->expects(self::once())
            ->method('getContent')
            ->willReturn(<<<HTML
            <div id="download">
                <a href="//rutor.info/download/1234">magnet</a>
            </div>
            HTML);

        $torrentFileResponse
            ->expects(self::once())
            ->method('getContent')
            ->willReturn($torrentFileContent);

        $torrentFileStorage
            ->expects(self::once())
            ->method('save')
            ->with($torrentFileContent)
            ->willReturn($storedPath);

        $rutorParser = new RutorParser($httpClient, $torrentFileStorage, [
            'rutor.info'
        ]);

        $parsedDownloadSource = $rutorParser->parse(new PageUrl($trackerPageUrl));

        self::assertSame(DownloadSourceType::TORRENT, $parsedDownloadSource->type);
        self::assertSame($storedPath, $parsedDownloadSource->source);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function throwsExceptionWhenIsNoLinkAtAll(): void
    {
        $trackerPageUrl = 'https://rutor.info/torrent/184627/movie';

        $httpClient = $this->createMock(HttpClientInterface::class);
        $trackerPageResponse = $this->createMock(ResponseInterface::class);
        $torrentFileStorage = $this->createMock(TorrentFileStorageInterface::class);

        $httpClient
            ->expects(self::once())
            ->method('request')
            ->with(Request::METHOD_GET, $trackerPageUrl, [])
            ->willReturn($trackerPageResponse);

        $trackerPageResponse
            ->expects(self::once())
            ->method('getContent')
            ->willReturn(<<<HTML
            <div id="download"></div>
            HTML);

        $torrentFileStorage
            ->expects(self::never())
            ->method('save');

        $rutorParser = new RutorParser($httpClient, $torrentFileStorage, [
            'rutor.info'
        ]);

        self::expectException(TrackerParsingFailedException::class);
        self::expectExceptionMessage('Tracker page contains no supported download source.');

        $rutorParser->parse(new PageUrl($trackerPageUrl));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function throwsExceptionWhenIsNoCorrectLink(): void
    {
        $trackerPageUrl = 'https://rutor.info/torrent/184627/movie';

        $httpClient = $this->createMock(HttpClientInterface::class);
        $trackerPageResponse = $this->createMock(ResponseInterface::class);
        $torrentFileStorage = $this->createMock(TorrentFileStorageInterface::class);

        $httpClient
            ->expects(self::once())
            ->method('request')
            ->with(Request::METHOD_GET, $trackerPageUrl, [])
            ->willReturn($trackerPageResponse);

        $trackerPageResponse
            ->expects(self::once())
            ->method('getContent')
            ->willReturn(<<<HTML
            <div id="download">
                <a href="https://example.com">torrent file</a>
            </div>
            HTML);

        $torrentFileStorage
            ->expects(self::never())
            ->method('save');

        $rutorParser = new RutorParser($httpClient, $torrentFileStorage, [
            'rutor.info'
        ]);

        self::expectException(TrackerParsingFailedException::class);
        self::expectExceptionMessage('Tracker page contains no supported download source.');

        $rutorParser->parse(new PageUrl($trackerPageUrl));
    }
}
