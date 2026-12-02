<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\Exception;

use DomainException;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisTransition;
use Throwable;

final class DownloadAnalysisTransitionNotAllowedException extends DomainException
{
    public function __construct(
        public readonly DownloadAnalysisStatus $status,
        public readonly DownloadAnalysisTransition $transition,
        ?Throwable $previous = null
    ) {
        parent::__construct(sprintf(
            'Transition "%s" is not allowed from status "%s".',
            $transition->value,
            $status->value
        ), 0, $previous);
    }
}
