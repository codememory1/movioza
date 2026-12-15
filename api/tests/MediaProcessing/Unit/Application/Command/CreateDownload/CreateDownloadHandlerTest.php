<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Application\Command\CreateDownload;

use DateTimeImmutable;
use Movioza\MediaProcessing\Application\Command\CreateDownload\CreateDownloadCommand;
use Movioza\MediaProcessing\Application\Command\CreateDownload\CreateDownloadHandler;
use Movioza\MediaProcessing\Application\Exception\DownloadSourceNotFoundException;
use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\Repository\DownloadRepositoryInterface;
use Movioza\MediaProcessing\Domain\Repository\MediaSourceRepositoryInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CreateDownloadHandlerTest extends TestCase
{
    #[Test]
    public function throwsExceptionWhenDownloadSourceNotFound(): void
    {
        $command = new CreateDownloadCommand(
            new DownloadID(1),
            new DownloadSourceID(10)
        );

        $tm = $this->createMock(TransactionManagerInterface::class);
        $mediaSourceRepository = $this->createMock(MediaSourceRepositoryInterface::class);
        $downloadRepository = $this->createMock(DownloadRepositoryInterface::class);
        $clock = $this->createMock(ClockInterface::class);
        $storageKey = StorageKey::DOWNLOADS_LOCAL;

        $insideTransaction = false;

        $tm
            ->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static function (callable $operation) use (&$insideTransaction): mixed {
                $insideTransaction = true;

                try {
                    return $operation();
                } finally {
                    $insideTransaction = false;
                }
            });

        $mediaSourceRepository
            ->expects(self::once())
            ->method('findByDownloadSourceIdForUpdate')
            ->willReturnCallback(static function (DownloadSourceID $downloadSourceId) use (&$insideTransaction, $command): null {
                self::assertTrue($insideTransaction, 'findByDownloadSourceIdForUpdate must be called within a transaction');
                self::assertSame($command->downloadSourceId, $downloadSourceId);

                return null;
            });

        $downloadRepository
            ->expects(self::never())
            ->method('existsByDownloadSourceId');

        $downloadRepository
            ->expects(self::never())
            ->method('save');

        $clock
            ->expects(self::never())
            ->method('now');

        self::expectException(DownloadSourceNotFoundException::class);
        self::expectExceptionMessage("Download source \"{$command->downloadSourceId->getValue()}\" was not found.");

        $handler = new CreateDownloadHandler(
            $tm,
            $mediaSourceRepository,
            $downloadRepository,
            $clock,
            $storageKey
        );

        $handler($command);
    }

    #[Test]
    public function skipIfDownloadExistByDownloadSourceId(): void
    {
        $command = new CreateDownloadCommand(
            new DownloadID(1),
            new DownloadSourceID(10)
        );

        $tm = $this->createMock(TransactionManagerInterface::class);
        $mediaSourceRepository = $this->createMock(MediaSourceRepositoryInterface::class);
        $downloadRepository = $this->createMock(DownloadRepositoryInterface::class);
        $clock = $this->createMock(ClockInterface::class);
        $storageKey = StorageKey::DOWNLOADS_LOCAL;

        $insideTransaction = false;

        $tm
            ->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static function (callable $operation) use (&$insideTransaction) {
                $insideTransaction = true;

                try {
                    $operation();
                } finally {
                    $insideTransaction = false;
                }
            });

        $mediaSourceRepository
            ->expects(self::once())
            ->method('findByDownloadSourceIdForUpdate')
            ->willReturnCallback(static function (DownloadSourceID $downloadSourceId) use (&$insideTransaction, $command): MediaSource {
                self::assertTrue($insideTransaction, 'findByDownloadSourceIdForUpdate must be called within a transaction');
                self::assertSame($command->downloadSourceId, $downloadSourceId);

                return new MediaSource(
                    new MediaSourceID(20),
                    new MediaID(30),
                    new PageUrl('https://example.com/page'),
                    new DateTimeImmutable('2026-12-12 00:00:00')
                );
            });

        $downloadRepository
            ->expects(self::once())
            ->method('existsByDownloadSourceId')
            ->willReturnCallback(static function (DownloadSourceID $downloadSourceId) use (&$insideTransaction, $command): true {
                self::assertTrue($insideTransaction, 'existsByDownloadSourceId must be called within a transaction');
                self::assertSame($command->downloadSourceId, $downloadSourceId);

                return true;
            });

        $downloadRepository
            ->expects(self::never())
            ->method('save');

        $clock
            ->expects(self::never())
            ->method('now');

        $handler = new CreateDownloadHandler(
            $tm,
            $mediaSourceRepository,
            $downloadRepository,
            $clock,
            $storageKey
        );

        $handler($command);
    }

    #[Test]
    public function createsDownloadAndSaveInTransaction(): void
    {
        $command = new CreateDownloadCommand(
            new DownloadID(1),
            new DownloadSourceID(10)
        );
        $now = new DateTimeImmutable('2026-12-13 00:00:00');

        $tm = $this->createMock(TransactionManagerInterface::class);
        $mediaSourceRepository = $this->createMock(MediaSourceRepositoryInterface::class);
        $downloadRepository = $this->createMock(DownloadRepositoryInterface::class);
        $clock = $this->createMock(ClockInterface::class);
        $storageKey = StorageKey::DOWNLOADS_LOCAL;

        $insideTransaction = false;

        $tm
            ->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static function (callable $operation) use (&$insideTransaction): mixed {
                $insideTransaction = true;

                try {
                    return $operation();
                } finally {
                    $insideTransaction = false;
                }
            });

        $mediaSourceRepository
            ->expects(self::once())
            ->method('findByDownloadSourceIdForUpdate')
            ->willReturnCallback(static function (DownloadSourceID $downloadSourceId) use (&$insideTransaction, $command): MediaSource {
                self::assertTrue($insideTransaction, 'findByDownloadSourceIdForUpdate must be called within a transaction');
                self::assertSame($command->downloadSourceId, $downloadSourceId);

                return new MediaSource(
                    new MediaSourceID(20),
                    new MediaID(30),
                    new PageUrl('https://example.com/page'),
                    new DateTimeImmutable('2026-12-12 00:00:00')
                );
            });

        $downloadRepository
            ->expects(self::once())
            ->method('existsByDownloadSourceId')
            ->willReturnCallback(static function (DownloadSourceID $downloadSourceId) use (&$insideTransaction, $command): false {
                self::assertTrue($insideTransaction, 'existsByDownloadSourceId must be called within a transaction');
                self::assertSame($command->downloadSourceId, $downloadSourceId);

                return false;
            });

        $downloadRepository
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (Download $download) use (&$insideTransaction, $command, $storageKey, $now) {
                self::assertTrue($insideTransaction, 'save must be called within a transaction');
                self::assertSame($command->downloadId, $download->getId());
                self::assertSame($command->downloadSourceId, $download->getDownloadSourceId());
                self::assertSame($storageKey, $download->getDestination()->getStorageKey());
                self::assertSame("{$command->downloadId->getValue()}/", $download->getDestination()->getStoragePath());
                self::assertEquals($now, $download->getCreatedAt());
            });

        $clock
            ->expects(self::once())
            ->method('now')
            ->willReturn($now);

        new CreateDownloadHandler(
            $tm,
            $mediaSourceRepository,
            $downloadRepository,
            $clock,
            $storageKey
        )($command);
    }
}
