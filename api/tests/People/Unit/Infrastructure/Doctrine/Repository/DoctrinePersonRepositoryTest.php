<?php

declare(strict_types = 1);

namespace Movioza\Tests\People\Unit\Infrastructure\Doctrine\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Movioza\People\Domain\Entity\Person;
use Movioza\People\Domain\Enum\PersonGender;
use Movioza\People\Domain\ValueObject\PersonID;
use Movioza\People\Domain\ValueObject\PersonName;
use Movioza\People\Infrastructure\Doctrine\Repository\DoctrinePersonRepository;
use Movioza\Shared\Domain\ValueObject\Slug;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrinePersonRepositoryTest extends TestCase
{
    private EntityManagerInterface $em;
    private ManagerRegistry $registry;
    private DoctrinePersonRepository $personRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->registry = $this->createStub(ManagerRegistry::class);
        $this->personRepository = new DoctrinePersonRepository($this->registry);
    }

    #[Test]
    public function saveCalledPersist(): void
    {
        $person = new Person(
            new PersonID(1),
            new PersonName('Alex'),
            new Slug('alex'),
            null,
            PersonGender::MALE,
            new DateTimeImmutable('1986-12-01T10:00:00+00:00'),
            new DateTimeImmutable('2026-12-01T10:00:00+00:00')
        );

        $this->em
            ->method('getClassMetadata')
            ->willReturn(new ClassMetadata(Person::class));

        $this->em
            ->expects(self::once())
            ->method('persist')
            ->with(self::identicalTo($person));

        $this->registry
            ->method('getManagerForClass')
            ->willReturn($this->em);

        $this->personRepository->save($person);
    }
}
