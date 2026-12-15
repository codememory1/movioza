<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Application\Command\CreateMediaSource;

use DateTimeImmutable;
use Movioza\MediaProcessing\Application\Command\CreateMediaSource\CreateMediaSourceCommand;
use Movioza\MediaProcessing\Application\Command\CreateMediaSource\CreateMediaSourceCommandHandler;
use Movioza\MediaProcessing\Application\Exception\ReferencedMediaNotFoundException;
use Movioza\MediaProcessing\Application\Media\MediaExistenceCheckerInterface;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Repository\MediaSourceRepositoryInterface;
use Movioza\MediaProcessing\Domain\ValueObject\MediaID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CreateMediaSourceCommandHandlerTest extends TestCase
{
    #[Test]
    public function throwsExceptionWhenMediaNotFound(): void
    {
        $mediaId = new MediaID(1);

        $mediaSourceRepository = $this->createMock(MediaSourceRepositoryInterface::class);
        $mediaExistenceChecker = $this->createMock(MediaExistenceCheckerInterface::class);
        $tm = $this->createMock(TransactionManagerInterface::class);

        $mediaSourceRepository
            ->expects(self::never())
            ->method('save');

        $mediaExistenceChecker
            ->expects(self::once())
            ->method('exists')
            ->with($mediaId->getValue())
            ->willReturn(false);

        $tm
            ->expects(self::never())
            ->method('transactional');

        self::expectException(ReferencedMediaNotFoundException::class);
        self::expectExceptionMessage("Media with ID \"{$mediaId->getValue()}\" was not found.");

        $handler = new CreateMediaSourceCommandHandler(
            $mediaSourceRepository,
            $mediaExistenceChecker,
            $tm,
            $this->createStub(ClockInterface::class)
        );

        $handler(new CreateMediaSourceCommand(
            new MediaSourceID(10),
            $mediaId,
            new PageUrl('https://example.com/page')
        ));
    }

    #[Test]
    public function createsMediaSourceAndSavesItInTransaction(): void
    {
        $command = new CreateMediaSourceCommand(
            new MediaSourceID(10),
            new MediaID(1),
            new PageUrl('https://example.com/page')
        );
        $now = new DateTimeImmutable('2026-12-12 00:00:00');
        $insideTransaction = false;

        $mediaExistenceChecker = $this->createMock(MediaExistenceCheckerInterface::class);
        $mediaSourceRepository = $this->createMock(MediaSourceRepositoryInterface::class);
        $tm = $this->createMock(TransactionManagerInterface::class);
        $clock = $this->createMock(ClockInterface::class);

        $mediaExistenceChecker
            ->expects(self::once())
            ->method('exists')
            ->with($command->mediaId->getValue())
            ->willReturn(true);

        $clock
            ->expects(self::once())
            ->method('now')
            ->willReturn($now);

        $tm
            ->expects(self::once())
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
            ->method('save')
            ->willReturnCallback(static function (MediaSource $mediaSource) use ($command, $now, &$insideTransaction): void {
                self::assertTrue($insideTransaction, 'save must be called within a transaction');
                self::assertSame($command->id, $mediaSource->getId());
                self::assertSame($command->mediaId, $mediaSource->getMediaId());
                self::assertSame($command->pageUrl, $mediaSource->getPageUrl());
                self::assertEquals($now, $mediaSource->getCreatedAt());
            });

        new CreateMediaSourceCommandHandler(
            $mediaSourceRepository,
            $mediaExistenceChecker,
            $tm,
            $clock
        )($command);
    }
}
