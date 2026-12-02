<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Analysis;

final class AnalyzedFile
{
    /**
     * @param list<int> $episodeNumbers
     */
    public function __construct(
        public string $path,
        public ?int $seasonNumber,
        public array $episodeNumbers,
        public FileAnalysisDecision $decision
    ) {
    }
}
