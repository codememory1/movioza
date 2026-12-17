<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Application\Command\SyncDownload;

use DateMalformedStringException;
use DateTimeImmutable;
use LogicException;
use Movioza\MediaProcessing\Application\Command\SyncDownload\SyncDownloadCommand;
use Movioza\MediaProcessing\Application\Command\SyncDownload\SyncDownloadHandler;
use Movioza\MediaProcessing\Application\Download\DownloaderInterface;
use Movioza\MediaProcessing\Application\Exception\DownloadNotFoundException;
use Movioza\MediaProcessing\Application\Identity\LeaseTokenGeneratorInterface;
use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\Enum\DownloaderKey;
use Movioza\MediaProcessing\Domain\Enum\DownloadStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadTransition;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\Repository\DownloadRepositoryInterface;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\ExternalDownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class SyncDownloadHandlerTest extends TestCase
{
    private const int SYNC_TIMEOUT_SECONDS = 60;
    private const string NOW = '2026-12-18T10:00:00+00:00';

    private LeaseTokenGeneratorInterface&MockObject $leaseTokenGenerator;
    private TransactionManagerInterface&MockObject $tm;
    private DownloadRepositoryInterface&MockObject $downloadRepository;
    private DownloaderInterface&MockObject $downloader;
    private ClockInterface&MockObject $clock;
    private DownloadStateMachineInterface&MockObject $downloadStateMachine;

    private DateTimeImmutable $now;
    private bool $insideTransaction;
    private int $activeTransaction = 0;
    private SyncDownloadCommand $command;
    private SyncDownloadHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->leaseTokenGenerator = $this->createMock(LeaseTokenGeneratorInterface::class);
        $this->tm = $this->createMock(TransactionManagerInterface::class);
        $this->downloadRepository = $this->createMock(DownloadRepositoryInterface::class);
        $this->downloader = $this->createMock(DownloaderInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->downloadStateMachine = $this->createMock(DownloadStateMachineInterface::class);

        $this->now = new DateTimeImmutable(self::NOW);
        $this->insideTransaction = false;
        $this->activeTransaction = 0;
        $this->command = new SyncDownloadCommand(new DownloadID(1));
        $this->handler = new SyncDownloadHandler(
            $this->leaseTokenGenerator,
            $this->tm,
            $this->downloadRepository,
            $this->downloader,
            $this->clock,
            $this->downloadStateMachine,
            self::SYNC_TIMEOUT_SECONDS
        );
    }

    /**
     * @throws DateMalformedStringException
     */
    public static function nonSyncableDownloads(): iterable
    {
        $fixtureStateMachine = self::createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine
            ->method('apply')
            ->willReturnCallback(static fn (Download $download, DownloadTransition $transition): DownloadStatus => match ($transition) {
                DownloadTransition::START => DownloadStatus::STARTED,
                DownloadTransition::START_DOWNLOADING => DownloadStatus::DOWNLOADING,
                DownloadTransition::COMPLETE => DownloadStatus::COMPLETED,
                DownloadTransition::FAIL => DownloadStatus::FAILED,
                DownloadTransition::CANCEL => DownloadStatus::CANCELLED,
                default => throw new LogicException('Unexpected fixture transition.'),
            });

        $now = new DateTimeImmutable(self::NOW);
        $pending = self::createDownload($now);

        yield 'pending' => [$pending];

        $started = clone $pending;
        $started->applyStart(
            DownloaderKey::ARIA2,
            new ExternalDownloadID('948d207ee93a91a3'),
            new LeaseToken(str_repeat('a', 32)),
            $now->modify('+1 minute'),
            $now,
            $fixtureStateMachine
        );

        yield 'started' => [$started];

        $downloading = clone $started;
        $downloading->applyStartDownloading($now, $fixtureStateMachine);

        $completed = clone $downloading;
        $completed->applyComplete($now, $fixtureStateMachine);

        yield 'completed' => [$completed];

        $failed = clone $downloading;
        $failed->applyFail('Download failed.', $now, $fixtureStateMachine);

        yield 'failed' => [$failed];

        $canceled = clone $downloading;
        $canceled->applyCancel($now, $fixtureStateMachine);

        yield 'canceled' => [$canceled];
    }

    #[Test]
    public function throwsExceptionWhenDownloadByIdNotFound(): void
    {
        $this->expectGenerateLeaseToken();
        $this->expectTransactional(1);
        $this->expectDownloadLookup([
            ['transaction' => 1, 'result' => null]
        ]);

        $this->downloader->expects(self::never())->method('getKey');
        $this->downloader->expects(self::never())->method('getStatus');
        $this->clock->expects(self::never())->method('now');
        $this->downloadStateMachine->expects(self::never())->method('apply');

        self::expectException(DownloadNotFoundException::class);
        self::expectExceptionMessage("Download \"{$this->command->downloadId->getValue()}\" was not found.");

        ($this->handler)($this->command);
    }

    #[Test]
    #[DataProvider(methodName: 'nonSyncableDownloads')]
    public function claimReturnNullIfNotCanSync(Download $download): void
    {
        $this->expectGenerateLeaseToken();
        $this->expectTransactional(1, static function (mixed $result): void {
            self::assertNull($result);
        });
        $this->expectDownloadLookup([
            ['transaction' => 1, 'result' => $download]
        ]);

        $this->downloader->expects(self::never())->method('getKey');
        $this->downloader->expects(self::never())->method('getStatus');
        $this->clock->expects(self::never())->method('now');
        $this->downloadStateMachine->expects(self::never())->method('apply');

        self::assertFalse($download->canSync());

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function throwsExceptionWhenExternalIdUndefined(): void
    {
        $fixtureStateMachine = self::createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine
            ->method('apply')
            ->willReturnCallback(static fn (Download $download, DownloadTransition $transition): DownloadStatus => match ($transition) {
                DownloadTransition::START => DownloadStatus::STARTED,
                DownloadTransition::START_DOWNLOADING => DownloadStatus::DOWNLOADING,
                default => throw new LogicException('Unexpected fixture transition.')
            });

        $download = self::createDownload($this->now);
        $download->applyStart(
            DownloaderKey::ARIA2,
            new ExternalDownloadID('948d207ee93a91a3'),
            new LeaseToken('b468a0097638d5896633d1d135caddb6'),
            $this->now->modify('+2 minute'),
            $this->now->modify('+1 minute'),
            $fixtureStateMachine
        );
        $download->applyStartDownloading($this->now, $fixtureStateMachine);

        $externalDownloadIdProperty = new ReflectionProperty(Download::class, 'externalDownloadId');
        $externalDownloadIdProperty->setValue($download, null);

        $this->expectGenerateLeaseToken();
        $this->expectTransactional(1);
        $this->expectDownloadLookup([
            ['transaction' => 1, 'result' => $download]
        ]);

        $this->downloader
            ->expects(self::once())
            ->method('getKey')
            ->willReturn(DownloaderKey::ARIA2);
        
        $this->downloader->expects(self::never())->method('getStatus');
        $this->clock->expects(self::never())->method('now');
        $this->downloadStateMachine->expects(self::never())->method('apply');

        self::expectException(LogicException::class);
        self::expectExceptionMessage('The download has no external identifier.');

        ($this->handler)($this->command);
    }

    private static function createDownload(DateTimeImmutable $now): Download
    {
        return new Download(
            new DownloadID(1),
            new DownloadSourceID(10),
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, '1/'),
            $now
        );
    }

    private function expectGenerateLeaseToken(): LeaseToken
    {
        $leaseToken = new LeaseToken('b468a0097638d5896633d1d135caddb6');

        $this->leaseTokenGenerator
            ->expects(self::once())
            ->method('generate')
            ->willReturn($leaseToken);

        return $leaseToken;
    }

    private function expectTransactional(int $expectCount, callable ...$resultOperationHandlers): void
    {
        $this->tm
            ->expects(self::exactly($expectCount))
            ->method('transactional')
            ->willReturnCallback(function (callable $operation) use ($resultOperationHandlers) {
                $this->activeTransaction++;
                $this->insideTransaction = true;

                try {
                    $result = $operation();
                    $handler = $resultOperationHandlers[$this->activeTransaction - 1] ?? null;

                    if ($handler !== null) {
                        $handler($result);
                    }

                    return $result;
                } finally {
                    $this->insideTransaction = false;
                }
            });
    }

    /**
     * @param list<array{
     *     transaction: int,
     *     result: Download | null
     * }> $expectedCalls
     */
    private function expectDownloadLookup(array $expectedCalls): void
    {
        $calls = 0;

        $this->downloadRepository
            ->expects(self::exactly(count($expectedCalls)))
            ->method('findByIdForUpdate')
            ->willReturnCallback(function (DownloadID $downloadId) use ($expectedCalls, &$calls): ?Download {
                $expected = $expectedCalls[$calls++];

                $this->assertTransaction($expected['transaction'], 'downloadRepository->findByIdForUpdate', $calls);

                self::assertSame($this->command->downloadId, $downloadId);

                return $expected['result'];
            });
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
