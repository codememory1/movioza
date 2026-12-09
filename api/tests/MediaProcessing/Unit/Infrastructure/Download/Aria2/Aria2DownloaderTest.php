<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Download\Aria2;

use Movioza\MediaProcessing\Application\Download\DownloadRequest;
use Movioza\MediaProcessing\Application\Download\DownloadState;
use Movioza\MediaProcessing\Domain\Enum\DownloaderKey;
use Movioza\MediaProcessing\Domain\Enum\DownloadSourceType;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\ValueObject\ExternalDownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use Movioza\MediaProcessing\Infrastructure\Download\Aria2\Aria2Downloader;
use Movioza\MediaProcessing\Infrastructure\Download\Aria2\Aria2RpcClient;
use Movioza\MediaProcessing\Infrastructure\Download\Aria2\Aria2TaskStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use UnexpectedValueException;

final class Aria2DownloaderTest extends TestCase
{
    private const string DOWNLOADS_DIRECTORY = '/downloads';

    /**
     * @throws RandomException
     */
    #[Test]
    public function generateIdReturnDifferentValues(): void
    {
        $downloader = new Aria2Downloader($this->createStub(Aria2RpcClient::class), self::DOWNLOADS_DIRECTORY);

        $firstGeneratedId = $downloader->generateId();
        $secondGeneratedId = $downloader->generateId();

        self::assertNotSame($firstGeneratedId->getValue(), $secondGeneratedId->getValue());
    }

    #[Test]
    public function getKeyReturnCorrectKey(): void
    {
        $downloader = new Aria2Downloader($this->createStub(Aria2RpcClient::class), self::DOWNLOADS_DIRECTORY);

        self::assertSame(DownloaderKey::ARIA2, $downloader->getKey());
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function startTorrent(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $source = '/var/torrents/movie.torrent';
        $storageLocationPath = '1/';

        $rpc = $this->createMock(Aria2RpcClient::class);
        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $rpc
            ->expects(self::once())
            ->method('addTorrent')
            ->with($source, [
                'gid' => $inputExternalDownloadId,
                'dir' => sprintf('%s/%s', self::DOWNLOADS_DIRECTORY, $storageLocationPath)
            ])
            ->willReturn($inputExternalDownloadId);

        $rpc
            ->expects(self::never())
            ->method('addUri');

        $outputExternalDownloadId = $downloader->start(new DownloadRequest(
            new ExternalDownloadID($inputExternalDownloadId),
            DownloadSourceType::TORRENT,
            $source,
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, $storageLocationPath),
        ));

        self::assertSame($inputExternalDownloadId, $outputExternalDownloadId->getValue());
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function startMagnet(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $source = 'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567';
        $storageLocationPath = '1/';

        $rpc = $this->createMock(Aria2RpcClient::class);
        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $rpc
            ->expects(self::once())
            ->method('addUri')
            ->with([$source], [
                'gid' => $inputExternalDownloadId,
                'dir' => sprintf('%s/%s', self::DOWNLOADS_DIRECTORY, $storageLocationPath)
            ])
            ->willReturn($inputExternalDownloadId);

        $rpc
            ->expects(self::never())
            ->method('addTorrent');

        $outputExternalDownloadId = $downloader->start(new DownloadRequest(
            new ExternalDownloadID($inputExternalDownloadId),
            DownloadSourceType::MAGNET,
            $source,
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, $storageLocationPath),
        ));

        self::assertSame($inputExternalDownloadId, $outputExternalDownloadId->getValue());
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    #[TestWith(data: ['active', null, DownloadState::DOWNLOADING])]
    #[TestWith(data: ['waiting', null, DownloadState::PENDING])]
    #[TestWith(data: ['paused', null, DownloadState::PAUSED])]
    #[TestWith(data: ['error', 'it is error', DownloadState::FAILED])]
    #[TestWith(data: ['removed', null, DownloadState::CANCELED])]
    #[TestWith(data: ['complete', null, DownloadState::COMPLETED])]
    public function getStatusReturnSnapshotWithCorrectData(string $status, ?string $error, DownloadState $expectedState): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::once())
            ->method('tellStatus')
            ->with($inputExternalDownloadId)
            ->willReturn(new Aria2TaskStatus(
                $inputExternalDownloadId,
                $status,
                10000,
                1000,
                10,
                [],
                [],
                false,
                $error
            ));

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);
        $snapshot = $downloader->getStatus(new ExternalDownloadID($inputExternalDownloadId));

        self::assertSame($expectedState, $snapshot->state);
        self::assertSame(1000, $snapshot->downloadedBytes);
        self::assertSame(10000, $snapshot->totalBytes);
        self::assertSame(10, $snapshot->bytesPerSecond);
        self::assertSame($error, $snapshot->errorMessage);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function throwsExceptionIfUndefinedStatus(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::once())
            ->method('tellStatus')
            ->with($inputExternalDownloadId)
            ->willReturn(new Aria2TaskStatus(
                $inputExternalDownloadId,
                'undefined status',
                10000,
                1000,
                10,
                [],
                [],
                false,
                null
            ));

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage('Unknown aria2 status: "undefined status".');

        $downloader->getStatus(new ExternalDownloadID($inputExternalDownloadId));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function getStatusThrowsExceptionIfDetectedCycleGID(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::once())
            ->method('tellStatus')
            ->with($inputExternalDownloadId)
            ->willReturn(new Aria2TaskStatus(
                $inputExternalDownloadId,
                'waiting',
                10000,
                1000,
                10,
                [$inputExternalDownloadId],
                [],
                false,
                null
            ));

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage("Cycle detected for aria2 GID \"$inputExternalDownloadId\".");

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $downloader->getStatus(new ExternalDownloadID($inputExternalDownloadId));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function getStatusThrowsExceptionIfIfMultipleFollowedBy(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::once())
            ->method('tellStatus')
            ->with($inputExternalDownloadId)
            ->willReturn(new Aria2TaskStatus(
                $inputExternalDownloadId,
                'waiting',
                10000,
                1000,
                10,
                ['958d207ee93a91a3', '968d207ee93a91a3'],
                [],
                false,
                null
            ));

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage('Expected exactly one download in followedBy.');

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $downloader->getStatus(new ExternalDownloadID($inputExternalDownloadId));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function getStatusReturnsSnapshotOfLastTaskInSuccessorChain(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::exactly(3))
            ->method('tellStatus')
            ->willReturnMap([
                [$inputExternalDownloadId, new Aria2TaskStatus(
                    $inputExternalDownloadId,
                    'waiting',
                    10000,
                    1000,
                    10,
                    ['958d207ee93a91a3'],
                    [],
                    false,
                    null
                )],
                ['958d207ee93a91a3', new Aria2TaskStatus(
                    '958d207ee93a91a3',
                    'waiting',
                    10000,
                    1000,
                    10,
                    ['968d207ee93a91a3'],
                    [],
                    false,
                    null
                )],
                ['968d207ee93a91a3', new Aria2TaskStatus(
                    '968d207ee93a91a3',
                    'waiting',
                    200000,
                    5000,
                    20,
                    [],
                    [],
                    false,
                    null
                )]
            ]);

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);
        $snapshot = $downloader->getStatus(new ExternalDownloadID($inputExternalDownloadId));

        self::assertSame(DownloadState::PENDING, $snapshot->state);
        self::assertSame(5000, $snapshot->downloadedBytes);
        self::assertSame(200000, $snapshot->totalBytes);
        self::assertSame(20, $snapshot->bytesPerSecond);
        self::assertSame(null, $snapshot->errorMessage);
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function cancelRemovesLastTaskInSuccessorChain(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::exactly(3))
            ->method('tellStatus')
            ->willReturnMap([
                [$inputExternalDownloadId, new Aria2TaskStatus(
                    $inputExternalDownloadId,
                    'waiting',
                    10000,
                    1000,
                    10,
                    ['958d207ee93a91a3'],
                    [],
                    false,
                    null
                )],
                ['958d207ee93a91a3', new Aria2TaskStatus(
                    '958d207ee93a91a3',
                    'waiting',
                    10000,
                    1000,
                    10,
                    ['968d207ee93a91a3'],
                    [],
                    false,
                    null
                )],
                ['968d207ee93a91a3', new Aria2TaskStatus(
                    '968d207ee93a91a3',
                    'waiting',
                    200000,
                    5000,
                    20,
                    [],
                    [],
                    false,
                    null
                )]
            ]);

        $rpc
            ->expects(self::once())
            ->method('remove')
            ->with('968d207ee93a91a3');

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $downloader->cancel(new ExternalDownloadID($inputExternalDownloadId));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function cancelThrowsExceptionIfIfMultipleFollowedBy(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::once())
            ->method('tellStatus')
            ->with($inputExternalDownloadId)
            ->willReturn(new Aria2TaskStatus(
                $inputExternalDownloadId,
                'waiting',
                10000,
                1000,
                10,
                ['958d207ee93a91a3', '968d207ee93a91a3'],
                [],
                false,
                null
            ));

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage('Expected exactly one download in followedBy.');

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $downloader->cancel(new ExternalDownloadID($inputExternalDownloadId));
    }

    /**
     * @throws TransportExceptionInterface
     * @throws RandomException
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws DecodingExceptionInterface
     * @throws ClientExceptionInterface
     */
    #[Test]
    public function cancelThrowsExceptionIfDetectedCycleGID(): void
    {
        $inputExternalDownloadId = '948d207ee93a91a3';
        $rpc = $this->createMock(Aria2RpcClient::class);

        $rpc
            ->expects(self::once())
            ->method('tellStatus')
            ->with($inputExternalDownloadId)
            ->willReturn(new Aria2TaskStatus(
                $inputExternalDownloadId,
                'waiting',
                10000,
                1000,
                10,
                [$inputExternalDownloadId],
                [],
                false,
                null
            ));

        self::expectException(UnexpectedValueException::class);
        self::expectExceptionMessage("Cycle detected for aria2 GID \"$inputExternalDownloadId\".");

        $downloader = new Aria2Downloader($rpc, self::DOWNLOADS_DIRECTORY);

        $downloader->cancel(new ExternalDownloadID($inputExternalDownloadId));
    }
}
