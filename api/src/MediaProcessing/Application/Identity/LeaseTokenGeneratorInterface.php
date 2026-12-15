<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Application\Identity;

use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;

interface LeaseTokenGeneratorInterface
{
    /**
     * Generates a token for a new lease ownership attempt.
     */
    public function generate(): LeaseToken;
}
