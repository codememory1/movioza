<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Download\Aria2;

use Random\RandomException;

/**
 * Generates a 16-character lowercase hexadecimal request identifier.
 */
class RandomRpcRequestIdGenerator implements RpcRequestIdGeneratorInterface
{
    /**
     * @throws RandomException
     */
    public function generate(): string
    {
        return bin2hex(random_bytes(8));
    }
}
