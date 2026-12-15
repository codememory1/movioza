<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\Aggregate;

use Movioza\Shared\Domain\Aggregate\AggregateRoot;
use Movioza\Shared\Domain\Event\DomainEventInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AggregateRootTest extends TestCase
{
    private AggregateRoot $aggregate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aggregate = new class extends AggregateRoot {
            public function addEvent(DomainEventInterface $event): void
            {
                $this->recordEvent($event);
            }
        };
    }

    #[Test]
    public function recordsEvents(): void
    {
        $firstEvent = self::createStub(DomainEventInterface::class);
        $secondEvent = self::createStub(DomainEventInterface::class);

        $this->aggregate->addEvent($firstEvent);
        $this->aggregate->addEvent($secondEvent);

        self::assertSame([$firstEvent, $secondEvent], $this->aggregate->releaseEvents());
    }

    #[Test]
    public function releasesEventsAndClearBuffer(): void
    {
        $firstEvent = self::createStub(DomainEventInterface::class);
        $secondEvent = self::createStub(DomainEventInterface::class);

        $this->aggregate->addEvent($firstEvent);
        $this->aggregate->addEvent($secondEvent);

        self::assertSame([$firstEvent, $secondEvent], $this->aggregate->releaseEvents());
        self::assertSame([], $this->aggregate->releaseEvents());

        $this->aggregate->addEvent($firstEvent);

        self::assertSame([$firstEvent], $this->aggregate->releaseEvents());
    }
}
