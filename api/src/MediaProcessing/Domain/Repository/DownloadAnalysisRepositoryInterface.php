<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\Repository;

use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;

interface DownloadAnalysisRepositoryInterface
{
    /**
     * Loads the current persisted state under a write lock.
     *
     * Requires an active transaction.
     */
    public function findByDownloadIdForUpdate(DownloadID $downloadId): ?DownloadAnalysis;

    /**
     * Saves the analysis without committing the transaction.
     */
    public function save(DownloadAnalysis $analysis): void;
}
