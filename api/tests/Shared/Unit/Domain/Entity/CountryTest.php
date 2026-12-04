<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Domain\Entity;

use DateMalformedStringException;
use DateTimeImmutable;
use Movioza\Shared\Domain\Entity\Country;
use Movioza\Shared\Domain\ValueObject\CountryCode;
use Movioza\Shared\Domain\ValueObject\CountryID;
use Movioza\Shared\Domain\ValueObject\CountryName;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CountryTest extends TestCase
{
    private Country $country;
    private DateTimeImmutable $createdAt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createdAt = new DateTimeImmutable('2026-12-01T10:00:00+00:00');
        $this->country = new Country(
            new CountryID(1),
            new CountryName('Georgia'),
            new CountryCode('GE'),
            $this->createdAt
        );
    }

    #[Test]
    public function createsWithIntinalState(): void
    {
        self::assertSame(1, $this->country->getId()->getValue());
        self::assertSame('Georgia', $this->country->getName()->getValue());
        self::assertSame('GE', $this->country->getCode()->getValue());
        self::assertEquals($this->createdAt, $this->country->getCreatedAt());
        self::assertNull($this->country->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function renamesAndRecordsChangeTime(): void
    {
        $changedAt = $this->createdAt->modify('+1 day');

        $this->country->rename(new CountryName('Sakartvelo'), $changedAt);

        self::assertSame(1, $this->country->getId()->getValue());
        self::assertSame('Sakartvelo', $this->country->getName()->getValue());
        self::assertSame('GE', $this->country->getCode()->getValue());
        self::assertEquals($this->createdAt, $this->country->getCreatedAt());
        self::assertEquals($changedAt, $this->country->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function changesCodeAndRecordsChangeTime(): void
    {
        $changedAt = $this->createdAt->modify('+1 day');

        $this->country->changeCode(new CountryCode('DE'), $changedAt);

        self::assertSame(1, $this->country->getId()->getValue());
        self::assertSame('Georgia', $this->country->getName()->getValue());
        self::assertSame('DE', $this->country->getCode()->getValue());
        self::assertEquals($this->createdAt, $this->country->getCreatedAt());
        self::assertEquals($changedAt, $this->country->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function keepsUpdateTimeNullWhenNameIsUnchanged(): void
    {
        $changedAt = $this->createdAt->modify('+1 day');

        $this->country->rename(new CountryName('Georgia'), $changedAt);

        self::assertSame('Georgia', $this->country->getName()->getValue());
        self::assertNull($this->country->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function keepsUpdateTimeNullWhenCodeIsUnchanged(): void
    {
        $changedAt = $this->createdAt->modify('+1 day');

        $this->country->changeCode(new CountryCode('GE'), $changedAt);

        self::assertSame('GE', $this->country->getCode()->getValue());
        self::assertNull($this->country->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function keepsPreviousUpdateTimeWhenNameIsUnchanged(): void
    {
        $codeChangedAt = $this->createdAt->modify('+1 day');
        $nameChangedAt = $this->createdAt->modify('+2 days');

        $this->country->changeCode(new CountryCode('DE'), $codeChangedAt);
        $this->country->rename(new CountryName('Georgia'), $nameChangedAt);

        self::assertSame('Georgia', $this->country->getName()->getValue());
        self::assertSame('DE', $this->country->getCode()->getValue());
        self::assertEquals($codeChangedAt, $this->country->getUpdatedAt());
    }

    /**
     * @throws DateMalformedStringException
     */
    #[Test]
    public function keepsPreviousUpdateTimeWhenCodeIsUnchanged(): void
    {
        $codeChangedAt = $this->createdAt->modify('+1 day');
        $nameChangedAt = $this->createdAt->modify('+2 days');

        $this->country->rename(new CountryName('Sakartvelo'), $nameChangedAt);
        $this->country->changeCode(new CountryCode('GE'), $codeChangedAt);

        self::assertSame('Sakartvelo', $this->country->getName()->getValue());
        self::assertSame('GE', $this->country->getCode()->getValue());
        self::assertEquals($nameChangedAt, $this->country->getUpdatedAt());
    }
}
