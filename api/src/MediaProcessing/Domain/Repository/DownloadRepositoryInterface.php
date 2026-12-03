<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\Repository;

use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;

interface DownloadRepositoryInterface
{
    public function findByIdForUpdate(DownloadID $id): ?Download;

    /**
     * Checks whether a persisted download exists for the source.
     *
     * To guard creation, call after locking the owning media source
     * within the same transaction.
     */
    public function existsByDownloadSourceId(DownloadSourceID $downloadSourceId): bool;

    public function save(Download $download): void;
}
