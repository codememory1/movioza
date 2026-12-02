<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\Enum;

enum DownloadAnalysisTransition: string
{
    /**
     * Starts processing a pending analysis.
     */
    case START = 'start';

    /**
     * Completes the analysis and stores its result.
     */
    case COMPLETE = 'complete';

    /**
     * Records an analysis failure.
     */
    case FAIL = 'fail';
}
