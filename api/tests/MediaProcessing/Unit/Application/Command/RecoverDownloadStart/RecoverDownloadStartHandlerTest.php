<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Application\Command\RecoverDownloadStart;

use DateMalformedStringException;
use DateTimeImmutable;
use Movioza\MediaProcessing\Application\Command\RecoverDownloadStart\RecoverDownloadStartCommand;
use Movioza\MediaProcessing\Application\Command\RecoverDownloadStart\RecoverDownloadStartHandler;
use Movioza\MediaProcessing\Application\Exception\DownloadNotFoundException;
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

final class RecoverDownloadStartHandlerTest extends TestCase
{
    private TransactionManagerInterface&MockObject $tm;
    private DownloadRepositoryInterface&MockObject $downloadRepository;
    private ClockInterface&MockObject $clock;
    private DownloadStateMachineInterface&MockObject $downloadStateMachine;

    private bool $insideTransaction;
    private DownloadID $downloadId;
    private DateTimeImmutable $now;

    private RecoverDownloadStartCommand $command;
    private RecoverDownloadStartHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tm = $this->createMock(TransactionManagerInterface::class);
        $this->downloadRepository = $this->createMock(DownloadRepositoryInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->downloadStateMachine = $this->createMock(DownloadStateMachineInterface::class);

        $this->insideTransaction = false;
        $this->downloadId = new DownloadID(1);
        $this->now = new DateTimeImmutable('2026-12-15T00:00:00+00:00');

        $this->command = new RecoverDownloadStartCommand($this->downloadId);
        $this->handler = new RecoverDownloadStartHandler(
            $this->tm,
            $this->downloadRepository,
            $this->clock,
            $this->downloadStateMachine
        );
    }

    /**
     * @throws DateMalformedStringException
     */
    public static function nonRecoverableDownloads(): iterable
    {
        $fixtureStateMachine = self::createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine->method('apply')->willReturn(DownloadStatus::DOWNLOADING);

        $now = new DateTimeImmutable('2026-12-15T00:00:00+00:00');
        $download = new Download(
            new DownloadID(1),
            new DownloadSourceID(10),
            new StorageLocation(
                StorageKey::DOWNLOADS_LOCAL,
                "1/"
            ),
            new DateTimeImmutable('2026-12-15T00:00:00+00:00'),
        );

        $startedDownload = clone $download;
        $startedDownload->applyStart(
            DownloaderKey::ARIA2,
            new ExternalDownloadID('2092dd1ea78d6638'),
            new LeaseToken('b468a0097638d5896633d1d135caddb6'),
            $now->modify('+2 minutes'),
            $now->modify('+1 minutes'),
            $fixtureStateMachine
        );

        yield 'pending' => [$download];
        yield 'started with an unexpired lease' => [$startedDownload];
    }

    #[Test]
    public function throwsExceptionWhenDownloadNotFound(): void
    {
        $this->expectTransactional();
        $this->expectFindByIdForUpdate(null);

        $this->clock->expects(self::never())->method('now');
        $this->downloadStateMachine->expects(self::never())->method('apply');
        $this->downloadRepository->expects(self::never())->method('save');

        self::expectException(DownloadNotFoundException::class);
        self::expectExceptionMessage("Download \"{$this->downloadId->getValue()}\" was not found.");

        ($this->handler)($this->command);
    }

    #[Test]
    #[DataProvider(methodName: 'nonRecoverableDownloads')]
    public function doesNotRequeueAndSaveDownloadWhenStartCannotBeRecovered(Download $download): void
    {
        $this->expectTransactional();
        $this->expectFindByIdForUpdate($download);

        $this->clock
            ->expects(self::once())
            ->method('now')
            ->willReturn($this->now);

        $this->downloadStateMachine->expects(self::never())->method('apply');
        $this->downloadRepository->expects(self::never())->method('save');

        ($this->handler)($this->command);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function successApplyRequeueAndSave(): void
    {
        $fixtureStateMachine = $this->createStub(DownloadStateMachineInterface::class);
        $fixtureStateMachine->method('apply')->willReturn(DownloadStatus::STARTED);

        $download = $this->createDownload();
        $download->applyStart(
            DownloaderKey::ARIA2,
            new ExternalDownloadID('2092dd1ea78d6638'),
            new LeaseToken('b468a0097638d5896633d1d135caddb6'),
            $this->now->modify('-2 minutes'),
            $this->now->modify('+1 minutes'),
            $fixtureStateMachine
        );

        $this->expectTransactional();
        $this->expectFindByIdForUpdate($download);

        $this->clock
            ->expects(self::once())
            ->method('now')
            ->willReturn($this->now);

        $this->downloadStateMachine
            ->expects(self::once())
            ->method('apply')
            ->with($download, DownloadTransition::REQUEUE)
            ->willReturn(DownloadStatus::PENDING);

        $this->downloadRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(function (Download $download) {
                self::assertTrue($this->insideTransaction, 'downloadRepository->save must be called within a transaction');
                self::assertSame(DownloadStatus::PENDING, $download->getStatus());
                self::assertNull($download->getLeaseExpiresAt());

                return true;
            }));

        ($this->handler)($this->command);
    }

    private function createDownload(): Download
    {
        return new Download(
            $this->downloadId,
            new DownloadSourceID(10),
            new StorageLocation(
                StorageKey::DOWNLOADS_LOCAL,
                "{$this->downloadId->getValue()}/"
            ),
            new DateTimeImmutable('2026-12-15T00:00:00+00:00'),
        );
    }

    private function expectTransactional(): void
    {
        $this->tm
            ->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(function (callable $operation): mixed {
                $this->insideTransaction = true;

                try {
                    return $operation();
                } finally {
                    $this->insideTransaction = false;
                }
            });
    }

    private function expectFindByIdForUpdate(?Download $willReturn): void
    {
        $this->downloadRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->willReturnCallback(function (DownloadID $downloadId) use ($willReturn): ?Download {
                $this->assertFindByIdForUpdate($downloadId);

                return $willReturn;
            });
    }

    private function assertFindByIdForUpdate(DownloadID $actual): void
    {
        self::assertTrue($this->insideTransaction, 'downloadRepository->findByIdForUpdate must be called within a transaction');
        self::assertSame($this->downloadId, $actual);
    }
}
