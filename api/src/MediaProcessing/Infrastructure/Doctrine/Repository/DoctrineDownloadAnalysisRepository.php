<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Movioza\MediaProcessing\Domain\Entity\DownloadAnalysis;
use Movioza\MediaProcessing\Domain\Repository\DownloadAnalysisRepositoryInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadID;

/**
 * @extends ServiceEntityRepository<DownloadAnalysis>
 */
final class DoctrineDownloadAnalysisRepository extends ServiceEntityRepository implements DownloadAnalysisRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DownloadAnalysis::class);
    }

    public function findByDownloadIdForUpdate(DownloadID $downloadId): ?DownloadAnalysis
    {
        $metadata = $this->getEntityManager()->getClassMetadata(DownloadAnalysis::class);
        $managedDownloadAnalysis = $this->getEntityManager()->getUnitOfWork()->tryGetById([
            'download_id' => $downloadId->getValue()
        ], $metadata->rootEntityName);

        if ($managedDownloadAnalysis !== false) {
            $this->getEntityManager()->detach($managedDownloadAnalysis);
        }

        return $this
            ->createQueryBuilder('d')
            ->where('d.downloadId = :download_id')
            ->setParameter('download_id', $downloadId->getValue())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function save(DownloadAnalysis $analysis): void
    {
        $this->getEntityManager()->persist($analysis);
    }
}
