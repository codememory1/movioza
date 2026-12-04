<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Doctrine\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Movioza\Shared\Domain\Entity\Country;
use Movioza\Shared\Domain\ValueObject\CountryCode;
use Movioza\Shared\Domain\ValueObject\CountryID;
use Movioza\Shared\Domain\ValueObject\CountryName;
use Movioza\Shared\Infrastructure\Doctrine\Repository\DoctrineCountryRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineCountryRepositoryTest extends TestCase
{
    private EntityManagerInterface $em;
    private DoctrineCountryRepository $countryRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->countryRepository = new DoctrineCountryRepository($this->em);
    }

    #[Test]
    public function saveCalledPersist(): void
    {
        $country = new Country(
            new CountryID(1),
            new CountryName('Germany'),
            new CountryCode('DE'),
            new DateTimeImmutable()
        );

        $this->em
            ->expects(self::once())
            ->method('persist')
            ->with($country);

        $this->countryRepository->save($country);
    }
}
