<?php

declare(strict_types = 1);

namespace Movioza\MediaProcessing\Infrastructure\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Movioza\MediaProcessing\Domain\Entity\MediaSource;
use Movioza\MediaProcessing\Domain\Repository\MediaSourceRepositoryInterface;
use Movioza\MediaProcessing\Domain\ValueObject\DownloadSourceID;
use Movioza\MediaProcessing\Domain\ValueObject\MediaSourceID;
use Movioza\Shared\Infrastructure\Doctrine\UnitOfWork\ManagedEntityDetacher;

/**
 * @extends ServiceEntityRepository<MediaSource>
 */
final class DoctrineMediaSourceRepository extends ServiceEntityRepository implements MediaSourceRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ManagedEntityDetacher $managedEntityDetacher
    ) {
        parent::__construct($registry, MediaSource::class);
    }

    public function findByIDForUpdate(MediaSourceID $id): ?MediaSource
    {
        if (!$this->getEntityManager()->getConnection()->isTransactionActive()) {
            throw new LogicException('An active transaction is required to lock a media source.');
        }

        $this->managedEntityDetacher->detachIfManaged(MediaSource::class, [
            'id' => $id->getValue()
        ]);

        return $this
            ->createQueryBuilder('ms')
            ->where('ms.id = :id')
            ->setParameter('id', $id->getValue())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function findByDownloadSourceIdForUpdate(DownloadSourceID $downloadSourceId): ?MediaSource
    {
        if (!$this->getEntityManager()->getConnection()->isTransactionActive()) {
            throw new LogicException('An active transaction is required to lock a media source.');
        }

        $this->managedEntityDetacher->detachIfManaged(MediaSource::class, [
            'download_source_id' => $downloadSourceId->getValue()
        ]);

        return $this
            ->createQueryBuilder('ms')
            ->innerJoin('ms.downloadSources', 'ds')
            ->where('ds.id = :download_source_id')
            ->setParameter('download_source_id', $downloadSourceId->getValue())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /**
     * Returns the media source that owns the specified download source.
     *
     * @throws NonUniqueResultException When multiple owning media sources are found.
     */
    public function findByDownloadSourceId(DownloadSourceID $downloadSourceId): ?MediaSource
    {
        $qb = $this->createQueryBuilder('ms');

        $qb->innerJoin('ms.downloadSources', 'ds');
        $qb->where('ds.id = :download_source_id');

        $qb->setParameter('download_source_id', $downloadSourceId->getValue());

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function save(MediaSource $mediaSource): void
    {
        $this->getEntityManager()->persist($mediaSource);
    }
}
