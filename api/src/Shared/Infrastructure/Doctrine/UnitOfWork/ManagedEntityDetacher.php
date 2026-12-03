<?php

declare(strict_types = 1);

namespace Movioza\Shared\Infrastructure\Doctrine\UnitOfWork;

use Doctrine\ORM\EntityManagerInterface;

final readonly class ManagedEntityDetacher
{
    public function __construct(
        private EntityManagerInterface $em
    ) {
    }

    /**
     * Detaches an already managed entity without querying the database.
     *
     * Supports single-column identifiers.
     * Pending changes to the detached entity will no longer be flushed.
     *
     * @param class-string $entityClass
     */
    public function detachIfManaged(string $entityClass, mixed $id): void
    {
        $metadata = $this->em->getClassMetadata($entityClass);
        $managedEntity = $this->em->getUnitOfWork()->tryGetById($id, $metadata->rootEntityName);

        if ($managedEntity !== false) {
            $this->em->detach($managedEntity);
        }
    }
}
