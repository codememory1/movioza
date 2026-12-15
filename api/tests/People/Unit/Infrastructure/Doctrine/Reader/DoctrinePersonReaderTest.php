<?php

declare(strict_types = 1);

namespace Movioza\Tests\People\Unit\Infrastructure\Doctrine\Reader;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Movioza\People\Application\ReadModel\PersonView;
use Movioza\People\Infrastructure\Doctrine\Reader\DoctrinePersonReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoctrinePersonReaderTest extends TestCase
{
    private Connection $connection;
    private QueryBuilder $qb;
    private Result $result;
    private DoctrinePersonReader $personReader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->qb = $this->createMock(QueryBuilder::class);
        $this->result = $this->createMock(Result::class);
        $this->personReader = new DoctrinePersonReader($this->connection);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function returnReadModelsWhenCountriesExistByIds(): void
    {
        $readModels = $this->findByIds([1, 2, 3], [
            ['id' => 1, 'slug' => 'alex', 'name' => 'Alex'],
            ['id' => 2, 'slug' => 'ensley', 'name' => 'Ensley'],
            ['id' => 3, 'slug' => 'enid', 'name' => 'Enid']
        ]);

        self::assertEquals([
            1 => new PersonView(1, 'alex', 'Alex'),
            2 => new PersonView(2, 'ensley', 'Ensley'),
            3 => new PersonView(3, 'enid', 'Enid')
        ], $readModels);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function returnEmptyArrayWhenNoCountriesByIds(): void
    {
        self::assertSame([], $this->findByIds([999], []));
    }

    /**
     * @throws Exception
     */
    private function findByIds(array $ids, array $willReturn): array
    {
        $this->connection
            ->expects(self::once())
            ->method('createQueryBuilder')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('select')
            ->with('id', 'slug', 'name')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('from')
            ->with('persons', 'p')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('where')
            ->with('p.id IN (:ids)')
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('setParameter')
            ->with('ids', $ids, ArrayParameterType::STRING)
            ->willReturn($this->qb);

        $this->qb
            ->expects(self::once())
            ->method('executeQuery')
            ->willReturn($this->result);

        $this->result
            ->expects(self::once())
            ->method('fetchAllAssociative')
            ->willReturn($willReturn);

        return $this->personReader->findByIDs($ids);
    }
}
