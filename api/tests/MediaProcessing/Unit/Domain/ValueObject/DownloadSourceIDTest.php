<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\Tests\Shared\Support\Domain\ValueObject\IntegerIDTestCase;

final class DownloadSourceIDTest extends IntegerIDTestCase
{
    protected function getValueObject(): string
    {
        return DownloadSourceID::class;
    }
}
