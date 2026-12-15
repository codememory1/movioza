<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Application\Command\StartDownload;

use DateMalformedStringException;
use DateTimeImmutable;
use Movioza\MediaProcessing\Application\Command\StartDownload\StartDownloadCommand;
use Movioza\MediaProcessing\Application\Command\StartDownload\StartDownloadHandler;
use Movioza\MediaProcessing\Application\Download\DownloaderInterface;
use Movioza\MediaProcessing\Application\Download\DownloadRequest;
use Movioza\MediaProcessing\Application\Exception\DownloadNotFoundException;
use Movioza\MediaProcessing\Application\Exception\DownloadSourceNotFoundException;
use Movioza\MediaProcessing\Application\Identity\LeaseTokenGeneratorInterface;
use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Enum\DownloaderKey;
use Movioza\MediaProcessing\Domain\Enum\DownloadSourceType;
use Movioza\MediaProcessing\Domain\Enum\DownloadStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadTransition;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\Repository\DownloadRepositoryInterface;
use Movioza\MediaProcessing\Domain\Repository\MediaSourceRepositoryInterface;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\ExternalDownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Movioza\MediaProcessing\Domain\ValueObject\MediaID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class StartDownloadHandlerTest extends TestCase
{
    private const int START_TIMEOUT_SECONDS = 60;
    private const string MAGNET = 'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567';

    private LeaseTokenGeneratorInterface&MockObject $leaseTokenGenerator;
    private TransactionManagerInterface&MockObject $tm;
    private DownloadRepositoryInterface&MockObject $downloadRepository;
    private MediaSourceRepositoryInterface&MockObject $mediaSourceRepository;
    private DownloaderInterface&MockObject $downloader;
    private ClockInterface&MockObject $clock;
    private DownloadStateMachineInterface&MockObject $downloadStateMachine;

    private StartDownloadHandler $handler;
    private StartDownloadCommand $command;
    private LeaseToken $leaseToken;
    private ExternalDownloadID $externalId;
    private DateTimeImmutable $now;
    private DateTimeImmutable $leaseExpiresAt;
    private int $transactionCount = 0;
    private ?int $activeTransaction = null;

    /** @var array<int, mixed> */
    private array $transactionResults = [];

    /**
     * @throws DateMalformedStringException
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->leaseTokenGenerator = $this->createMock(LeaseTokenGeneratorInterface::class);
        $this->tm = $this->createMock(TransactionManagerInterface::class);
        $this->downloadRepository = $this->createMock(DownloadRepositoryInterface::class);
        $this->mediaSourceRepository = $this->createMock(MediaSourceRepositoryInterface::class);
        $this->downloader = $this->createMock(DownloaderInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->downloadStateMachine = $this->createMock(DownloadStateMachineInterface::class);

        $this->command = new StartDownloadCommand(new DownloadID(1));
        $this->leaseToken = new LeaseToken('0bc79b27976ae24763ecb3a1ceaf4a1c');
        $this->externalId = new ExternalDownloadID('948d207ee93a91a3');
        $this->now = new DateTimeImmutable('2026-12-15T00:00:00+00:00');
        $this->leaseExpiresAt = $this->now->modify(sprintf('+%d seconds', self::START_TIMEOUT_SECONDS));
        $this->transactionCount = 0;
        $this->activeTransaction = null;
        $this->transactionResults = [];

        $this->handler = new StartDownloadHandler(
            $this->leaseTokenGenerator,
            $this->tm,
            $this->downloadRepository,
            $this->mediaSourceRepository,
            $this->downloader,
            $this->clock,
            $this->downloadStateMachine,
            self::START_TIMEOUT_SECONDS
        );
    }

    #[Test]
    public function throwsExceptionWhenDownloadNotFound(): void
    {
        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(1);
        $this->expectDownloadLookups([['transaction' => 1, 'result' => null]]);
        $this->expectNoStartSideEffects();

        $this->mediaSourceRepository->expects(self::never())->method('findByDownloadSourceId');

        $this->expectException(DownloadNotFoundException::class);
        $this->expectExceptionMessage(sprintf(
            'Download "%s" was not found.',
            $this->command->downloadId->getValue()
        ));

        ($this->handler)($this->command);
    }

    #[Test]
    public function startAbortedIfDownloadIsNotPending(): void
    {
        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(1);
        $this->expectDownloadLookups([
            ['transaction' => 1, 'result' => $this->createStartedDownload($this->leaseToken)]
        ]);
        $this->expectNoStartSideEffects();

        $this->mediaSourceRepository->expects(self::never())->method('findByDownloadSourceId');

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[1]);
    }

    #[Test]
    public function throwsExceptionWhenMediaSourceByDownloadSourceIdNotFound(): void
    {
        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(1);
        $this->expectDownloadLookups([['transaction' => 1, 'result' => $this->createDownload()]]);
        $this->expectMediaSourceLookup(null);
        $this->expectNoStartSideEffects();

        $this->expectException(DownloadSourceNotFoundException::class);
        $this->expectExceptionMessage('Download source "10" was not found.');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function throwsExceptionWhenDownloadSourceInMediaSourceNotFound(): void
    {
        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(1);
        $this->expectDownloadLookups([['transaction' => 1, 'result' => $this->createDownload()]]);
        $this->expectMediaSourceLookup($this->createMediaSource());
        $this->expectNoStartSideEffects();

        $this->expectException(DownloadSourceNotFoundException::class);
        $this->expectExceptionMessage('Download source "10" was not found.');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function throwsExceptionWhenDownloadIsNotFoundDuringConfirmation(): void
    {
        $download = $this->createDownload();

        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(2);
        $this->expectDownloadLookups([
            ['transaction' => 1, 'result' => $download],
            ['transaction' => 2, 'result' => null]
        ]);
        $this->expectStartPreparation($download);

        $this->expectException(DownloadNotFoundException::class);
        $this->expectExceptionMessage(sprintf(
            'Download "%s" was not found.',
            $this->command->downloadId->getValue()
        ));

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function doesNotConfirmStartWhenDownloadIsNotStarted(): void
    {
        $download = $this->createDownload();
        $requeuedDownload = $this->createStartedDownload($this->leaseToken);
        $fixtureStateMachine = $this->createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine->method('apply')->willReturn(DownloadStatus::PENDING);

        // Keep the matching token: only the status guard should reject this confirmation.
        $requeuedDownload->applyRequeue($this->leaseExpiresAt, $fixtureStateMachine);
        $before = clone $requeuedDownload;

        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(2);
        $this->expectDownloadLookups([
            ['transaction' => 1, 'result' => $download],
            ['transaction' => 2, 'result' => $requeuedDownload]
        ]);
        $this->expectStartPreparation($download);

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[2]);
        self::assertEquals($before, $requeuedDownload);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function doesNotConfirmStartWhenLeaseTokenDoesNotMatch(): void
    {
        $download = $this->createDownload();
        $anotherAttempt = $this->createStartedDownload(new LeaseToken('5d691f4921a1a3491fb908816c16a966'));
        $before = clone $anotherAttempt;

        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(2);
        $this->expectDownloadLookups([
            ['transaction' => 1, 'result' => $download],
            ['transaction' => 2, 'result' => $anotherAttempt]
        ]);
        $this->expectStartPreparation($download);

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[2]);
        self::assertEquals($before, $anotherAttempt);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function confirmsStartAndSavesDownloadingStatus(): void
    {
        $download = $this->createDownload();
        $startedDownload = $this->createStartedDownload($this->leaseToken);
        $startDownloadingAt = $this->now->modify('+1 minute');

        $this->expectLeaseTokenGeneration();
        $this->expectTransactions(2);
        $this->expectDownloadLookups([
            ['transaction' => 1, 'result' => $download],
            ['transaction' => 2, 'result' => $startedDownload]
        ]);
        $this->expectDownloadSubmission($download);

        $this->clock
            ->expects(self::exactly(2))
            ->method('now')
            ->willReturn($this->now, $startDownloadingAt);

        $this->expectStartTransitions($download, $startedDownload);
        $this->expectDownloadSaves([
            [
                'transaction' => 1,
                'callback' => function (Download $actual) use ($download): void {
                    $this->assertStartedDownload($download, $actual);
                }
            ],
            [
                'transaction' => 2,
                'callback' => static function (Download $actual) use ($startedDownload, $startDownloadingAt): void {
                    self::assertSame($startedDownload, $actual);
                    self::assertSame(DownloadStatus::DOWNLOADING, $actual->getStatus());
                    self::assertEquals($startDownloadingAt, $actual->getUpdatedAt());
                    self::assertNull($actual->getLeaseToken());
                    self::assertNull($actual->getLeaseExpiresAt());
                }
            ]
        ]);

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[2]);
        self::assertNotSame($download, $startedDownload);
        self::assertSame(DownloadStatus::DOWNLOADING, $startedDownload->getStatus());
    }

    private function createDownload(): Download
    {
        return new Download(
            $this->command->downloadId,
            new DownloadSourceID(10),
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, "{$this->command->downloadId->getValue()}/"),
            $this->now
        );
    }

    /**
     * Creates another entity instance with equal, separately instantiated persisted VO values.
     */
    private function createStartedDownload(LeaseToken $leaseToken): Download
    {
        $fixtureStateMachine = $this->createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine
            ->method('apply')
            ->willReturn(DownloadStatus::STARTED);

        $download = $this->createDownload();

        $download->applyStart(
            DownloaderKey::ARIA2,
            new ExternalDownloadID($this->externalId->getValue()),
            new LeaseToken($leaseToken->getValue()),
            $this->leaseExpiresAt,
            $this->now,
            $fixtureStateMachine
        );

        return $download;
    }

    /**
     * @throws DateMalformedStringException
     */
    private function createMediaSource(): MediaSource
    {
        return new MediaSource(
            new MediaSourceID(10),
            new MediaID(100),
            new PageUrl('https://example.com/page'),
            $this->now->modify('-2 minutes')
        );
    }

    private function expectLeaseTokenGeneration(): void
    {
        $this->leaseTokenGenerator
            ->expects(self::once())
            ->method('generate')
            ->willReturn($this->leaseToken);
    }

    /**
     * Records each completed operation's result without prescribing its type or value.
     * An exception leaves no result entry, while finally still clears the active transaction.
     */
    private function expectTransactions(int $count): void
    {
        $this->tm->expects(self::exactly($count))->method('transactional')->willReturnCallback(
            function (callable $operation): mixed {
                self::assertNull($this->activeTransaction, 'Transactions must not be nested.');

                $transaction = ++$this->transactionCount;

                $this->activeTransaction = $transaction;

                try {
                    $result = $operation();
                    $this->transactionResults[$transaction] = $result;

                    return $result;
                } finally {
                    $this->activeTransaction = null;
                }
            }
        );
    }

    /** @param list<array{transaction: int, result: Download|null}> $expectedCalls */
    private function expectDownloadLookups(array $expectedCalls): void
    {
        $callIndex = 0;

        $this->downloadRepository
            ->expects(self::exactly(count($expectedCalls)))->method('findByIdForUpdate')
            ->willReturnCallback(function (DownloadID $id) use ($expectedCalls, &$callIndex): ?Download {
                 $expected = $expectedCalls[$callIndex++];

                 $this->assertTransaction(
                     $expected['transaction'],
                     'downloadRepository->findByIdForUpdate()',
                     $callIndex
                 );

                 self::assertSame($this->command->downloadId, $id);

                 return $expected['result'];
            });
    }

    private function expectMediaSourceLookup(?MediaSource $mediaSource): void
    {
        $this->mediaSourceRepository
            ->expects(self::once())
            ->method('findByDownloadSourceId')
            ->with(self::callback(function (DownloadSourceID $id): bool {
                $this->assertTransaction(1, 'mediaSourceRepository->findByDownloadSourceId()', 1);

                self::assertSame(10, $id->getValue());

                return true;
            }))
            ->willReturn($mediaSource);
    }

    /** Expectations shared by confirmation tests, including the request passed to the downloader.
     *
     * @throws DateMalformedStringException
     */
    private function expectDownloadSubmission(Download $download): void
    {
        $mediaSource = $this->createMediaSource();
        $mediaSource->addDownloadSource(
            $download->getDownloadSourceId(),
            DownloadSourceType::MAGNET,
            self::MAGNET,
            $this->now->modify('-1 minute')
        );

        $this->expectMediaSourceLookup($mediaSource);

        $this->downloader
            ->expects(self::once())
            ->method('generateId')
            ->willReturn($this->externalId);

        $this->downloader
            ->expects(self::once())
            ->method('getKey')
            ->willReturn(DownloaderKey::ARIA2);

        $this->downloader
            ->expects(self::once())
            ->method('start')
            ->with(self::callback(function (DownloadRequest $request) use ($download): bool {
                self::assertNull($this->activeTransaction, 'The downloader must be called outside a transaction.');
                self::assertSame(1, $this->transactionCount, 'Submit between preparation and confirmation.');
                self::assertSame($this->transactionResults[1], $request);
                self::assertSame($this->externalId, $request->externalDownloadId);
                self::assertSame(DownloadSourceType::MAGNET, $request->sourceType);
                self::assertSame(self::MAGNET, $request->source);
                self::assertSame($download->getDestination(), $request->destination);

                return true;
            }))
            ->willReturn($this->externalId);
    }

    /** Successful preparation followed by a confirmation that does not change the download.
     *
     * @throws DateMalformedStringException
     */
    private function expectStartPreparation(Download $download): void
    {
        $this->expectDownloadSubmission($download);
        $this->clock->expects(self::once())->method('now')->willReturn($this->now);
        $this->expectStartTransitions($download);
        $this->expectDownloadSaves([
            [
                'transaction' => 1,
                'callback' => function (Download $actual) use ($download): void {
                    $this->assertStartedDownload($download, $actual);
                }
            ]
        ]);
    }

    /** Each expected transition is tied to its entity instance and transaction explicitly. */
    private function expectStartTransitions(Download $prepared, ?Download $confirmed = null): void
    {
        $expectedCalls = [
            [
                'transaction' => 1,
                'download' => $prepared,
                'transition' => DownloadTransition::START,
                'result' => DownloadStatus::STARTED
            ]
        ];

        if ($confirmed !== null) {
            $expectedCalls[] = [
                'transaction' => 2,
                'download' => $confirmed,
                'transition' => DownloadTransition::START_DOWNLOADING,
                'result' => DownloadStatus::DOWNLOADING
            ];
        }

        $callIndex = 0;
        $this->downloadStateMachine
            ->expects(self::exactly(count($expectedCalls)))->method('apply')
            ->willReturnCallback(function (Download $download, DownloadTransition $transition) use ($expectedCalls, &$callIndex): DownloadStatus {
                $expected = $expectedCalls[$callIndex++];

                $this->assertTransaction($expected['transaction'], 'downloadStateMachine->apply()', $callIndex);

                self::assertSame($expected['download'], $download);
                self::assertSame($expected['transition'], $transition);

                return $expected['result'];
            });
    }

    /** @param list<array{transaction: int, callback: callable(Download): void}> $expectedCalls */
    private function expectDownloadSaves(array $expectedCalls): void
    {
        $callIndex = 0;
        $this->downloadRepository
            ->expects(self::exactly(count($expectedCalls)))
            ->method('save')
            ->willReturnCallback(function (Download $download) use ($expectedCalls, &$callIndex): void {
                $expected = $expectedCalls[$callIndex++];

                $this->assertTransaction($expected['transaction'], 'downloadRepository->save()', $callIndex);

                $expected['callback']($download);
            });
    }

    private function assertStartedDownload(Download $expected, Download $actual): void
    {
        self::assertSame($expected, $actual);
        self::assertSame(DownloaderKey::ARIA2, $actual->getDownloader());
        self::assertSame($this->externalId, $actual->getExternalDownloadId());
        self::assertSame($this->leaseToken, $actual->getLeaseToken());
        self::assertSame(DownloadStatus::STARTED, $actual->getStatus());
        self::assertEquals($this->leaseExpiresAt, $actual->getLeaseExpiresAt());
        self::assertSame($this->now, $actual->getStartedAt());
        self::assertSame($this->now, $actual->getUpdatedAt());
    }

    private function expectNoStartSideEffects(): void
    {
        $this->downloadRepository->expects(self::never())->method('save');
        $this->clock->expects(self::never())->method('now');
        $this->downloader->expects(self::never())->method('generateId');
        $this->downloader->expects(self::never())->method('getKey');
        $this->downloader->expects(self::never())->method('start');
        $this->downloadStateMachine->expects(self::never())->method('apply');
    }

    private function assertTransaction(int $expected, string $method, int $call): void
    {
        self::assertNotNull($this->activeTransaction, "$method must be called within a transaction.");
        self::assertSame($expected, $this->activeTransaction, sprintf(
            'Call #%d to %s was expected in transaction #%d, but occurred in transaction #%s.',
            $call,
            $method,
            $expected,
            $this->activeTransaction ?? 'none'
        ));
    }
}
