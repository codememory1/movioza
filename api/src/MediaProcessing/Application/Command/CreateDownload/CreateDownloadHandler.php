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
            $mediaSource = $this->mediaSourceRepository->findByDownloadSourceId($command->downloadSourceId);

            if ($mediaSource === null) {
                throw new DownloadSourceNotFoundException($command->downloadSourceId);
            }

            $downloadSource = $mediaSource->findDownloadSourceById($command->downloadSourceId);

            if ($downloadSource === null) {
                throw new DownloadSourceNotFoundException($command->downloadSourceId);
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
