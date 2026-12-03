<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Analysis;

final class DownloadedFileAnalysisResult
{
    /**
     * @param list<AnalyzedFile> $files
     */
    public function __construct(
        public array $files
    ) {
    }
}
