<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\Entity;

use DateMalformedStringException;
use DateTimeImmutable;
use InvalidArgumentException;
use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\Enum\DownloaderKey;
use Movioza\MediaProcessing\Domain\Enum\DownloadStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadTransition;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\Exception\DownloadTransitionNotAllowedException;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\ExternalDownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DownloadTest extends TestCase
{
    private Download $download;

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $changedAt;

    private DateTimeImmutable $leaseExpiresAt;

    private LeaseToken $leaseToken;

    private ExternalDownloadID $externalDownloadId;

    /**
     * @throws DateMalformedStringException
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->createdAt = new DateTimeImmutable('2026-12-12T00:00:00+00:00');
        $this->changedAt = $this->createdAt->modify('+5 minutes');
        $this->leaseExpiresAt = $this->createdAt->modify('+10 minutes');
        $this->leaseToken = new LeaseToken(str_repeat('a', 32));
        $this->externalDownloadId = new ExternalDownloadID('948d207ee93a91a3');

        $this->download = new Download(
            new DownloadID(10),
            new DownloadSourceID(20),
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, '10/'),
            $this->createdAt
        );
    }

    #[Test]
    public function createsPendingDownload(): void
    {
        self::assertSame(10, $this->download->getId()->getValue());
        self::assertSame(20, $this->download->getDownloadSourceId()->getValue());

        self::assertSame(
            StorageKey::DOWNLOADS_LOCAL,
            $this->download->getDestination()->getStorageKey()
        );
        self::assertSame('10/', $this->download->getDestination()->getStoragePath());

        self::assertSame($this->createdAt, $this->download->getCreatedAt());
        self::assertNull($this->download->getUpdatedAt());
        self::assertSame(DownloadStatus::PENDING, $this->download->getStatus());

        self::assertTrue($this->download->isPending());
        self::assertFalse($this->download->isStarted());
        self::assertFalse($this->download->isDownloading());
        self::assertFalse($this->download->isPaused());
        self::assertFalse($this->download->isCompleted());

        self::assertNull($this->download->getDownloader());
        self::assertNull($this->download->getExternalDownloadId());
        self::assertNull($this->download->getError());
        self::assertNull($this->download->getLeaseToken());
        self::assertNull($this->download->getLeaseExpiresAt());
        self::assertNull($this->download->getStartedAt());
        self::assertNull($this->download->getPausedAt());
        self::assertNull($this->download->getCompletedAt());
        self::assertNull($this->download->getFailedAt());
        self::assertNull($this->download->getCanceledAt());
    }

    #[Test]
    public function startsDownloadAndRecordsDownloaderAndLease(): void
    {
        $this->download->applyStart(
            DownloaderKey::ARIA2,
            $this->externalDownloadId,
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::START,
                DownloadStatus::STARTED
            )
        );

        self::assertSame(DownloadStatus::STARTED, $this->download->getStatus());
        self::assertTrue($this->download->isStarted());
        self::assertFalse($this->download->isPending());

        self::assertSame(DownloaderKey::ARIA2, $this->download->getDownloader());
        self::assertSame($this->externalDownloadId, $this->download->getExternalDownloadId());
        self::assertSame($this->leaseToken, $this->download->getLeaseToken());
        self::assertSame($this->leaseExpiresAt, $this->download->getLeaseExpiresAt());
        self::assertSame($this->changedAt, $this->download->getStartedAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
        self::assertSame($this->createdAt, $this->download->getCreatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function startsDownloadingAndReleasesLeaseWithoutChangingStartTime(): void
    {
        $this->startDownload();

        $startedAt = $this->download->getStartedAt();

        $this->download->applyStartDownloading(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::START_DOWNLOADING,
                DownloadStatus::DOWNLOADING
            )
        );

        self::assertSame(DownloadStatus::DOWNLOADING, $this->download->getStatus());
        self::assertTrue($this->download->isDownloading());
        self::assertFalse($this->download->isStarted());

        self::assertNull($this->download->getLeaseToken());
        self::assertNull($this->download->getLeaseExpiresAt());

        self::assertSame($startedAt, $this->download->getStartedAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function pausesDownloadAndRecordsPauseTime(): void
    {
        $this->startDownloading();

        $this->download->applyPause(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::PAUSE,
                DownloadStatus::PAUSED
            )
        );

        self::assertSame(DownloadStatus::PAUSED, $this->download->getStatus());
        self::assertTrue($this->download->isPaused());
        self::assertFalse($this->download->isDownloading());

        self::assertSame($this->changedAt, $this->download->getPausedAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function resumesPausedDownload(): void
    {
        $this->pauseDownload();

        $this->download->applyResume(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::RESUME,
                DownloadStatus::DOWNLOADING
            )
        );

        self::assertSame(DownloadStatus::DOWNLOADING, $this->download->getStatus());
        self::assertTrue($this->download->isDownloading());
        self::assertFalse($this->download->isPaused());

        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function recordsLatestPauseTime(): void
    {
        $this->pauseDownload();

        $this->download->applyResume(
            $this->createdAt->modify('+4 minutes'),
            $this->stateMachineReturning(DownloadStatus::DOWNLOADING)
        );

        $this->download->applyPause(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::PAUSE,
                DownloadStatus::PAUSED
            )
        );

        self::assertSame($this->changedAt, $this->download->getPausedAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function completesDownloadAndRecordsCompletionTime(): void
    {
        $this->startDownloading();

        $this->download->applyComplete(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::COMPLETE,
                DownloadStatus::COMPLETED
            )
        );

        self::assertSame(DownloadStatus::COMPLETED, $this->download->getStatus());
        self::assertTrue($this->download->isCompleted());
        self::assertFalse($this->download->isDownloading());

        self::assertSame($this->changedAt, $this->download->getCompletedAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function failsDownloadAndRecordsErrorAndFailureTime(): void
    {
        $this->startDownloading();

        $this->download->applyFail(
            'Downloader failed.',
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::FAIL,
                DownloadStatus::FAILED
            )
        );

        self::assertSame(DownloadStatus::FAILED, $this->download->getStatus());
        self::assertFalse($this->download->isDownloading());
        self::assertFalse($this->download->isCompleted());

        self::assertSame('Downloader failed.', $this->download->getError());
        self::assertSame($this->changedAt, $this->download->getFailedAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function cancelsDownloadAndRecordsCancellationTime(): void
    {
        $this->startDownload();

        $this->download->applyCancel(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::CANCEL,
                DownloadStatus::CANCELLED
            )
        );

        self::assertSame(DownloadStatus::CANCELLED, $this->download->getStatus());
        self::assertFalse($this->download->isStarted());
        self::assertFalse($this->download->isCompleted());

        self::assertSame($this->changedAt, $this->download->getCanceledAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function requeueDownloadAndClearsLeaseExpiration(): void
    {
        $this->startDownload();

        $this->download->applyRequeue(
            $this->changedAt,
            $this->expectTransition(
                DownloadTransition::REQUEUE,
                DownloadStatus::PENDING
            )
        );

        self::assertSame(DownloadStatus::PENDING, $this->download->getStatus());
        self::assertTrue($this->download->isPending());
        self::assertFalse($this->download->isStarted());

        self::assertNull($this->download->getLeaseExpiresAt());
        self::assertSame($this->changedAt, $this->download->getUpdatedAt());
    }

    /**
     * @return iterable<string, array{DownloadTransition}>
     */
    public static function transitions(): iterable
    {
        foreach (DownloadTransition::cases() as $transition) {
            yield $transition->value => [$transition];
        }
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[DataProvider('transitions')]
    public function throwsExceptionWithoutChangingStateWhenTransitionIsRejected(
        DownloadTransition $transition
    ): void {
        $this->startDownload();

        $before = clone $this->download;

        $exception = new DownloadTransitionNotAllowedException(
            $this->download->getStatus(),
            $transition
        );

        $stateMachine = $this->createMock(DownloadStateMachineInterface::class);

        $stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($this->download), $transition)
            ->willThrowException($exception);

        try {
            $this->invokeTransition($transition, $stateMachine);

            self::fail('Expected a rejected transition.');
        } catch (DownloadTransitionNotAllowedException $caught) {
            self::assertSame($exception, $caught);
        }

        // Compare the snapshot's property values, not object identity.
        self::assertEquals($before, $this->download);
    }

    #[Test]
    public function acquiresAvailableLease(): void
    {
        self::assertTrue($this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->changedAt
        ));

        self::assertSame($this->leaseToken, $this->download->getLeaseToken());
        self::assertSame($this->leaseExpiresAt, $this->download->getLeaseExpiresAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[TestWith([false], 'another token')]
    #[TestWith([true], 'same token value')]
    public function doesNotReplaceActiveLease(bool $sameToken): void
    {
        $this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt
        );

        $candidate = new LeaseToken(str_repeat($sameToken ? 'a' : 'b', 32));

        self::assertFalse($this->download->tryAcquireLease(
            $candidate,
            $this->leaseExpiresAt->modify('+10 minutes'),
            $this->changedAt
        ));

        self::assertSame($this->leaseToken, $this->download->getLeaseToken());
        self::assertSame($this->leaseExpiresAt, $this->download->getLeaseExpiresAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[TestWith([0], 'expires exactly now')]
    #[TestWith([1], 'already expired')]
    public function replacesExpiredLease(int $secondsAfterExpiration): void
    {
        $this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt
        );

        $now = $this->leaseExpiresAt->modify("+$secondsAfterExpiration seconds");

        $newToken = new LeaseToken(str_repeat('b', 32));
        $newExpiration = $now->modify('+10 minutes');

        self::assertTrue($this->download->tryAcquireLease(
            $newToken,
            $newExpiration,
            $now
        ));

        self::assertSame($newToken, $this->download->getLeaseToken());
        self::assertSame($newExpiration, $this->download->getLeaseExpiresAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[TestWith([-1], 'expiration in the past')]
    #[TestWith([0], 'expiration equals now')]
    public function throwsExceptionWhenLeaseExpirationIsNotInFuture(int $secondsFromNow): void
    {
        $this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt
        );

        $before = clone $this->download;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The lease expiration time must be in the future.'
        );

        try {
            $this->download->tryAcquireLease(
                new LeaseToken(str_repeat('b', 32)),
                $this->changedAt->modify("$secondsFromNow seconds"),
                $this->changedAt
            );
        } finally {
            self::assertEquals($before, $this->download);
        }
    }

    #[Test]
    public function releasesLeaseForEqualTokenValue(): void
    {
        $this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt
        );

        // Equal values must match even when represented by different VO instances.
        $this->download->releaseLease(new LeaseToken($this->leaseToken->getValue()));

        self::assertNull($this->download->getLeaseToken());
        self::assertNull($this->download->getLeaseExpiresAt());
    }

    #[Test]
    public function preservesLeaseWhenTokenDoesNotMatch(): void
    {
        $this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt
        );

        $this->download->releaseLease(new LeaseToken(str_repeat('b', 32)));

        self::assertSame($this->leaseToken, $this->download->getLeaseToken());
        self::assertSame($this->leaseExpiresAt, $this->download->getLeaseExpiresAt());
    }

    #[Test]
    public function doesNothingWhenReleasingMissingLease(): void
    {
        $this->download->releaseLease($this->leaseToken);

        self::assertNull($this->download->getLeaseToken());
        self::assertNull($this->download->getLeaseExpiresAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[TestWith([-1, false], 'lease is still active')]
    #[TestWith([0, true], 'lease expires exactly now')]
    #[TestWith([1, true], 'lease has expired')]
    public function recoversStartedDownloadOnlyWhenLeaseHasExpired(int $secondsFromExpiration, bool $expected): void
    {
        $this->startDownload();

        $now = $this->leaseExpiresAt->modify(sprintf(
            '%+d seconds',
            $secondsFromExpiration
        ));

        self::assertSame($expected, $this->download->canRecoverStart($now));
    }

    #[Test]
    public function cannotRecoverStartedDownloadWithoutLease(): void
    {
        $this->startDownload();
        $this->download->releaseLease($this->leaseToken);

        self::assertFalse($this->download->canRecoverStart($this->leaseExpiresAt));
    }

    #[Test]
    public function cannotRecoverPendingDownloadEvenWhenLeaseHasExpired(): void
    {
        $this->download->tryAcquireLease(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt
        );

        self::assertFalse($this->download->canRecoverStart($this->leaseExpiresAt));
    }

    /**
     * Verifies delegation to the dependency for the operation under test.
     */
    private function expectTransition(
        DownloadTransition $transition,
        DownloadStatus $result
    ): DownloadStateMachineInterface {
        $stateMachine = $this->createMock(DownloadStateMachineInterface::class);

        $stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($this->download), $transition)
            ->willReturn($result);

        return $stateMachine;
    }

    /**
     * Prepares entity state without validating the application's transition graph.
     */
    private function stateMachineReturning(DownloadStatus $status): DownloadStateMachineInterface
    {
        $stateMachine = $this->createStub(DownloadStateMachineInterface::class);

        $stateMachine
            ->method('apply')
            ->willReturn($status);

        return $stateMachine;
    }

    /**
     * @throws DateMalformedStringException
     */
    private function startDownload(): void
    {
        $this->download->applyStart(
            DownloaderKey::ARIA2,
            $this->externalDownloadId,
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->createdAt->modify('+1 minute'),
            $this->stateMachineReturning(DownloadStatus::STARTED)
        );
    }

    /**
     * @throws DateMalformedStringException
     */
    private function startDownloading(): void
    {
        $this->startDownload();

        $this->download->applyStartDownloading(
            $this->createdAt->modify('+2 minutes'),
            $this->stateMachineReturning(DownloadStatus::DOWNLOADING)
        );
    }

    /**
     * @throws DateMalformedStringException
     */
    private function pauseDownload(): void
    {
        $this->startDownloading();

        $this->download->applyPause(
            $this->createdAt->modify('+3 minutes'),
            $this->stateMachineReturning(DownloadStatus::PAUSED)
        );
    }

    /**
     * Calls each public operation to verify its behavior when the dependency rejects it.
     *
     * @throws DateMalformedStringException
     */
    private function invokeTransition(DownloadTransition $transition, DownloadStateMachineInterface $stateMachine): void
    {
        match ($transition) {
            DownloadTransition::START => $this->download->applyStart(
                DownloaderKey::ARIA2,
                new ExternalDownloadID('958d207ee93a91a3'),
                new LeaseToken(str_repeat('b', 32)),
                $this->leaseExpiresAt->modify('+10 minutes'),
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::START_DOWNLOADING => $this->download->applyStartDownloading(
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::PAUSE => $this->download->applyPause(
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::RESUME => $this->download->applyResume(
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::COMPLETE => $this->download->applyComplete(
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::FAIL => $this->download->applyFail(
                'Downloader failed.',
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::CANCEL => $this->download->applyCancel(
                $this->changedAt,
                $stateMachine
            ),
            DownloadTransition::REQUEUE => $this->download->applyRequeue(
                $this->changedAt,
                $stateMachine
            ),
        };
    }
}
