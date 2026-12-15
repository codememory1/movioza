<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Tracker;

use Movioza\MediaProcessing\Application\Exception\TrackerParsingFailedException;
use Movioza\MediaProcessing\Application\Tracker\ParsedDownloadSource;
use Movioza\MediaProcessing\Application\Tracker\TrackerParserInterface;
use Movioza\MediaProcessing\Domain\Enum\DownloadSourceType;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\MediaProcessing\Infrastructure\Tracker\Storage\TorrentFileStorageInterface;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class RutorParser implements TrackerParserInterface
{
    private const array SCHEMES = ['http', 'https'];

    /**
     * @param list<string> $supportedHosts
     */
    public function __construct(
        private HttpClientInterface $client,
        private TorrentFileStorageInterface $torrentFileStorage,
        private array $supportedHosts
    ) {
    }

    public function supports(PageUrl $pageUrl): bool
    {
        $parts = parse_url($pageUrl->getValue());

        if ($parts === false) {
            return false;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));

        return in_array($scheme, self::SCHEMES, true)
            && in_array($host, $this->supportedHosts, true);
    }

    /**
     * Prefers a magnet link and falls back to downloading and saving a local torrent file.
     *
     * @throws RuntimeException When the page has no supported download source.
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function parse(PageUrl $pageUrl): ParsedDownloadSource
    {
        $content = $this->request($pageUrl->getValue());
        $magnetLink = $this->getMagnetLink($content);

        if ($magnetLink !== null) {
            return new ParsedDownloadSource(DownloadSourceType::MAGNET, $magnetLink);
        }

        $linkToDownloadTorrentFile = $this->getDownloadLinkForTorrentFile($content);

        if ($linkToDownloadTorrentFile !== null) {
            $torrentFile = $this->downloadTorrentFile($linkToDownloadTorrentFile);

            if ($torrentFile !== null) {
                return new ParsedDownloadSource(DownloadSourceType::TORRENT, $torrentFile);
            }
        }

        throw new TrackerParsingFailedException('Tracker page contains no supported download source.');
    }

    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    private function request(string $url): string
    {
        return $this->client->request(Request::METHOD_GET, $url)->getContent();
    }

    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    private function getMagnetLink(string $content): ?string
    {
        $crawler = new Crawler($content);
        $links = $crawler->filter('#download a');

        if ($links->count() <= 0) {
            return null;
        }

        for ($i = 0; $i < $links->count(); $i++) {
            $href = $links->eq($i)->attr('href');

            if ($href !== null && $this->isMagnetLink($href)) {
                return $href;
            }
        }

        return null;
    }

    private function getDownloadLinkForTorrentFile(string $content): ?string
    {
        $crawler = new Crawler($content);
        $links = $crawler->filter('#download a');

        if ($links->count() <= 0) {
            return null;
        }

        for ($i = 0; $i < $links->count(); $i++) {
            $href = $links->eq($i)->attr('href');

            if ($this->isLinkToDownloadTorrentFile($href)) {
                return sprintf('https:%s', $href);
            }
        }

        return null;
    }

    /**
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    private function downloadTorrentFile(string $downloadLink): ?string
    {
        $downloadContent = $this->client
            ->request(Request::METHOD_GET, $downloadLink)
            ->getContent();

        return $this->torrentFileStorage->save($downloadContent);
    }

    private function isMagnetLink(string $href): bool
    {
        return str_starts_with($href, 'magnet:?');
    }

    private function isLinkToDownloadTorrentFile(string $href): bool
    {
        return preg_match('/^\/\/.*download\/\d+$/', $href) === 1;
    }
}
