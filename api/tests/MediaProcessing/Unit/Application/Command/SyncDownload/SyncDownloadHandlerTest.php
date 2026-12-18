<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Application\Command\SyncDownload;

use DateMalformedStringException;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Movioza\MediaProcessing\Application\Command\SyncDownload\SyncDownloadCommand;
use Movioza\MediaProcessing\Application\Command\SyncDownload\SyncDownloadHandler;
use Movioza\MediaProcessing\Application\Download\DownloaderInterface;
use Movioza\MediaProcessing\Application\Download\DownloadSnapshot;
use Movioza\MediaProcessing\Application\Download\DownloadState;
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
use RuntimeException;

final class SyncDownloadHandlerTest extends TestCase
{
    private const string NOW = '2026-12-18T10:00:00+00:00';
    private const int SYNC_TIMEOUT_SECONDS = 60;

    private LeaseTokenGeneratorInterface&MockObject $leaseTokenGenerator;
    private TransactionManagerInterface&MockObject $tm;
    private DownloadRepositoryInterface&MockObject $downloadRepository;
    private DownloaderInterface&MockObject $downloader;
    private ClockInterface&MockObject $clock;
    private DownloadStateMachineInterface&MockObject $downloadStateMachine;

    private DateTimeImmutable $now;
    private DateTimeImmutable $snapshotAt;
    private DateTimeImmutable $leaseExpiresAt;
    private LeaseToken $leaseToken;
    private ExternalDownloadID $externalId;
    private SyncDownloadCommand $command;
    private SyncDownloadHandler $handler;

    private int $transactionCount = 0;
    private ?int $activeTransaction = null;
    private int $saveCount = 0;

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
        $this->downloader = $this->createMock(DownloaderInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->downloadStateMachine = $this->createMock(DownloadStateMachineInterface::class);

        $this->now = new DateTimeImmutable(self::NOW);
        $this->snapshotAt = $this->now->modify('+10 seconds');
        $this->leaseExpiresAt = $this->now->modify(sprintf('+%d seconds', self::SYNC_TIMEOUT_SECONDS));
        $this->leaseToken = new LeaseToken('b468a0097638d5896633d1d135caddb6');
        $this->externalId = new ExternalDownloadID('948d207ee93a91a3');
        $this->command = new SyncDownloadCommand(new DownloadID(1));
        $this->handler = $this->createHandler();
    }

    /** @return iterable<string, array{DownloadStatus}> */
    public static function nonSyncableStatuses(): iterable
    {
        yield 'pending' => [DownloadStatus::PENDING];
        yield 'started' => [DownloadStatus::STARTED];
        yield 'completed' => [DownloadStatus::COMPLETED];
        yield 'failed' => [DownloadStatus::FAILED];
        yield 'cancelled' => [DownloadStatus::CANCELLED];
    }

    /**
     * @return iterable<string, array{DownloadStatus, DownloadState, DownloadTransition|null, DownloadStatus}>
     */
    public static function snapshotTransitions(): iterable
    {
        yield 'downloading: pending does not change status' => [
            DownloadStatus::DOWNLOADING, DownloadState::PENDING, null, DownloadStatus::DOWNLOADING,
        ];
        yield 'downloading: downloading does not repeat transition' => [
            DownloadStatus::DOWNLOADING, DownloadState::DOWNLOADING, null, DownloadStatus::DOWNLOADING,
        ];
        yield 'downloading: pause' => [
            DownloadStatus::DOWNLOADING, DownloadState::PAUSED, DownloadTransition::PAUSE, DownloadStatus::PAUSED,
        ];
        yield 'downloading: complete' => [
            DownloadStatus::DOWNLOADING,
            DownloadState::COMPLETED,
            DownloadTransition::COMPLETE,
            DownloadStatus::COMPLETED,
        ];
        yield 'downloading: cancel' => [
            DownloadStatus::DOWNLOADING, DownloadState::CANCELED, DownloadTransition::CANCEL, DownloadStatus::CANCELLED,
        ];
        yield 'downloading: fail' => [
            DownloadStatus::DOWNLOADING, DownloadState::FAILED, DownloadTransition::FAIL, DownloadStatus::FAILED,
        ];
        yield 'paused: pending resumes submitted task' => [
            DownloadStatus::PAUSED, DownloadState::PENDING, DownloadTransition::RESUME, DownloadStatus::DOWNLOADING,
        ];
        yield 'paused: downloading resumes task' => [
            DownloadStatus::PAUSED, DownloadState::DOWNLOADING, DownloadTransition::RESUME, DownloadStatus::DOWNLOADING,
        ];
        yield 'paused: paused does not repeat transition' => [
            DownloadStatus::PAUSED, DownloadState::PAUSED, null, DownloadStatus::PAUSED,
        ];
        yield 'paused: complete' => [
            DownloadStatus::PAUSED, DownloadState::COMPLETED, DownloadTransition::COMPLETE, DownloadStatus::COMPLETED,
        ];
        yield 'paused: cancel' => [
            DownloadStatus::PAUSED, DownloadState::CANCELED, DownloadTransition::CANCEL, DownloadStatus::CANCELLED,
        ];
        yield 'paused: fail' => [
            DownloadStatus::PAUSED, DownloadState::FAILED, DownloadTransition::FAIL, DownloadStatus::FAILED,
        ];
    }

    /** @return iterable<string, array{string|null, string}> */
    public static function failureMessages(): iterable
    {
        yield 'missing message uses fallback' => [null, 'The downloader reported a failure.'];
        yield 'empty message is preserved' => ['', ''];
    }

    /** @return iterable<string, array{string|null}> */
    public static function lostLeaseTokens(): iterable
    {
        yield 'lease belongs to another worker' => ['38c63cd3e0fb76205c3fbde40fff8900'];
        yield 'lease has been released' => [null];
    }

    #[Test]
    public function throwsExceptionWhenDownloadByIdNotFound(): void
    {
        $this->expectClaimAttempt(null);
        $this->expectNoSnapshotOrWrites();
        $this->downloader->expects(self::never())->method('getKey');
        $this->clock->expects(self::never())->method('now');

        $this->expectException(DownloadNotFoundException::class);
        $this->expectExceptionMessage('Download "1" was not found.');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[DataProvider('nonSyncableStatuses')]
    public function claimReturnsNullWhenDownloadCannotBeSynced(DownloadStatus $status): void
    {
        $download = $this->createDownload($status);
        $before = clone $download;

        $this->expectClaimAttempt($download);
        $this->expectNoSnapshotOrWrites();
        $this->downloader->expects(self::never())->method('getKey');
        $this->clock->expects(self::never())->method('now');

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[1]);
        self::assertEquals($before, $download);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function throwsExceptionWhenDownloaderIsNotAssigned(): void
    {
        $download = $this->createDownload();

        // A corrupt persisted row; there is currently only one non-null DownloaderKey.
        new ReflectionProperty(Download::class, 'downloader')->setValue($download, null);

        $this->expectClaimAttempt($download);
        $this->expectDownloaderKey();
        $this->expectNoSnapshotOrWrites();
        $this->clock->expects(self::never())->method('now');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The download is assigned to a different downloader.');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function throwsExceptionWhenExternalIdIsMissing(): void
    {
        $download = $this->createDownload();

        // Simulate corrupt persisted data without adding setters to the entity.
        new ReflectionProperty(Download::class, 'externalDownloadId')->setValue($download, null);

        $this->expectClaimAttempt($download);
        $this->expectDownloaderKey();
        $this->expectNoSnapshotOrWrites();
        $this->clock->expects(self::never())->method('now');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The download has no external identifier.');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function claimThrowsExceptionWhenLeaseTimeoutIsZero(): void
    {
        $this->expectClaimAttempt($this->createDownload());
        $this->expectDownloaderKey();
        $this->expectNoSnapshotOrWrites();
        $this->clock->expects(self::once())->method('now')->willReturn($this->now);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The lease expiration time must be in the future.');

        ($this->createHandler(0))($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function claimReturnsNullWhenAnotherWorkerHoldsActiveLease(): void
    {
        $download = $this->createDownload();

        self::assertTrue($download->tryAcquireLease(
            new LeaseToken(str_repeat('a', 32)),
            $this->leaseExpiresAt,
            $this->now
        ));
        $before = clone $download;

        $this->expectClaimAttempt($download);
        $this->expectDownloaderKey();
        $this->expectNoSnapshotOrWrites();
        $this->clock->expects(self::once())->method('now')->willReturn($this->now);

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[1]);
        self::assertEquals($before, $download);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function throwsExceptionWhenDownloadIsNotFoundWhilePersistingSnapshot(): void
    {
        $download = $this->createDownload();

        $this->expectSyncWorkflow(
            $download,
            null,
            $this->createSnapshot(DownloadState::COMPLETED),
            clockTimes: [$this->now]
        );
        $this->expectSyncSaves($download);
        $this->downloadStateMachine->expects(self::never())->method('apply');

        $this->expectException(DownloadNotFoundException::class);
        $this->expectExceptionMessage('Download "1" was not found.');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[DataProvider('lostLeaseTokens')]
    public function doesNotPersistSnapshotWhenLeaseTokenDoesNotMatch(?string $otherToken): void
    {
        $download = $this->createDownload();
        $reloadedDownload = $this->createDownload(
            externalId: new ExternalDownloadID($this->externalId->getValue())
        );

        if ($otherToken !== null) {
            // Another worker may acquire the lease once the first attempt has expired.
            $acquiredAt = $this->leaseExpiresAt;
            self::assertTrue($reloadedDownload->tryAcquireLease(
                new LeaseToken($otherToken),
                $acquiredAt->modify('+1 minute'),
                $acquiredAt
            ));
        }
        $before = clone $reloadedDownload;

        $this->expectSyncWorkflow(
            $download,
            $reloadedDownload,
            $this->createSnapshot(DownloadState::COMPLETED),
            clockTimes: [$this->now]
        );
        $this->expectSyncSaves($download);
        $this->downloadStateMachine->expects(self::never())->method('apply');

        ($this->handler)($this->command);

        self::assertNull($this->transactionResults[2]);
        self::assertEquals($before, $reloadedDownload, 'A lost lease must be left untouched.');
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function releasesLeaseWithoutApplyingSnapshotWhenDownloadCannotBeSynced(): void
    {
        $this->assertSnapshotIsSkipped($this->createReloadedDownload(DownloadStatus::COMPLETED));
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function releasesLeaseWithoutApplyingSnapshotWhenDownloaderIsMissing(): void
    {
        $reloadedDownload = $this->createReloadedDownload();

        new ReflectionProperty(Download::class, 'downloader')->setValue($reloadedDownload, null);

        $this->assertSnapshotIsSkipped($reloadedDownload);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function releasesLeaseWithoutApplyingSnapshotWhenExternalIdHasChanged(): void
    {
        $this->assertSnapshotIsSkipped($this->createReloadedDownload(
            externalId: new ExternalDownloadID('958d207ee93a91a3')
        ));
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function releasesLeaseWithoutApplyingSnapshotWhenExternalIdIsMissing(): void
    {
        $reloadedDownload = $this->createReloadedDownload();
        new ReflectionProperty(Download::class, 'externalDownloadId')->setValue($reloadedDownload, null);

        $this->assertSnapshotIsSkipped($reloadedDownload);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[DataProvider('snapshotTransitions')]
    public function appliesSnapshotAndReleasesLease(
        DownloadStatus $initialStatus,
        DownloadState $snapshotState,
        ?DownloadTransition $transition,
        DownloadStatus $expectedStatus
    ): void {
        $download = $this->createDownload($initialStatus);
        $reloadedDownload = $this->createReloadedDownload($initialStatus);
        $before = clone $reloadedDownload;
        $snapshot = $this->createSnapshot($snapshotState, 'The backend reported an error.');

        $this->expectSyncWorkflow($download, $reloadedDownload, $snapshot);
        $this->expectSnapshotTransition($reloadedDownload, $transition, $expectedStatus);
        $this->expectSyncSaves(
            $download,
            $reloadedDownload,
            function (Download $actual) use ($before, $transition, $expectedStatus, $snapshot): void {
                $this->assertSnapshotResult(
                    $before,
                    $actual,
                    $transition,
                    $expectedStatus,
                    $snapshot->errorMessage
                );
            }
        );

        ($this->handler)($this->command);

        $this->assertSyncCompleted();
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[DataProvider('failureMessages')]
    public function persistsFailureMessage(?string $errorMessage, string $expectedMessage): void
    {
        $download = $this->createDownload();
        $reloadedDownload = $this->createReloadedDownload();
        $before = clone $reloadedDownload;

        $this->expectSyncWorkflow(
            $download,
            $reloadedDownload,
            $this->createSnapshot(DownloadState::FAILED, $errorMessage)
        );
        $this->expectSnapshotTransition($reloadedDownload, DownloadTransition::FAIL, DownloadStatus::FAILED);
        $this->expectSyncSaves(
            $download,
            $reloadedDownload,
            function (Download $actual) use ($before, $expectedMessage): void {
                $this->assertSnapshotResult(
                    $before,
                    $actual,
                    DownloadTransition::FAIL,
                    DownloadStatus::FAILED,
                    $expectedMessage
                );
            }
        );

        ($this->handler)($this->command);

        $this->assertSyncCompleted();
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function doesNotSaveOrReleaseLeaseWhenStatusTransitionFails(): void
    {
        $download = $this->createDownload();
        $reloadedDownload = $this->createReloadedDownload();
        $before = clone $reloadedDownload;
        $failure = new RuntimeException('Transition failed.');

        $this->expectSyncWorkflow(
            $download,
            $reloadedDownload,
            $this->createSnapshot(DownloadState::COMPLETED)
        );
        $this->expectSyncSaves($download);
        $this->downloadStateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($reloadedDownload), DownloadTransition::COMPLETE)
            ->willReturnCallback(function () use ($failure): never {
                $this->assertTransaction(2, 'downloadStateMachine->apply', 1);

                throw $failure;
            });

        $this->expectExceptionObject($failure);

        try {
            ($this->handler)($this->command);
        } finally {
            self::assertEquals($before, $reloadedDownload);
            self::assertNull($this->activeTransaction);
        }
    }

    private function createHandler(int $syncTimeoutSeconds = self::SYNC_TIMEOUT_SECONDS): SyncDownloadHandler
    {
        return new SyncDownloadHandler(
            $this->leaseTokenGenerator,
            $this->tm,
            $this->downloadRepository,
            $this->downloader,
            $this->clock,
            $this->downloadStateMachine,
            $syncTimeoutSeconds
        );
    }

    /**
     * @throws DateMalformedStringException
     */
    private function createDownload(DownloadStatus $status = DownloadStatus::DOWNLOADING, ?ExternalDownloadID $externalId = null): Download
    {
        $download = new Download(
            new DownloadID($this->command->downloadId->getValue()),
            new DownloadSourceID(10),
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, '1/'),
            $this->now->modify('-5 minutes')
        );

        if ($status === DownloadStatus::PENDING) {
            return $download;
        }

        $fixtureStateMachine = self::createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine
            ->method('apply')
            ->willReturnCallback(static fn (Download $download, DownloadTransition $transition): DownloadStatus => match ($transition) {
                DownloadTransition::START => DownloadStatus::STARTED,
                DownloadTransition::START_DOWNLOADING, DownloadTransition::RESUME => DownloadStatus::DOWNLOADING,
                DownloadTransition::PAUSE => DownloadStatus::PAUSED,
                DownloadTransition::COMPLETE => DownloadStatus::COMPLETED,
                DownloadTransition::FAIL => DownloadStatus::FAILED,
                DownloadTransition::CANCEL => DownloadStatus::CANCELLED,
                DownloadTransition::REQUEUE => DownloadStatus::PENDING,
            });

        $download->applyStart(
            DownloaderKey::ARIA2,
            $externalId ?? $this->externalId,
            new LeaseToken(str_repeat('a', 32)),
            $this->now->modify('-3 minutes'),
            $this->now->modify('-4 minutes'),
            $fixtureStateMachine
        );

        if ($status === DownloadStatus::STARTED) {
            return $download;
        }

        $download->applyStartDownloading($this->now->modify('-3 minutes'), $fixtureStateMachine);
        $changedAt = $this->now->modify('-2 minutes');

        match ($status) {
            DownloadStatus::DOWNLOADING => null,
            DownloadStatus::PAUSED => $download->applyPause($changedAt, $fixtureStateMachine),
            DownloadStatus::COMPLETED => $download->applyComplete($changedAt, $fixtureStateMachine),
            DownloadStatus::FAILED => $download->applyFail('Existing failure.', $changedAt, $fixtureStateMachine),
            DownloadStatus::CANCELLED => $download->applyCancel($changedAt, $fixtureStateMachine),
            default => throw new LogicException('Unexpected fixture status.'),
        };

        return $download;
    }

    /**
     * @throws DateMalformedStringException
     */
    private function createReloadedDownload(DownloadStatus $status = DownloadStatus::DOWNLOADING, ?ExternalDownloadID $externalId = null): Download
    {
        $download = $this->createDownload(
            $status,
            $externalId ?? new ExternalDownloadID($this->externalId->getValue())
        );

        // Rehydration creates new VO instances with the same persisted values.
        self::assertTrue($download->tryAcquireLease(
            new LeaseToken($this->leaseToken->getValue()),
            $this->leaseExpiresAt,
            $this->now
        ));

        return $download;
    }

    private function createSnapshot(DownloadState $state, ?string $errorMessage = null): DownloadSnapshot
    {
        return new DownloadSnapshot($state, 1000, 10000, 100, $errorMessage);
    }

    private function expectGenerateLeaseToken(): void
    {
        $this->leaseTokenGenerator->expects(self::once())->method('generate')->willReturn($this->leaseToken);
    }

    private function expectDownloaderKey(): void
    {
        $this->downloader->method('getKey')->willReturn(DownloaderKey::ARIA2);
    }

    private function expectClaimAttempt(?Download $download): void
    {
        $this->expectGenerateLeaseToken();
        $this->expectTransactional(1);
        $this->expectDownloadLookup([['transaction' => 1, 'result' => $download]]);
    }

    /** @param list<DateTimeImmutable>|null $clockTimes */
    private function expectSyncWorkflow(
        Download $download,
        ?Download $reloadedDownload,
        DownloadSnapshot $snapshot,
        ?array $clockTimes = null
    ): void {
        $this->expectGenerateLeaseToken();
        $this->expectTransactional(2);
        $this->expectDownloadLookup([
            ['transaction' => 1, 'result' => $download],
            ['transaction' => 2, 'result' => $reloadedDownload],
        ]);
        $this->expectDownloaderKey();

        $clockTimes ??= [$this->now, $this->snapshotAt];
        $this->clock->expects(self::exactly(count($clockTimes)))->method('now')->willReturn(...$clockTimes);

        $this->downloader
            ->expects(self::once())
            ->method('getStatus')
            ->with(self::identicalTo($download->getExternalDownloadId()))
            ->willReturnCallback(function (ExternalDownloadID $id) use ($snapshot): DownloadSnapshot {
                self::assertNull($this->activeTransaction, 'getStatus() must run outside a transaction.');
                self::assertSame(1, $this->transactionCount, 'Fetch the snapshot before starting transaction #2.');
                self::assertSame(1, $this->saveCount, 'Save the claim before querying the downloader.');
                self::assertSame($this->transactionResults[1], $id);

                return $snapshot;
            });
    }

    private function expectNoSnapshotOrWrites(): void
    {
        $this->downloader->expects(self::never())->method('getStatus');
        $this->downloadRepository->expects(self::never())->method('save');
        $this->downloadStateMachine->expects(self::never())->method('apply');
    }

    private function expectTransactional(int $count): void
    {
        $this->tm
            ->expects(self::exactly($count))
            ->method('transactional')
            ->willReturnCallback(function (callable $operation): mixed {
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
            });
    }

    /** @param list<array{transaction: int, result: Download|null}> $expectedCalls */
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

    /**
     * @param list<array{
     *     transaction: int,
     *     download: Download,
     *     callback: callable(Download): void
     * }> $expectedCalls
     */
    private function expectDownloadSave(array $expectedCalls): void
    {
        $calls = 0;

        $this->downloadRepository
            ->expects(self::exactly(count($expectedCalls)))
            ->method('save')
            ->willReturnCallback(function (Download $download) use ($expectedCalls, &$calls): void {
                $expected = $expectedCalls[$calls++];

                $this->assertTransaction($expected['transaction'], 'downloadRepository->save', $calls);

                self::assertSame($expected['download'], $download);

                $this->saveCount++;

                $expected['callback']($download);
            });
    }

    private function expectSyncSaves(
        Download $claimedDownload,
        ?Download $persistedDownload = null,
        ?callable $assertPersisted = null
    ): void {
        $beforeClaim = clone $claimedDownload;
        $expectedCalls = [
            [
                'transaction' => 1,
                'download' => $claimedDownload,
                'callback' => function (Download $actual) use ($beforeClaim): void {
                    self::assertSame($this->leaseToken, $actual->getLeaseToken());
                    self::assertEquals($this->leaseExpiresAt, $actual->getLeaseExpiresAt());
                    self::assertSame($beforeClaim->getStatus(), $actual->getStatus());
                    self::assertSame($beforeClaim->getUpdatedAt(), $actual->getUpdatedAt());
                    self::assertSame($beforeClaim->getExternalDownloadId(), $actual->getExternalDownloadId());
                },
            ],
        ];

        if ($persistedDownload !== null) {
            $expectedCalls[] = [
                'transaction' => 2,
                'download' => $persistedDownload,
                'callback' => static function (Download $actual) use ($assertPersisted): void {
                    self::assertNull($actual->getLeaseToken(), 'Release the lease before saving the snapshot.');
                    self::assertNull($actual->getLeaseExpiresAt());

                    if ($assertPersisted !== null) {
                        $assertPersisted($actual);
                    }
                },
            ];
        }

        $this->expectDownloadSave($expectedCalls);
    }

    private function expectSnapshotTransition(Download $download, ?DownloadTransition $transition, DownloadStatus $expectedStatus): void
    {
        if ($transition === null) {
            $this->downloadStateMachine->expects(self::never())->method('apply');

            return;
        }

        $this->downloadStateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($download), $transition)
            ->willReturnCallback(function () use ($expectedStatus): DownloadStatus {
                $this->assertTransaction(2, 'downloadStateMachine->apply', 1);

                return $expectedStatus;
            });
    }

    /**
     * @throws DateMalformedStringException
     */
    private function assertSnapshotIsSkipped(Download $reloadedDownload): void
    {
        $download = $this->createDownload();
        $expected = clone $reloadedDownload;

        $expected->releaseLease(new LeaseToken($this->leaseToken->getValue()));

        $this->expectSyncWorkflow(
            $download,
            $reloadedDownload,
            $this->createSnapshot(DownloadState::COMPLETED),
            [$this->now]
        );
        $this->downloadStateMachine->expects(self::never())->method('apply');
        $this->expectSyncSaves(
            $download,
            $reloadedDownload,
            static function (Download $actual) use ($expected): void {
                self::assertEquals($expected, $actual);
            }
        );

        ($this->handler)($this->command);

        $this->assertSyncCompleted();
    }

    private function assertSnapshotResult(
        Download $before,
        Download $actual,
        ?DownloadTransition $transition,
        DownloadStatus $expectedStatus,
        ?string $expectedError
    ): void {
        self::assertSame($expectedStatus, $actual->getStatus());
        self::assertSame(
            $transition === null ? $before->getUpdatedAt() : $this->snapshotAt,
            $actual->getUpdatedAt()
        );
        self::assertSame($before->getId(), $actual->getId());
        self::assertSame($before->getDownloader(), $actual->getDownloader());
        self::assertSame($before->getExternalDownloadId(), $actual->getExternalDownloadId());
        self::assertSame($before->getCreatedAt(), $actual->getCreatedAt());
        self::assertSame($before->getStartedAt(), $actual->getStartedAt());
        self::assertSame(
            $transition === DownloadTransition::FAIL ? $expectedError : $before->getError(),
            $actual->getError()
        );

        $fields = [
            'getPausedAt' => DownloadTransition::PAUSE,
            'getCompletedAt' => DownloadTransition::COMPLETE,
            'getFailedAt' => DownloadTransition::FAIL,
            'getCanceledAt' => DownloadTransition::CANCEL,
        ];

        foreach ($fields as $getter => $timestampTransition) {
            self::assertSame(
                $transition === $timestampTransition ? $this->snapshotAt : $before->{$getter}(),
                $actual->{$getter}(),
                $getter
            );
        }
    }

    private function assertSyncCompleted(): void
    {
        self::assertSame($this->externalId, $this->transactionResults[1]);
        self::assertNull($this->transactionResults[2]);
        self::assertNull($this->activeTransaction);
    }

    private function assertTransaction(int $expected, string $method, int $call): void
    {
        self::assertSame($expected, $this->activeTransaction, sprintf(
            'Call #%d to %s was expected in transaction #%d, but occurred in transaction #%s.',
            $call,
            $method,
            $expected,
            $this->activeTransaction ?? 'none'
        ));
    }
}
