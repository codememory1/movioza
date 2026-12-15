<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Doctrine\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\PageUrl;
use Movioza\MediaProcessing\Infrastructure\Doctrine\Repository\DoctrineMediaSourceRepository;
use Movioza\Shared\Infrastructure\Doctrine\UnitOfWork\ManagedEntityDetacher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineMediaSourceRepositoryTest extends TestCase
{
    #[Test]
    public function findByIDForUpdateThrowsExceptionWhenTransactionNotActive(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $connection = $this->createMock(Connection::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('getConnection')
            ->willReturn($connection);

        $connection
            ->expects(self::once())
            ->method('isTransactionActive')
            ->willReturn(false);

        self::expectException(LogicException::class);
        self::expectExceptionMessage('An active transaction is required to lock a media source.');

        new DoctrineMediaSourceRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->findByIDForUpdate(new MediaSourceID(10));
    }

    #[Test]
    public function findByIDForUpdateReturnEntity(): void
    {
        $mediaSourceId = new MediaSourceID(10);
        $createdAt = new DateTimeImmutable('2026-12-12 00:00:00');

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $connection = $this->createMock(Connection::class);
        $query = $this->createMock(Query::class);
        $managedEntityDetacher = $this->createMock(ManagedEntityDetacher::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('getConnection')
            ->willReturn($connection);

        $connection
            ->expects(self::once())
            ->method('isTransactionActive')
            ->willReturn(true);

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $managedEntityDetacher
            ->expects(self::once())
            ->method('detachIfManaged')
            ->with(MediaSource::class, [
                'id' => $mediaSourceId->getValue()
            ]);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('ms')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(MediaSource::class, 'ms', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ms.id = :id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('id', $mediaSourceId->getValue(), null)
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
            ->willReturn(new MediaSource(
                $mediaSourceId,
                new MediaID(1),
                new PageUrl('https://example.com/page'),
                $createdAt
            ));

        $mediaSource = new DoctrineMediaSourceRepository($registry, $managedEntityDetacher)->findByIDForUpdate($mediaSourceId);

        self::assertSame($mediaSourceId->getValue(), $mediaSource->getId()->getValue());
        self::assertSame(1, $mediaSource->getMediaId()->getValue());
        self::assertSame('https://example.com/page', $mediaSource->getPageUrl()->getValue());
        self::assertEquals($createdAt, $mediaSource->getCreatedAt());
    }

    #[Test]
    public function findByIDForUpdateReturnNull(): void
    {
        $mediaSourceId = new MediaSourceID(10);

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $connection = $this->createMock(Connection::class);
        $query = $this->createMock(Query::class);
        $managedEntityDetacher = $this->createMock(ManagedEntityDetacher::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('getConnection')
            ->willReturn($connection);

        $connection
            ->expects(self::once())
            ->method('isTransactionActive')
            ->willReturn(true);

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $managedEntityDetacher
            ->expects(self::once())
            ->method('detachIfManaged')
            ->with(MediaSource::class, [
                'id' => $mediaSourceId->getValue()
            ]);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('ms')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(MediaSource::class, 'ms', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ms.id = :id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('id', $mediaSourceId->getValue(), null)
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
            ->willReturn(null);

        self::assertNull(new DoctrineMediaSourceRepository(
            $registry,
            $managedEntityDetacher
        )->findByIDForUpdate($mediaSourceId));
    }

    #[Test]
    public function findByDownloadSourceIdForUpdateThrowsExceptionWhenTransactionNotActive(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $connection = $this->createMock(Connection::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('getConnection')
            ->willReturn($connection);

        $connection
            ->expects(self::once())
            ->method('isTransactionActive')
            ->willReturn(false);

        self::expectException(LogicException::class);
        self::expectExceptionMessage('An active transaction is required to lock a media source.');

        new DoctrineMediaSourceRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->findByDownloadSourceIdForUpdate(new DownloadSourceID(10));
    }

    #[Test]
    public function findByDownloadSourceIdForUpdateReturnEntity(): void
    {
        $downloadSourceId = new DownloadSourceID(15);
        $createdAt = new DateTimeImmutable('2026-12-12 00:00:00');

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $connection = $this->createMock(Connection::class);
        $query = $this->createMock(Query::class);
        $managedEntityDetacher = $this->createMock(ManagedEntityDetacher::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('getConnection')
            ->willReturn($connection);

        $connection
            ->expects(self::once())
            ->method('isTransactionActive')
            ->willReturn(true);

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $managedEntityDetacher
            ->expects(self::once())
            ->method('detachIfManaged')
            ->with(MediaSource::class, [
                'download_source_id' => $downloadSourceId->getValue()
            ]);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('ms')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(MediaSource::class, 'ms', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('innerJoin')
            ->with('ms.downloadSources', 'ds')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ds.id = :download_source_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_source_id', $downloadSourceId->getValue(), null)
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
            ->willReturn(new MediaSource(
                new MediaSourceID(10),
                new MediaID(1),
                new PageUrl('https://example.com/page'),
                $createdAt
            ));

        $mediaSource = new DoctrineMediaSourceRepository(
            $registry,
            $managedEntityDetacher
        )->findByDownloadSourceIdForUpdate($downloadSourceId);

        self::assertSame(10, $mediaSource->getId()->getValue());
        self::assertSame(1, $mediaSource->getMediaId()->getValue());
        self::assertSame('https://example.com/page', $mediaSource->getPageUrl()->getValue());
        self::assertEquals($createdAt, $mediaSource->getCreatedAt());
    }

    #[Test]
    public function findByDownloadSourceIdForUpdateReturnNull(): void
    {
        $downloadSourceId = new DownloadSourceID(15);

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $connection = $this->createMock(Connection::class);
        $query = $this->createMock(Query::class);
        $managedEntityDetacher = $this->createMock(ManagedEntityDetacher::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('getConnection')
            ->willReturn($connection);

        $connection
            ->expects(self::once())
            ->method('isTransactionActive')
            ->willReturn(true);

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $managedEntityDetacher
            ->expects(self::once())
            ->method('detachIfManaged')
            ->with(MediaSource::class, [
                'download_source_id' => $downloadSourceId->getValue()
            ]);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('ms')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(MediaSource::class, 'ms', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('innerJoin')
            ->with('ms.downloadSources', 'ds')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ds.id = :download_source_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_source_id', $downloadSourceId->getValue(), null)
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
            ->willReturn(null);

        self::assertNull(new DoctrineMediaSourceRepository(
            $registry,
            $managedEntityDetacher
        )->findByDownloadSourceIdForUpdate($downloadSourceId));
    }

    #[Test]
    public function findByDownloadSourceIdReturnEntity(): void
    {
        $downloadSourceId = new DownloadSourceID(15);
        $createdAt = new DateTimeImmutable('2026-12-12 00:00:00');

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('ms')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(MediaSource::class, 'ms', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('innerJoin')
            ->with('ms.downloadSources', 'ds')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ds.id = :download_source_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_source_id', $downloadSourceId->getValue(), null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('getQuery')
            ->willReturn($query);

        $query
            ->expects(self::once())
            ->method('getOneOrNullResult')
            ->willReturn(new MediaSource(
                new MediaSourceID(10),
                new MediaID(1),
                new PageUrl('https://example.com/page'),
                $createdAt
            ));

        $mediaSource = new DoctrineMediaSourceRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->findByDownloadSourceId($downloadSourceId);

        self::assertSame(10, $mediaSource->getId()->getValue());
        self::assertSame(1, $mediaSource->getMediaId()->getValue());
        self::assertSame('https://example.com/page', $mediaSource->getPageUrl()->getValue());
        self::assertEquals($createdAt, $mediaSource->getCreatedAt());
    }

    #[Test]
    public function findByDownloadSourceIdReturnNull(): void
    {
        $downloadSourceId = new DownloadSourceID(15);

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('ms')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('from')
            ->with(MediaSource::class, 'ms', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('innerJoin')
            ->with('ms.downloadSources', 'ds')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ds.id = :download_source_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_source_id', $downloadSourceId->getValue(), null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('getQuery')
            ->willReturn($query);

        $query
            ->expects(self::once())
            ->method('getOneOrNullResult')
            ->willReturn(null);

        self::assertNull(new DoctrineMediaSourceRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->findByDownloadSourceId($downloadSourceId));
    }

    #[Test]
    public function saveCalledPersist(): void
    {
        $mediaSource = new MediaSource(
            new MediaSourceID(15),
            new MediaID(1),
            new PageUrl('https://example.com/page'),
            new DateTimeImmutable('2026-12-12 00:00:00')
        );

        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(MediaSource::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(MediaSource::class)
            ->willReturn(new ClassMetadata(MediaSource::class));

        $em
            ->expects(self::once())
            ->method('persist')
            ->with($mediaSource);

        new DoctrineMediaSourceRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->save($mediaSource);
    }
}
