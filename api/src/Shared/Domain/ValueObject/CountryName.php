<?php

declare(strict_types = 1);

namespace Movioza\Shared\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;

final readonly class CountryName implements ValueObjectInterface
{
    public function __construct(
        private string $name
    ) {
        if (trim($this->name) === '') {
            throw new InvalidValueObjectException('Country name cannot be empty.');
        }

        if (!mb_check_encoding($this->name, 'UTF-8')) {
            throw new InvalidValueObjectException('Country name can only contain UTF-8 characters.');
        }

        if (preg_match('/\p{Cc}/u', $this->name) === 1) {
            throw new InvalidValueObjectException('Country name cannot contain control characters.');
        }

        if (mb_strlen($this->name) > 120) {
            throw new InvalidValueObjectException('Country name cannot be longer than 120 characters.');
        }
    }

    public function getValue(): string
    {
        return $this->name;
    }

    public function equals(ValueObjectInterface $other): bool
    {
       return $other instanceof self && $other->getValue() === $this->getValue();
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
