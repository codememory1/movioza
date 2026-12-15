<?php

declare(strict_types = 1);

namespace Movioza\Tests\People\Unit\Domain\ValueObject;

use Movioza\People\Domain\ValueObject\ImageID;
use Movioza\Tests\Shared\Support\Domain\ValueObject\UuidTestCase;

final class ImageIDTest extends UuidTestCase
{
    protected function valueObject(): string
    {
        return ImageID::class;
    }
}
