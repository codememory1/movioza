<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\Entity;

use DateMalformedStringException;
use DateTimeImmutable;
use InvalidArgumentException;
use Movioza\MediaProcessing\Domain\Entity\DownloadSource;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Enum\DownloadSourceType;
use Movioza\MediaProcessing\Domain\Enum\MediaSourceStatus;
use Movioza\MediaProcessing\Domain\Enum\MediaSourceTransition;
use Movioza\MediaProcessing\Domain\Exception\MediaSourceTransitionNotAllowedException;
use Movioza\MediaProcessing\Domain\StateMachine\MediaSourceStateMachineInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MediaSourceTest extends TestCase
{
    private const string MAGNET = 'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567';

    private MediaSource $mediaSource;

    private MediaSourceID $id;

    private MediaID $mediaId;

    private PageUrl $pageUrl;

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $resolvingAt;

    private DateTimeImmutable $changedAt;

    /**
     * @throws DateMalformedStringException
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->id = new MediaSourceID(1);
        $this->mediaId = new MediaID(2);
        $this->pageUrl = new PageUrl('https://example.com/torrent/1');
        $this->createdAt = new DateTimeImmutable('2026-12-13T00:00:00+00:00');
        $this->resolvingAt = $this->createdAt->modify('+1 minute');
        $this->changedAt = $this->createdAt->modify('+2 minutes');

        $this->mediaSource = new MediaSource(
            $this->id,
            $this->mediaId,
            $this->pageUrl,
            $this->createdAt
        );
    }

    #[Test]
    public function createsPendingMediaSource(): void
    {
        self::assertSame($this->id, $this->mediaSource->getId());
        self::assertSame($this->mediaId, $this->mediaSource->getMediaId());
        self::assertSame($this->pageUrl, $this->mediaSource->getPageUrl());
        self::assertSame($this->createdAt, $this->mediaSource->getCreatedAt());

        self::assertSame(MediaSourceStatus::PENDING, $this->mediaSource->getStatus());
        self::assertSame([], $this->mediaSource->getDownloadSources());

        self::assertNull($this->mediaSource->getErrorMessage());
        self::assertNull($this->mediaSource->getResolvingAt());
        self::assertNull($this->mediaSource->getResolvedAt());
        self::assertNull($this->mediaSource->getFailedAt());
        self::assertNull($this->mediaSource->getUpdatedAt());
    }

    #[Test]
    public function startsResolvingAndRecordsTime(): void
    {
        $this->mediaSource->applyStartResolving(
            $this->resolvingAt,
            $this->expectTransition(
                MediaSourceTransition::START_RESOLVING,
                MediaSourceStatus::RESOLVING
            )
        );

        self::assertSame(MediaSourceStatus::RESOLVING, $this->mediaSource->getStatus());
        self::assertSame($this->resolvingAt, $this->mediaSource->getResolvingAt());
        self::assertSame($this->resolvingAt, $this->mediaSource->getUpdatedAt());
        self::assertSame($this->createdAt, $this->mediaSource->getCreatedAt());

        self::assertNull($this->mediaSource->getErrorMessage());
        self::assertNull($this->mediaSource->getResolvedAt());
        self::assertNull($this->mediaSource->getFailedAt());
    }

    #[Test]
    public function resolvesMediaSourceAndPreservesAttachedSources(): void
    {
        $this->startResolving();
        $this->addMagnetSource(10, $this->resolvingAt);

        $sources = $this->mediaSource->getDownloadSources();

        $this->mediaSource->applyResolve(
            $this->changedAt,
            $this->expectTransition(
                MediaSourceTransition::RESOLVE,
                MediaSourceStatus::RESOLVED
            )
        );

        self::assertSame(MediaSourceStatus::RESOLVED, $this->mediaSource->getStatus());
        self::assertSame($this->changedAt, $this->mediaSource->getResolvedAt());
        self::assertSame($this->changedAt, $this->mediaSource->getUpdatedAt());
        self::assertSame($this->resolvingAt, $this->mediaSource->getResolvingAt());
        self::assertSame($this->createdAt, $this->mediaSource->getCreatedAt());
        self::assertSame($sources, $this->mediaSource->getDownloadSources());

        self::assertNull($this->mediaSource->getErrorMessage());
        self::assertNull($this->mediaSource->getFailedAt());
    }

    #[Test]
    public function failsMediaSourceAndRecordsErrorAndTime(): void
    {
        $this->startResolving();
        $this->addMagnetSource(10, $this->resolvingAt);

        $sources = $this->mediaSource->getDownloadSources();
        $message = 'Tracker page contains no supported download source.';

        $this->mediaSource->applyFail(
            $message,
            $this->changedAt,
            $this->expectTransition(
                MediaSourceTransition::FAIL,
                MediaSourceStatus::FAILED
            )
        );

        self::assertSame(
            MediaSourceStatus::FAILED,
            $this->mediaSource->getStatus()
        );
        self::assertSame($message, $this->mediaSource->getErrorMessage());
        self::assertSame($this->changedAt, $this->mediaSource->getFailedAt());
        self::assertSame($this->changedAt, $this->mediaSource->getUpdatedAt());
        self::assertSame($this->resolvingAt, $this->mediaSource->getResolvingAt());
        self::assertSame($this->createdAt, $this->mediaSource->getCreatedAt());
        self::assertSame($sources, $this->mediaSource->getDownloadSources());
        self::assertNull($this->mediaSource->getResolvedAt());
    }

    /**
     * @return iterable<string, array{MediaSourceTransition}>
     */
    public static function transitions(): iterable
    {
        foreach (MediaSourceTransition::cases() as $transition) {
            yield $transition->value => [$transition];
        }
    }

    #[Test]
    #[DataProvider('transitions')]
    public function throwsExceptionWithoutChangingStateWhenTransitionIsRejected(MediaSourceTransition $transition): void
    {
        if ($transition !== MediaSourceTransition::START_RESOLVING) {
            $this->startResolving();
            $this->addMagnetSource(10, $this->resolvingAt);
        }

        $before = $this->snapshot();

        $exception = new MediaSourceTransitionNotAllowedException(
            $this->mediaSource->getStatus(),
            $transition
        );

        $stateMachine = $this->createMock(
            MediaSourceStateMachineInterface::class
        );

        $stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($this->mediaSource), $transition)
            ->willThrowException($exception);

        try {
            match ($transition) {
                MediaSourceTransition::START_RESOLVING => $this->mediaSource->applyStartResolving(
                    $this->changedAt,
                    $stateMachine
                ),
                MediaSourceTransition::RESOLVE => $this->mediaSource->applyResolve(
                    $this->changedAt,
                    $stateMachine
                ),
                MediaSourceTransition::FAIL => $this->mediaSource->applyFail(
                    'Resolution failed.',
                    $this->changedAt,
                    $stateMachine
                ),
            };

            self::fail('Expected a rejected transition.');
        } catch (MediaSourceTransitionNotAllowedException $caught) {
            self::assertSame($exception, $caught);
        }

        self::assertSame($before, $this->snapshot());
    }

    /**
     * @return iterable<string, array{DownloadSourceType, string}>
     */
    public static function downloadSources(): iterable
    {
        yield 'magnet' => [DownloadSourceType::MAGNET, self::MAGNET,];

        yield 'torrent' => [
            DownloadSourceType::TORRENT,
            '/var/torrents/movie.torrent',
        ];
    }

    #[Test]
    #[DataProvider('downloadSources')]
    public function addsDownloadSourceAndRecordsOwnerAndTime(DownloadSourceType $type, string $source): void
    {
        $id = new DownloadSourceID(10);

        self::assertTrue($this->mediaSource->addDownloadSource(
            $id,
            $type,
            $source,
            $this->changedAt
        ));

        $sources = $this->mediaSource->getDownloadSources();

        self::assertCount(1, $sources);
        self::assertTrue(array_is_list($sources));

        $downloadSource = $sources[0];

        self::assertInstanceOf(DownloadSource::class, $downloadSource);
        self::assertSame($id, $downloadSource->getId());
        self::assertSame($this->mediaSource, $downloadSource->getMediaSource());
        self::assertSame($type, $downloadSource->getType());
        self::assertSame($source, $downloadSource->getSource());
        self::assertSame($this->changedAt, $downloadSource->getCreatedAt());
        self::assertSame($this->changedAt, $this->mediaSource->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function distinguishesDownloadSourcesByIdAndFindsThemByIdValue(): void
    {
        $this->addMagnetSource(10);

        $later = $this->changedAt->modify('+1 minute');
        $this->addMagnetSource(20, $later);

        $sources = $this->mediaSource->getDownloadSources();

        self::assertCount(2, $sources);

        self::assertSame(
            $sources[0],
            $this->mediaSource->findDownloadSourceById(new DownloadSourceID(10))
        );
        self::assertSame(
            $sources[1],
            $this->mediaSource->findDownloadSourceById(new DownloadSourceID(20))
        );

        self::assertTrue(
            $this->mediaSource->hasDownloadSource(new DownloadSourceID(20))
        );
        self::assertSame($later, $this->mediaSource->getUpdatedAt());
    }

    #[Test]
    #[TestWith([false], 'empty collection')]
    #[TestWith([true], 'non-empty collection')]
    public function returnsNullAndFalseForMissingDownloadSource(bool $hasSources): void
    {
        if ($hasSources) {
            $this->addMagnetSource(10);
        }

        $before = $this->snapshot();
        $missingId = new DownloadSourceID(99);

        self::assertNull($this->mediaSource->findDownloadSourceById($missingId));
        self::assertFalse($this->mediaSource->hasDownloadSource($missingId));
        self::assertSame($before, $this->snapshot());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function doesNotReplaceDuplicateSourceOrChangeUpdateTime(): void
    {
        $this->addMagnetSource(10);

        $before = $this->snapshot();

        // A separate VO instance with the same value is still a duplicate ID.
        self::assertFalse($this->mediaSource->addDownloadSource(
            new DownloadSourceID(10),
            DownloadSourceType::TORRENT,
            '/var/torrents/another.torrent',
            $this->changedAt->modify('+1 minute')
        ));

        self::assertSame($before, $this->snapshot());
    }

    #[Test]
    public function throwsExceptionWithoutChangingStateWhenSourceIsBlank(): void
    {
        $this->addMagnetSource(10, $this->resolvingAt);

        $before = $this->snapshot();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Download source cannot be empty.');

        try {
            $this->mediaSource->addDownloadSource(
                new DownloadSourceID(20),
                DownloadSourceType::MAGNET,
                '',
                $this->changedAt
            );
        } finally {
            self::assertSame($before, $this->snapshot());
        }
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function removesOnlyMatchingSourceAndReturnsSequentialList(): void
    {
        $this->addMagnetSource(10);
        $this->addMagnetSource(20);
        $this->addMagnetSource(30);

        $sources = $this->mediaSource->getDownloadSources();
        $removedAt = $this->changedAt->modify('+1 minute');

        self::assertTrue($this->mediaSource->removeDownloadSource(new DownloadSourceID(20), $removedAt));

        self::assertSame([$sources[0], $sources[2]], $this->mediaSource->getDownloadSources());
        self::assertTrue(array_is_list($this->mediaSource->getDownloadSources()));
        self::assertFalse($this->mediaSource->hasDownloadSource(new DownloadSourceID(20)));
        self::assertNull($this->mediaSource->findDownloadSourceById(new DownloadSourceID(20)));
        self::assertSame($removedAt, $this->mediaSource->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function removesLastDownloadSource(): void
    {
        $this->addMagnetSource(10);

        $removedAt = $this->changedAt->modify('+1 minute');

        self::assertTrue($this->mediaSource->removeDownloadSource(new DownloadSourceID(10), $removedAt));

        self::assertSame([], $this->mediaSource->getDownloadSources());
        self::assertSame($removedAt, $this->mediaSource->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    #[TestWith([false], 'empty collection')]
    #[TestWith([true], 'non-empty collection')]
    public function doesNotChangeStateWhenRemovingMissingSource(bool $hasSources): void
    {
        if ($hasSources) {
            $this->addMagnetSource(10);
        }

        $before = $this->snapshot();

        self::assertFalse($this->mediaSource->removeDownloadSource(
            new DownloadSourceID(99),
            $this->changedAt->modify('+1 minute')
        ));

        self::assertSame($before, $this->snapshot());
    }

    /**
     * Verifies delegation without defining the application's transition rules.
     */
    private function expectTransition(MediaSourceTransition $transition, MediaSourceStatus $result): MediaSourceStateMachineInterface
    {
        $stateMachine = $this->createMock(MediaSourceStateMachineInterface::class);

        $stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with(self::identicalTo($this->mediaSource), $transition)
            ->willReturn($result);

        return $stateMachine;
    }

    /**
     * Prepares the entity for resolution and failure tests.
     */
    private function startResolving(): void
    {
        $stateMachine = $this->createStub(MediaSourceStateMachineInterface::class);

        $stateMachine
            ->method('apply')
            ->willReturn(MediaSourceStatus::RESOLVING);

        $this->mediaSource->applyStartResolving(
            $this->resolvingAt,
            $stateMachine
        );
    }

    private function addMagnetSource(int $id, ?DateTimeImmutable $addedAt = null): void
    {
        self::assertTrue($this->mediaSource->addDownloadSource(
            new DownloadSourceID($id),
            DownloadSourceType::MAGNET,
            self::MAGNET,
            $addedAt ?? $this->changedAt
        ));
    }

    /**
     * Copies collection contents into an array.
     * A shallow clone of MediaSource would share its mutable Collection.
     *
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'id' => $this->mediaSource->getId(),
            'mediaId' => $this->mediaSource->getMediaId(),
            'pageUrl' => $this->mediaSource->getPageUrl(),
            'status' => $this->mediaSource->getStatus(),
            'errorMessage' => $this->mediaSource->getErrorMessage(),
            'downloadSources' => $this->mediaSource->getDownloadSources(),
            'resolvingAt' => $this->mediaSource->getResolvingAt(),
            'resolvedAt' => $this->mediaSource->getResolvedAt(),
            'failedAt' => $this->mediaSource->getFailedAt(),
            'createdAt' => $this->mediaSource->getCreatedAt(),
            'updatedAt' => $this->mediaSource->getUpdatedAt(),
        ];
    }
}
