<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Doctrine\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;
use Movioza\MediaProcessing\Infrastructure\Doctrine\Repository\DoctrineDownloadAnalysisRepository;
use Movioza\Shared\Infrastructure\Doctrine\UnitOfWork\ManagedEntityDetacher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Doctrine\Persistence\ManagerRegistry;

final class DoctrineDownloadAnalysisRepositoryTest extends TestCase
{
    #[Test]
    public function findByDownloadIdForUpdate(): void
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
            ->with(DownloadAnalysis::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(DownloadAnalysis::class)
            ->willReturn(new ClassMetadata(DownloadAnalysis::class));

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
            ->with(DownloadAnalysis::class, 'd', null)
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.downloadId = :download_id')
            ->willReturnSelf();

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('download_id', $downloadId->getValue(), null)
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
            ->willReturn(new DownloadAnalysis($downloadId, $createdAt));

        $managedEntityDetacher
            ->expects(self::once())
            ->method('detachIfManaged')
            ->with(DownloadAnalysis::class, [
                'download_id' => $downloadId->getValue()
            ]);

        $doctrineDownloadAnalysisRepository = new DoctrineDownloadAnalysisRepository($registry, $managedEntityDetacher);
        $analysis = $doctrineDownloadAnalysisRepository->findByDownloadIdForUpdate($downloadId);

        self::assertSame($downloadId->getValue(), $analysis->getDownloadId()->getValue());
        self::assertEquals($createdAt, $analysis->getCreatedAt());
    }

    #[Test]
    public function saveCalledPersist(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $analysis = new DownloadAnalysis(
            new DownloadID(10),
            new DateTimeImmutable('2026-12-12 00:00:00')
        );

        $registry
            ->expects(self::once())
            ->method('getManagerForClass')
            ->with(DownloadAnalysis::class)
            ->willReturn($em);

        $em
            ->expects(self::once())
            ->method('getClassMetadata')
            ->with(DownloadAnalysis::class)
            ->willReturn(new ClassMetadata(DownloadAnalysis::class));

        $em
            ->expects(self::once())
            ->method('persist')
            ->with($analysis);

        new DoctrineDownloadAnalysisRepository(
            $registry,
            $this->createStub(ManagedEntityDetacher::class)
        )->save($analysis);
    }
}
