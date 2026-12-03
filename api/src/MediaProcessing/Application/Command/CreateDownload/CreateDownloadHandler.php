<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Command\CreateDownload;

use Movioza\MediaProcessing\Application\Exception\DownloadSourceNotFoundException;
use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\Repository\DownloadRepositoryInterface;
use Movioza\MediaProcessing\Domain\Repository\MediaSourceRepositoryInterface;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use Movioza\Shared\Application\Bus\Command\CommandHandlerInterface;
use Movioza\Shared\Application\Clock\ClockInterface;
use Movioza\Shared\Application\Transaction\TransactionManagerInterface;

final readonly class CreateDownloadHandler implements CommandHandlerInterface
{
    public function __construct(
        private TransactionManagerInterface $tm,
        private MediaSourceRepositoryInterface $mediaSourceRepository,
        private DownloadRepositoryInterface $downloadRepository,
        private ClockInterface $clock,
        private StorageKey $storageKey
    ) {
    }

    public function __invoke(CreateDownloadCommand $command): void
    {
        $this->tm->transactional(function () use ($command) {
            $mediaSource = $this->mediaSourceRepository->findByDownloadSourceIdForUpdate($command->downloadSourceId);

            if ($mediaSource === null) {
                throw new DownloadSourceNotFoundException($command->downloadSourceId);
            }

            // The locked join confirms source existence without relying on a cached collection.
            // Keep the owner locked until the existence check and insert are committed.
            if ($this->downloadRepository->existsByDownloadSourceId($command->downloadSourceId)) {
                return;
            }

            $this->downloadRepository->save(new Download(
                $command->downloadId,
                $command->downloadSourceId,
                new StorageLocation(
                    $this->storageKey,
                    sprintf('%s/', $command->downloadId->getValue())
                ),
                $this->clock->now()
            ));
        });
    }
}
