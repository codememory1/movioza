<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Domain\ValueObject;

use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\Tests\Shared\Support\Domain\ValueObject\IntegerIDTestCase;

final class DownloadIDTest extends IntegerIDTestCase
{
    protected function getValueObject(): string
    {
        return DownloadID::class;
    }
}
