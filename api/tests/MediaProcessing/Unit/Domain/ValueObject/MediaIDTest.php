<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\Catalog\Domain\ValueObject\MediaID;
use Movioza\Tests\Shared\Support\Domain\ValueObject\IntegerIDTestCase;

final class MediaIDTest extends IntegerIDTestCase
{
    protected function getValueObject(): string
    {
        return MediaID::class;
    }
}
