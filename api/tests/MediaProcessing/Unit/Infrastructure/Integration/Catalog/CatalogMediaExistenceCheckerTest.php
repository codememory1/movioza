<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Integration\Catalog;

use Movioza\Catalog\Application\Reader\MediaReaderInterface;
use Movioza\MediaProcessing\Infrastructure\Integration\Catalog\CatalogMediaExistenceChecker;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CatalogMediaExistenceCheckerTest extends TestCase
{
    private MediaReaderInterface $mediaReader;
    private CatalogMediaExistenceChecker $catalogMediaExistenceChecker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mediaReader = $this->createMock(MediaReaderInterface::class);
        $this->catalogMediaExistenceChecker = new CatalogMediaExistenceChecker($this->mediaReader);
    }

    #[Test]
    public function existsReturnTrueIfExists(): void
    {
        $this->mediaReader
            ->expects(self::once())
            ->method('exists')
            ->with(123)
            ->willReturn(true);

        self::assertTrue($this->catalogMediaExistenceChecker->exists(123));
    }

    #[Test]
    public function existsReturnFalseIfNotExists(): void
    {
        $this->mediaReader
            ->expects(self::once())
            ->method('exists')
            ->with(123)
            ->willReturn(false);

        self::assertFalse($this->catalogMediaExistenceChecker->exists(123));
    }
}
