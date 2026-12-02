<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Storage\Reader;

use League\Flysystem\FilesystemException;
use League\Flysystem\StorageAttributes;
use Movioza\MediaProcessing\Application\Reader\DownloadFileReaderInterface;
use Movioza\MediaProcessing\Application\Reader\DownloadReaderInterface;
use Movioza\MediaProcessing\Infrastructure\Storage\StorageRegistry;
use RuntimeException;

final readonly class StorageDownloadFileReader implements DownloadFileReaderInterface
{
    public function __construct(
        private DownloadReaderInterface $downloadReader,
        private StorageRegistry $storageRegistry
    ) {
    }

    /**
     * @throws FilesystemException
     */
    public function findPathsByDownloadId(int $downloadId): ?array
    {
        $storageLocation = $this->downloadReader->findStorageLocationById($downloadId);

        if ($storageLocation === null) {
            return null;
        }

        $storage = $this->storageRegistry->get($storageLocation->getStorageKey());

        if (!$storage->directoryExists($storageLocation->getStoragePath())) {
            throw new RuntimeException(sprintf(
                'Download directory "%s" does not exist in storage "%s".',
                $storageLocation->getStoragePath(),
                $storageLocation->getStorageKey()->value
            ));
        }

        return $storage
            ->listContents($storageLocation->getStoragePath(), true)
            ->filter(static fn (StorageAttributes $item): bool => $item->isFile())
            ->map(static fn (StorageAttributes $item): string => $item->path())
            ->toArray();
    }
}
