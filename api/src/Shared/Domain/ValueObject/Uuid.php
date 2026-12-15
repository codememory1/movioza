<?php

declare(strict_types = 1);

namespace Movioza\Shared\Domain\ValueObject;

use Movioza\Shared\Domain\Exception\InvalidValueObjectException;

abstract class Uuid implements ValueObjectInterface
{
    public const string PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}';

    protected string $id;

    /**
     * @throws InvalidValueObjectException
     */
    public function __construct(string $id) {
        if (trim($id) === '') {
            throw new InvalidValueObjectException('UUID cannot be empty.');
        }

        if (preg_match('/\p{Cc}/u', $id) === 1) {
            throw new InvalidValueObjectException('UUID cannot contain control characters.');
        }

        $id = strtolower($id);
        $pattern = sprintf('/^%s$/i', self::PATTERN);

        if (preg_match($pattern, $id) !== 1) {
            throw new InvalidValueObjectException('Invalid UUID.');
        }

        $this->id = $id;
    }

    public function getValue(): string
    {
        return $this->id;
    }

    public function equals(ValueObjectInterface $other): bool
    {
        return $other instanceof static
            && $this->getValue() === $other->getValue();
    }

    public function __toString(): string
    {
        return $this->id;
    }
}
