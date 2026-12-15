<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Identity;

use Movioza\MediaProcessing\Application\Identity\LeaseTokenGeneratorInterface;
use Movioza\MediaProcessing\Domain\ValueObject\LeaseToken;
use Random\RandomException;

class RandomLeaseTokenGenerator implements LeaseTokenGeneratorInterface
{
    /**
     * Generates 128 random bits encoded as 32 lowercase hexadecimal characters.
     *
     * @throws RandomException
     */
    public function generate(): LeaseToken
    {
        return new LeaseToken(bin2hex(random_bytes(16)));
    }
}
