<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\StateMachine;

use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisTransition;
use Movioza\MediaProcessing\Domain\Exception\DownloadAnalysisTransitionNotAllowedException;

interface DownloadAnalysisStateMachineInterface
{
    public function can(DownloadAnalysis $downloadAnalysis, DownloadAnalysisTransition $transition): bool;

    /**
     * @throws DownloadAnalysisTransitionNotAllowedException
     */
    public function apply(DownloadAnalysis $downloadAnalysis, DownloadAnalysisTransition $transition): DownloadAnalysisStatus;
}
