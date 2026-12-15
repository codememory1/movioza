<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Command\CreateMediaSource;

use DateTimeImmutable;
use Movioza\MediaProcessing\Application\Exception\ReferencedMediaNotFoundException;
use Movioza\MediaProcessing\Application\Media\MediaExistenceCheckerInterface;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Repository\MediaSourceRepositoryInterface;
use Movioza\Shared\Application\Bus\Command\CommandHandlerInterface;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;

final readonly class CreateMediaSourceCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MediaSourceRepositoryInterface $mediaSourceRepository,
        private MediaExistenceCheckerInterface $mediaExistenceChecker,
        private TransactionManagerInterface $tm,
        private ClockInterface $clock
    ) {
    }

    /**
     * Verifies the Catalog reference and persists a pending media source in a transaction.
     *
     * @throws ReferencedMediaNotFoundException When the referenced media does not exist.
     */
    public function __invoke(CreateMediaSourceCommand $command): void
    {
        if (!$this->mediaExistenceChecker->exists($command->mediaId->getValue())) {
            throw new ReferencedMediaNotFoundException($command->mediaId->getValue());
        }

        $mediaSource = new MediaSource(
            $command->id,
            $command->mediaId,
            $command->pageUrl,
            $this->clock->now()
        );

        $this->tm->transactional(function() use ($mediaSource) {
            $this->mediaSourceRepository->save($mediaSource);
        });
    }
}
