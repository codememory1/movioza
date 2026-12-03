<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Storage;

use League\Flysystem\FilesystemOperator;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use OutOfBoundsException;

final readonly class StorageRegistry
{
    /**
     * @param array<string, FilesystemOperator> $storages
     */
    public function __construct(
        private array $storages
    ) {
    }

    public function get(StorageKey $key): FilesystemOperator
    {
        return $this->storages[$key->value] ?? throw new OutOfBoundsException(sprintf(
            'Storage "%s" is not registered.',
            $key->value
        ));
    }
}
