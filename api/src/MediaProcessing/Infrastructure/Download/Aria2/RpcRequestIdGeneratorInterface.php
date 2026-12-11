<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Download\Aria2;

/**
 * Generates identifiers for outgoing JSON-RPC requests.
 */
interface RpcRequestIdGeneratorInterface
{
    public function generate(): string;
}
