<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;
use Movioza\Shared\Domain\ValueObject\ValueObjectInterface;

final readonly class StorageLocation implements ValueObjectInterface
{
    public const int MAX_PATH_LENGTH = 255;

    public function __construct(
        private StorageKey $storageKey,
        private string $storagePath
    ) {
        if (trim($this->storagePath) === '') {
            throw new InvalidValueObjectException('Storage path cannot be empty.');
        }

        if (mb_strlen($this->storagePath) > self::MAX_PATH_LENGTH) {
            throw new InvalidValueObjectException(sprintf(
                'Storage path cannot be longer than %s characters.',
                self::MAX_PATH_LENGTH
            ));
        }

        if (preg_match('/\p{Cc}/u', $this->storagePath) === 1) {
            throw new InvalidValueObjectException('Storage path cannot contain control characters.');
        }

        foreach (explode('/', rtrim($this->storagePath, '/')) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidValueObjectException('Storage path must not contain empty, "." or ".." segments.');
            }
        }
    }

    /**
     * @return array{
     *     storage_key: string,
     *     storage_path: string
     * }
     */
    public function getValue(): array
    {
        return [
            'storage_key' => $this->storageKey->value,
            'storage_path' => $this->storagePath
        ];
    }

    public function getStorageKey(): StorageKey
    {
        return $this->storageKey;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    public function equals(ValueObjectInterface $other): bool
    {
        return $other instanceof self
            && $other->getValue() === $this->getValue();
    }

    public function __toString(): string
    {
        return sprintf('%s:%s', $this->storageKey->value, $this->storagePath);
    }
}
