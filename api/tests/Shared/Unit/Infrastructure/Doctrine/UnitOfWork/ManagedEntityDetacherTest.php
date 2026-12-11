<?php

declare(strict_types = 1);

namespace Movioza\Tests\Shared\Unit\Infrastructure\Doctrine\UnitOfWork;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use Movioza\Shared\Infrastructure\Doctrine\UnitOfWork\ManagedEntityDetacher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Doctrine\ORM\EntityManagerInterface;
use stdClass;

final class ManagedEntityDetacherTest extends TestCase
{
    private EntityManagerInterface $em;
    private ManagedEntityDetacher $managedEntityDetacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->managedEntityDetacher = new ManagedEntityDetacher($this->em);
    }

    #[Test]
    public function entityDoesNotDetach(): void
    {
        $entity = new class extends stdClass {};
        $id = ['id' => 1];

        $classMetadata = $this->createStub(ClassMetadata::class);
        $classMetadata->rootEntityName = stdClass::class;

        $uow = $this->createMock(UnitOfWork::class);
        $uow
            ->expects(self::once())
            ->method('tryGetById')
            ->with($id, stdClass::class)
            ->willReturn(false);

        $this->em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with($entity::class)
            ->willReturn($classMetadata);

        $this->em
            ->expects(self::once())
            ->method('getUnitOfWork')
            ->willReturn($uow);

        $this->em
            ->expects(self::never())
            ->method('detach');

        $this->managedEntityDetacher->detachIfManaged($entity::class, $id);
    }

    #[Test]
    public function successDetach(): void
    {
        $entity = new class extends stdClass {};
        $id = ['id' => 1];

        $classMetadata = $this->createStub(ClassMetadata::class);
        $classMetadata->rootEntityName = stdClass::class;

        $uow = $this->createMock(UnitOfWork::class);
        $uow
            ->expects(self::once())
            ->method('tryGetById')
            ->with($id, stdClass::class)
            ->willReturn($entity);

        $this->em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with($entity::class)
            ->willReturn($classMetadata);

        $this->em
            ->expects(self::once())
            ->method('getUnitOfWork')
            ->willReturn($uow);

        $this->em
            ->expects(self::once())
            ->method('detach');

        $this->managedEntityDetacher->detachIfManaged($entity::class, $id);
    }
}
