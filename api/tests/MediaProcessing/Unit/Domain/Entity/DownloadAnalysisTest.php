<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\Entity;

use DateMalformedStringException;
use DateTimeImmutable;
use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisTransition;
use Movioza\MediaProcessing\Domain\Exception\DownloadAnalysisTransitionNotAllowedException;
use Movioza\MediaProcessing\Domain\StateMachine\DownloadAnalysisStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DownloadAnalysisTest extends TestCase
{
    private DownloadAnalysis $analysis;

    private DownloadID $downloadId;

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $startedAt;

    private DateTimeImmutable $changedAt;

    private DateTimeImmutable $leaseExpiresAt;

    private LeaseToken $leaseToken;

    /**
     * @throws DateMalformedStringException
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->downloadId = new DownloadID(10);
        $this->createdAt = new DateTimeImmutable('2026-12-13T00:00:00+00:00');
        $this->startedAt = $this->createdAt->modify('+1 minute');
        $this->changedAt = $this->createdAt->modify('+2 minutes');
        $this->leaseExpiresAt = $this->createdAt->modify('+10 minutes');
        $this->leaseToken = new LeaseToken(str_repeat('a', 32));

        $this->analysis = new DownloadAnalysis($this->downloadId, $this->createdAt);
    }

    #[Test]
    public function createsPendingAnalysis(): void
    {
        self::assertSame($this->downloadId, $this->analysis->getDownloadId());
        self::assertSame($this->createdAt, $this->analysis->getCreatedAt());
        self::assertSame(DownloadAnalysisStatus::PENDING, $this->analysis->getStatus());

        self::assertTrue($this->analysis->isPending());
        self::assertFalse($this->analysis->isProcessing());
        self::assertFalse($this->analysis->isCompleted());

        self::assertNull($this->analysis->getResult());
        self::assertNull($this->analysis->getError());
        self::assertNull($this->analysis->getLeaseToken());
        self::assertNull($this->analysis->getLeaseExpiresAt());
        self::assertNull($this->analysis->getStartedAt());
        self::assertNull($this->analysis->getCompletedAt());
        self::assertNull($this->analysis->getFailedAt());
        self::assertNull($this->analysis->getUpdatedAt());
    }

    #[Test]
    public function startsAnalysisAndRecordsLeaseAndStartTime(): void
    {
        $this->analysis->applyStart(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->startedAt,
            $this->expectTransition(
                DownloadAnalysisTransition::START,
                DownloadAnalysisStatus::PROCESSING
            )
        );

        self::assertSame(DownloadAnalysisStatus::PROCESSING, $this->analysis->getStatus());
        self::assertTrue($this->analysis->isProcessing());
        self::assertFalse($this->analysis->isPending());
        self::assertFalse($this->analysis->isCompleted());

        self::assertSame($this->leaseToken, $this->analysis->getLeaseToken());
        self::assertSame($this->leaseExpiresAt, $this->analysis->getLeaseExpiresAt());
        self::assertSame($this->startedAt, $this->analysis->getStartedAt());
        self::assertSame($this->startedAt, $this->analysis->getUpdatedAt());

        self::assertSame($this->downloadId, $this->analysis->getDownloadId());
        self::assertSame($this->createdAt, $this->analysis->getCreatedAt());

        self::assertNull($this->analysis->getResult());
        self::assertNull($this->analysis->getError());
        self::assertNull($this->analysis->getCompletedAt());
        self::assertNull($this->analysis->getFailedAt());
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function analysisResults(): iterable
    {
        yield 'empty result' => [[]];

        yield 'nested result' => [
            [
                'files' => [
                    [
                        'path' => '10/Example.Show.S01E01.mkv',
                        'season_number' => 1,
                        'episode_numbers' => [1],
                        'decision' => 'matched',
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $result
     */
    #[Test]
    #[DataProvider('analysisResults')]
    public function completesAnalysisAndStoresResultAndReleasesLease(array $result): void
    {
        $this->startAnalysis();

        $this->analysis->applyComplete(
            $result,
            $this->changedAt,
            $this->expectTransition(
                DownloadAnalysisTransition::COMPLETE,
                DownloadAnalysisStatus::COMPLETED
            )
        );

        self::assertSame(DownloadAnalysisStatus::COMPLETED, $this->analysis->getStatus());
        self::assertTrue($this->analysis->isCompleted());
        self::assertFalse($this->analysis->isPending());
        self::assertFalse($this->analysis->isProcessing());

        self::assertSame($result, $this->analysis->getResult());
        self::assertNull($this->analysis->getLeaseToken());
        self::assertNull($this->analysis->getLeaseExpiresAt());

        self::assertSame($this->changedAt, $this->analysis->getCompletedAt());
        self::assertSame($this->changedAt, $this->analysis->getUpdatedAt());
        self::assertSame($this->startedAt, $this->analysis->getStartedAt());
        self::assertSame($this->createdAt, $this->analysis->getCreatedAt());
        self::assertSame($this->downloadId, $this->analysis->getDownloadId());

        self::assertNull($this->analysis->getError());
        self::assertNull($this->analysis->getFailedAt());
    }

    #[Test]
    public function failsAnalysisAndRecordsErrorAndReleasesLease(): void
    {
        $this->startAnalysis();

        $error = 'Cannot analyze downloaded files.';

        $this->analysis->applyFail(
            $error,
            $this->changedAt,
            $this->expectTransition(
                DownloadAnalysisTransition::FAIL,
                DownloadAnalysisStatus::FAILED
            )
        );

        self::assertSame(DownloadAnalysisStatus::FAILED, $this->analysis->getStatus());
        self::assertFalse($this->analysis->isPending());
        self::assertFalse($this->analysis->isProcessing());
        self::assertFalse($this->analysis->isCompleted());

        self::assertSame($error, $this->analysis->getError());
        self::assertNull($this->analysis->getLeaseToken());
        self::assertNull($this->analysis->getLeaseExpiresAt());

        self::assertSame($this->changedAt, $this->analysis->getFailedAt());
        self::assertSame($this->changedAt, $this->analysis->getUpdatedAt());
        self::assertSame($this->startedAt, $this->analysis->getStartedAt());
        self::assertSame($this->createdAt, $this->analysis->getCreatedAt());
        self::assertSame($this->downloadId, $this->analysis->getDownloadId());

        self::assertNull($this->analysis->getResult());
        self::assertNull($this->analysis->getCompletedAt());
    }

    /**
     * @return iterable<string, array{DownloadAnalysisTransition}>
     */
    public static function transitions(): iterable
    {
        foreach (DownloadAnalysisTransition::cases() as $transition) {
            yield $transition->value => [$transition];
        }
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[DataProvider('transitions')]
    public function throwsExceptionWithoutChangingStateWhenTransitionIsRejected(DownloadAnalysisTransition $transition): void
    {
        if ($transition !== DownloadAnalysisTransition::START) {
            $this->startAnalysis();
        }

        $before = clone $this->analysis;

        $exception = new DownloadAnalysisTransitionNotAllowedException(
            $this->analysis->getStatus(),
            $transition
        );

        $stateMachine = $this->createMock(DownloadAnalysisStateMachineInterface::class);

        $stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($this->analysis), $transition)
            ->willThrowException($exception);

        try {
            match ($transition) {
                DownloadAnalysisTransition::START => $this->analysis->applyStart(
                    new LeaseToken(str_repeat('b', 32)),
                    $this->leaseExpiresAt->modify('+10 minutes'),
                    $this->changedAt,
                    $stateMachine
                ),
                DownloadAnalysisTransition::COMPLETE => $this->analysis->applyComplete(
                    ['files' => []],
                    $this->changedAt,
                    $stateMachine
                ),
                DownloadAnalysisTransition::FAIL => $this->analysis->applyFail(
                    'Analysis failed.',
                    $this->changedAt,
                    $stateMachine
                ),
            };

            self::fail('Expected a rejected transition.');
        } catch (DownloadAnalysisTransitionNotAllowedException $caught) {
            self::assertSame($exception, $caught);
        }

        // Compare all property values against the snapshot, including lease and dates.
        self::assertEquals($before, $this->analysis);
    }

    /**
     * Checks delegation without defining the application's transition rules.
     */
    private function expectTransition(DownloadAnalysisTransition $transition, DownloadAnalysisStatus $result): DownloadAnalysisStateMachineInterface
    {
        $stateMachine = $this->createMock(DownloadAnalysisStateMachineInterface::class);

        $stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($this->analysis), $transition)
            ->willReturn($result);

        return $stateMachine;
    }

    /**
     * Prepares an analysis with an active lease for completion and failure tests.
     */
    private function startAnalysis(): void
    {
        $stateMachine = $this->createStub(DownloadAnalysisStateMachineInterface::class);

        $stateMachine
            ->method('apply')
            ->willReturn(DownloadAnalysisStatus::PROCESSING);

        $this->analysis->applyStart(
            $this->leaseToken,
            $this->leaseExpiresAt,
            $this->startedAt,
            $stateMachine
        );
    }
}
