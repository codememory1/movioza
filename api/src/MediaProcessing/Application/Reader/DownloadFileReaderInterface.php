<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Reader;

interface DownloadFileReaderInterface
{
    /**
     * @return list<string> | null File paths relative to the download directory.
     */
    public function findPathsByDownloadId(int $downloadId): ?array;
}
