<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Command\AnalyzeDownload;

use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\Shared\Application\Bus\Command\CommandInterface;

/**
 * @implements CommandInterface<void>
 */
final readonly class AnalyzeDownloadCommand implements CommandInterface
{
    public function __construct(
        public DownloadID $downloadId
    ) {
    }
}
