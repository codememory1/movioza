<?php

declare(strict_types = 1);

namespace Movioza\Tests\MediaProcessing\Unit\Infrastructure\Doctrine\Reader;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Movioza\MediaProcessing\Domain\Enum\MediaSourceStatus;
use Movioza\MediaProcessing\Infrastructure\Doctrine\Reader\DoctrineMediaSourceReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrineMediaSourceReaderTest extends TestCase
{
    private Connection $connection;
    private DoctrineMediaSourceReader $doctrineMediaSourceReader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->doctrineMediaSourceReader = new DoctrineMediaSourceReader($this->connection);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findPendingIDs(): void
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
            ->with('ms.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('media_sources', 'ms')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('ms.status = :status')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('status', MediaSourceStatus::PENDING->value, ParameterType::STRING)
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('ms.id', null)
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
            $this->doctrineMediaSourceReader->findPendingIDs($batchSize)
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function findDownloadSourceIdsWithoutDownloads(): void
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
            ->with('ds.id')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('from')
            ->with('download_sources', 'ds')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('where')
            ->with('
                NOT EXISTS (
                    SELECT 1
                    FROM downloads d
                    WHERE d.download_source_id = ds.id
                )
            ')
            ->willReturn($qb);

        $qb
            ->expects(self::once())
            ->method('orderBy')
            ->with('ds.id', 'ASC')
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
            $this->doctrineMediaSourceReader->findDownloadSourceIdsWithoutDownloads($batchSize)
        );
    }
}
