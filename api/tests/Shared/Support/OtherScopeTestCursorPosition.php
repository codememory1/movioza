<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Support;

readonly class OtherScopeTestCursorPosition extends TestCursorPosition
{
    public static function scope(): string
    {
        return 'tests.other';
    }
}
