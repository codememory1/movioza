<?php

declare(strict_types = 1);

namespace Movioza\Shared\Domain\ValueObject;

use Incenteev\EmojiPattern\EmojiPattern;
use Movioza\Shared\Domain\Exception\InvalidValueObjectException;

final readonly class Emoji implements ValueObjectInterface
{
    public function __construct(
        private string $emoji
    ) {
        if (trim($this->emoji) === '') {
            throw new InvalidValueObjectException('Emoji cannot be empty.');
        }

        if (mb_strlen($this->emoji, 'UTF-8') > 32) {
            throw new InvalidValueObjectException('Emoji cannot be longer than 32 characters.');
        }

        // Match one complete emoji sequence, which may contain multiple Unicode code points.
        $pattern = sprintf('/\A(?:%s)\z/u', EmojiPattern::getEmojiPattern());

        if (preg_match($pattern, $emoji) !== 1) {
            throw new InvalidValueObjectException('Value must contain exactly one valid emoji.');
        }
    }

    public function getValue(): string
    {
        return $this->emoji;
    }

    public function equals(ValueObjectInterface $other): bool
    {
        return $other instanceof Emoji
            && $other->getValue() === $this->getValue();
    }

    public function __toString(): string
    {
        return $this->emoji;
    }
}
