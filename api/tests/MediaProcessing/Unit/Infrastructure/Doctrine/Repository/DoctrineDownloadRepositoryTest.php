<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Doctrine\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Movioza\MediaProcessing\Domain\Entity\Download;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;
use Movioza\MediaProcessing\Infrastructure\Doctrine\Repository\DoctrineDownloadRepository;
use Movioza\Shared\Infrastructure\Doctrine\UnitOfWork\ManagedEntityDetacher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineDownloadRepositoryTest extends TestCase
{
    #[Test]
    public function findByIdForUpdate(): void
    {
        $downloadId = new DownloadId(10);
        $createdAt = new DateTimeImmutable('2026-12-12 00:00:00');

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $managedEntityDetacher = $this->createMock(ManagedEntityDetacher::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(Download::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(Download::class)
            ->willReturn(new ClassMetadata(Download::class));

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(Download::class, 'd', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.id = :id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('id', $downloadId->getValue(), null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('getQuery')
            ->willReturn($query);

        $query
            ->expects(self::once())
            ->method('setLockMode')
            ->with(LockMode::PESSIMISTIC_WRITE)
            ->willReturnSelf();

        $query
            ->expects(self::once())
            ->method('getOneOrNullResult')
            ->willReturn(new Download(
                $downloadId,
                new DownloadSourceID(20),
                new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'test/'),
                $createdAt
            ));

        $managedEntityDetacher
            ->expects(self::once())
            ->method('detachIfManaged')
            ->with(Download::class, [
                'id' => $downloadId->getValue()
            ]);

        $doctrineDownloadRepository = new DoctrineDownloadRepository($registry, $managedEntityDetacher);
        $download = $doctrineDownloadRepository->findByIdForUpdate($downloadId);

        self::assertSame($downloadId->getValue(), $download->getId()->getValue());
        self::assertSame(20, $download->getDownloadSourceId()->getValue());
        self::assertSame(StorageKey::DOWNLOADS_LOCAL, $download->getDestination()->getStorageKey());
        self::assertSame('test/', $download->getDestination()->getStoragePath());
        self::assertEquals($createdAt, $download->getCreatedAt());
    }

    #[Test]
    public function existsByDownloadSourceIdReturnTrueIfExists(): void
    {
        $downloadSourceId = new DownloadSourceID(10);
        $createdAt = new DateTimeImmutable('2026-12-12 00:00:00');

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(Download::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(Download::class)
            ->willReturn(new ClassMetadata(Download::class));

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('select')
            ->willReturnMap([
                ['d', $qb],
                ['d.id', $qb]
            ]);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(Download::class, 'd', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.downloadSourceId = :download_source_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_source_id', $downloadSourceId->getValue(), null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with(1)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('getQuery')
            ->willReturn($query);

        $query
            ->expects(self::once())
            ->method('getOneOrNullResult')
            ->willReturn(new Download(
                new DownloadID(10),
                $downloadSourceId,
                new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'test/'),
                $createdAt
            ));

        self::assertTrue(new DoctrineDownloadRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->existsByDownloadSourceId($downloadSourceId));
    }

    #[Test]
    public function existsByDownloadSourceIdReturnFalseIfNotExists(): void
    {
        $downloadSourceId = new DownloadSourceID(10);

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(Download::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(Download::class)
            ->willReturn(new ClassMetadata(Download::class));

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('select')
            ->willReturnMap([
                ['d', $qb],
                ['d.id', $qb]
            ]);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(Download::class, 'd', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.downloadSourceId = :download_source_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_source_id', $downloadSourceId->getValue(), null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with(1)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('getQuery')
            ->willReturn($query);

        $query
            ->expects(self::once())
            ->method('getOneOrNullResult')
            ->willReturn(null);

        self::assertFalse(new DoctrineDownloadRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->existsByDownloadSourceId($downloadSourceId));
    }

    #[Test]
    public function saveCalledPersist(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $download = new Download(
            new DownloadID(10),
            new DownloadSourceID(12),
            new StorageLocation(StorageKey::DOWNLOADS_LOCAL, 'test/'),
            new DateTimeImmutable('2026-12-12 00:00:00')
        );

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(Download::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(Download::class)
            ->willReturn(new ClassMetadata(Download::class));

        $em
            ->expects(self::once())
            ->method('persist')
            ->with($download);

        new DoctrineDownloadRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->save($download);
    }
}
