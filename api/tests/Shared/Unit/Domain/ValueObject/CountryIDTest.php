<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\ValueObject;

use Movioza\Shared\Domain\ValueObject\CountryID;
use Movioza\Tests\Shared\Support\Domain\ValueObject\IntegerIDTestCase;

final class CountryIDTest extends IntegerIDTestCase
{
    protected function getValueObject(): string
    {
        return CountryID::class;
    }
}
