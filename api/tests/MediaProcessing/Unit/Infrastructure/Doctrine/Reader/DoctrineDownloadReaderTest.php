<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Doctrine\Reader;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Types\Types;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadStatus;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Infrastructure\Doctrine\Reader\DoctrineDownloadReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineDownloadReaderTest extends TestCase
{
    private Connection $connection;
    private DoctrineDownloadReader $doctrineDownloadReader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->doctrineDownloadReader = new DoctrineDownloadReader($this->connection);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findPendingIds(): void
    {
        $batchSize = 20;
        $resultData = [1, 2, 3];

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status = :status')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', null)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('status', DownloadStatus::PENDING->value, ParameterType::STRING)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($resultData);

        self::assertSame(
            $resultData,
            $this->doctrineDownloadReader->findPendingIds($batchSize)
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findIdsForSyncWithoutAfterId(): void
    {
        $batchSize = 20;
        $resultData = [1, 2, 3];

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status IN (:downloading, :paused)')
            ->willReturn($qb);

        $qb
            ->expects(self::never())
            ->method('andWhere')
            ->with('d.id > :after_id')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('setParameter')
            ->with(self::callback(static fn (string $name): bool => in_array($name, ['downloading', 'paused'], true)))
            ->willReturnMap([
                ['downloading', DownloadStatus::DOWNLOADING->value, ParameterType::STRING, $qb],
                ['paused', DownloadStatus::PAUSED->value, ParameterType::STRING, $qb],
            ]);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', null)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($resultData);

        self::assertSame(
            $resultData,
            $this->doctrineDownloadReader->findIdsForSync($batchSize)
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findIdsForSyncWithAfterId(): void
    {
        $batchSize = 20;
        $resultData = [1, 2, 3];

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status IN (:downloading, :paused)')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('andWhere')
            ->with('d.id > :after_id')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(3))
            ->method('setParameter')
            ->willReturnMap([
                ['downloading', DownloadStatus::DOWNLOADING->value, ParameterType::STRING, $qb],
                ['paused', DownloadStatus::PAUSED->value, ParameterType::STRING, $qb],
                ['after_id', 120, ParameterType::INTEGER, $qb],
            ]);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', null)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($resultData);

        self::assertSame(
            $resultData,
            $this->doctrineDownloadReader->findIdsForSync($batchSize, 120)
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findIdsForStartRecoveryWithoutAfterId(): void
    {
        $batchSize = 20;
        $now = new DateTimeImmutable('2026-12-11 00:00:00');
        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status = :status')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('andWhere')
            ->with('d.lease_expires_at <= :now')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('setParameter')
            ->with(self::callback(static fn (string $name): bool => in_array($name, ['status', 'now'], true)))
            ->willReturnMap([
                ['status', DownloadStatus::STARTED->value, ParameterType::STRING, $qb],
                ['now', $now, Types::DATETIME_IMMUTABLE, $qb]
            ]);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', null)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn([1, 2, 3]);

        self::assertSame([1, 2, 3], $this->doctrineDownloadReader->findIdsForStartRecovery($batchSize, $now));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findIdsForStartRecoveryWithAfterId(): void
    {
        $batchSize = 20;
        $afterId = 210;
        $now = new DateTimeImmutable('2026-12-11 00:00:00');
        $resultData = [1, 2, 3];

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status = :status')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('andWhere')
            ->willReturnMap([
                ['d.lease_expires_at <= :now', $qb],
                ['d.id > :after_id', $qb]
            ]);

        $qb
            ->expects(self::exactly(3))
            ->method('setParameter')
            ->willReturnMap([
                ['status', DownloadStatus::STARTED->value, ParameterType::STRING, $qb],
                ['now', $now, Types::DATETIME_IMMUTABLE, $qb],
                ['after_id', $afterId, ParameterType::INTEGER, $qb]
            ]);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', null)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($resultData);

        self::assertSame(
            $resultData,
            $this->doctrineDownloadReader->findIdsForStartRecovery($batchSize, $now, $afterId)
        );
    }

    #[Test]
    public function findStorageLocationByIdReturnNullIfNotExists(): void
    {
        $downloadId = 10;

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.storage_key', 'd.storage_path')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.id = :id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('id', $downloadId, ParameterType::INTEGER)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchAssociative')
            ->willReturn(false);

        self::assertNull($this->doctrineDownloadReader->findStorageLocationById($downloadId));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findStorageLocationById(): void
    {
        $downloadId = 10;

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.storage_key', 'd.storage_path')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.id = :id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('id', $downloadId, ParameterType::INTEGER)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchAssociative')
            ->willReturn([
                'storage_key' => 'downloads_local',
                'storage_path' => 'downloads/movie.mp4'
            ]);

        $storageLocation = $this->doctrineDownloadReader->findStorageLocationById($downloadId);

        self::assertSame(StorageKey::DOWNLOADS_LOCAL, $storageLocation->getStorageKey());
        self::assertSame('downloads/movie.mp4', $storageLocation->getStoragePath());
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findIdsForAnalysisWithoutAfterId(): void
    {
        $batchSize = 20;
        $resultData = [1, 2, 3];

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('leftJoin')
            ->with('d', 'download_analyses', 'a', 'a.download_id = d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status = :download_status')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('andWhere')
            ->with('(a.download_id IS NULL OR a.status = :analysis_status)')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('setParameter')
            ->with(self::callback(static fn (string $name): bool => in_array($name, ['download_status', 'analysis_status'], true)))
            ->willReturnMap([
                ['download_status', DownloadStatus::COMPLETED->value, ParameterType::STRING, $qb],
                ['analysis_status', DownloadAnalysisStatus::PENDING->value, ParameterType::STRING, $qb]
            ]);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', 'ASC')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($resultData);

        self::assertSame(
            $resultData,
            $this->doctrineDownloadReader->findIdsForAnalysis($batchSize)
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findIdsForAnalysisWithAfterId(): void
    {
        $batchSize = 20;
        $afterId = 10;
        $resultData = [1, 2, 3];

        $qb = $this->createMock(QueryBuilder::class);
        $result = $this->createMock(Result::class);

        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('select')
            ->with('d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('downloads', 'd')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('leftJoin')
            ->with('d', 'download_analyses', 'a', 'a.download_id = d.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('d.status = :download_status')
            ->willReturn($qb);

        $qb
            ->expects(self::exactly(2))
            ->method('andWhere')
            ->willReturnMap([
                ['(a.download_id IS NULL OR a.status = :analysis_status)', $qb],
                ['d.id > :after_id', $qb]
            ]);

        $qb
            ->expects(self::exactly(3))
            ->method('setParameter')
            ->willReturnMap([
                ['download_status', DownloadStatus::COMPLETED->value, ParameterType::STRING, $qb],
                ['analysis_status', DownloadAnalysisStatus::PENDING->value, ParameterType::STRING, $qb],
                ['after_id', $afterId, ParameterType::INTEGER, $qb]
            ]);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('d.id', 'ASC')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setMaxResults')
            ->with($batchSize)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($result);

        $result
            ->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($resultData);

        self::assertSame(
            $resultData,
            $this->doctrineDownloadReader->findIdsForAnalysis($batchSize, $afterId)
        );
    }
}
