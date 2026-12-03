<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Analysis;

interface DownloadedFileAnalyzerInterface
{
    /**
     * @param list<string> $paths Relative paths of downloaded files.
     */
    public function analyze(array $paths): DownloadedFileAnalysisResult;
}
