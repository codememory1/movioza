<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Support;

use Movioza\Shared\Application\Pagination\CursorPositionInterface;

readonly class TestCursorPosition implements CursorPositionInterface
{
    public function __construct(
        private int $lastId
    ) {
    }

    public static function scope(): string
    {
        return 'tests';
    }

    public function toArray(): array
    {
        return [
            'last_id' => $this->lastId
        ];
    }

    public static function fromArray(array $data): CursorPositionInterface
    {
        return new self($data['last_id']);
    }
}
