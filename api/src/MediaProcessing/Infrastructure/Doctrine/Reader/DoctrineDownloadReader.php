<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Doctrine\Reader;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Movioza\MediaProcessing\Application\Reader\DownloadReaderInterface;
use Movioza\MediaProcessing\Domain\Enum\DownloadAnalysisStatus;
use Movioza\MediaProcessing\Domain\Enum\DownloadStatus;
use Movioza\MediaProcessing\Domain\Enum\StorageKey;
use Movioza\MediaProcessing\Domain\ValueObject\StorageLocation;

final readonly class DoctrineDownloadReader implements DownloadReaderInterface
{
    public function __construct(
        private Connection $connection
    ) {
    }

    /**
     * @throws Exception
     */
    public function findPendingIds(int $batchSize): array
    {
        return $this->connection
            ->createQueryBuilder()
            ->select('d.id')
            ->from('downloads', 'd')
            ->where('d.status = :status')
            ->orderBy('d.id')
            ->setMaxResults($batchSize)
            ->setParameter('status', DownloadStatus::PENDING->value)
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * @throws Exception
     */
    public function findIdsForSync(int $limit, ?int $afterId = null): array
    {
        $qb = $this->connection
            ->createQueryBuilder()
            ->select('d.id')
            ->from('downloads', 'd')
            ->where('d.status IN (:downloading, :paused)')
            ->setParameter('downloading', DownloadStatus::DOWNLOADING->value)
            ->setParameter('paused', DownloadStatus::PAUSED->value)
            ->orderBy('d.id')
            ->setMaxResults($limit);

        if ($afterId !== null) {
            $qb
                ->andWhere('d.id > :after_id')
                ->setParameter('after_id', $afterId, ParameterType::INTEGER);
        }

        return $qb->executeQuery()->fetchFirstColumn();
    }

    /**
     * @throws Exception
     */
    public function findIdsForStartRecovery(int $limit, DateTimeImmutable $now, ?int $afterId = null): array
    {
        $qb = $this->connection
            ->createQueryBuilder()
            ->select('d.id')
            ->from('downloads', 'd')
            ->where('d.status = :status')
            ->andWhere('d.lease_expires_at <= :now')
            ->setParameter('status', DownloadStatus::STARTED->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->orderBy('d.id')
            ->setMaxResults($limit);

        if ($afterId !== null) {
            $qb->andWhere('d.id > :after_id')
               ->setParameter('after_id', $afterId, ParameterType::INTEGER);
        }

        return $qb->executeQuery()->fetchFirstColumn();
    }

    /**
     * @throws Exception
     */
    public function findStorageLocationById(int $downloadId): ?StorageLocation
    {
        $row = $this->connection
            ->createQueryBuilder()
            ->select('d.storage_key', 'd.storage_path')
            ->from('downloads', 'd')
            ->where('d.id = :id')
            ->setParameter('id', $downloadId, ParameterType::INTEGER)
            ->executeQuery()
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        return new StorageLocation(
            StorageKey::from($row['storage_key']),
            $row['storage_path']
        );
    }

    /**
     * @throws Exception
     */
    public function findIdsForAnalysis(int $limit, ?int $afterId = null): array
    {
        $qb = $this->connection
            ->createQueryBuilder()
            ->select('d.id')
            ->from('downloads', 'd')
            ->leftJoin(
                'd',
                'download_analyses',
                'a',
                'a.download_id = d.id'
            )
            ->where('d.status = :download_status')
            ->andWhere('(a.download_id IS NULL OR a.status = :analysis_status)')
            ->setParameter('download_status', DownloadStatus::COMPLETED->value)
            ->setParameter('analysis_status', DownloadAnalysisStatus::PENDING->value)
            ->orderBy('d.id', 'ASC')
            ->setMaxResults($limit);

        if ($afterId !== null) {
            $qb->andWhere('d.id > :after_id')
               ->setParameter('after_id', $afterId, ParameterType::INTEGER);
        }

        return $qb->executeQuery()->fetchFirstColumn();
    }
}
