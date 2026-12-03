<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Analysis;

enum FileAnalysisDecision: string
{
    case MATCHED = 'matched';
    case IGNORED = 'ignored';
    case UNRESOLVED = 'unresolved';
}
