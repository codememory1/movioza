<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\Enum;

enum DownloadAnalysisStatus: string
{
    /**
     * The analysis is waiting to be processed.
     */
    case PENDING = 'pending';

    /**
     * The analysis is being performed.
     */
    case PROCESSING = 'processing';

    /**
     * The result has been validated and accepted for further processing.
     */
    case COMPLETED = 'completed';

    /**
     * The analysis could not be completed because of an error.
     */
    case FAILED = 'failed';
}
